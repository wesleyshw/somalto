<?php
/**
 * Importar extrato do banco (OFX ou CSV).
 * Passo 1: enviar o arquivo (lido em memória e descartado). Passo 2: revisar as linhas,
 * escolher categorias e confirmar. Protegido por senha recente (RNF01), como o extrato.
 */
require __DIR__ . '/../includes/bootstrap.php';
$usuario = exigir_usuario_pronto();

const IMPORTACAO_VALIDADE = 1800; // a prévia fica 30 min na sessão

$acao = metodo_post() ? post('acao', 12) : '';
if ($acao !== 'importar') {
    exigir_senha_recente(); // ao confirmar, a senha pode ser digitada no próprio formulário
}

$sessao = $_SESSION['importacao'] ?? null;
if ($sessao && ($sessao['uid'] !== uid() || $sessao['expira'] < time())) {
    unset($_SESSION['importacao']);
    $sessao = null;
}

$erro = null;
$marcadas = null;  // escolhas reenviadas após um erro (índice => true)
$cats_post = [];

if ($acao === 'ler') {
    try {
        if (limite_registrar('importar:ler:' . uid(), 30, 3600, 3600)) {
            throw new DomainException('Muitos arquivos enviados na última hora. Tente novamente mais tarde.');
        }
        $arq = $_FILES['arquivo'] ?? null;
        if (!is_array($arq) || !is_int($arq['error'] ?? null) || $arq['error'] === UPLOAD_ERR_NO_FILE) {
            throw new DomainException('Escolha o arquivo do extrato.');
        }
        if ($arq['error'] === UPLOAD_ERR_INI_SIZE || $arq['error'] === UPLOAD_ERR_FORM_SIZE || (int) $arq['size'] > IMPORTACAO_MAX_BYTES) {
            throw new DomainException('O arquivo passa de 2 MB. Exporte um período menor.');
        }
        if ($arq['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($arq['tmp_name'])) {
            throw new DomainException('Não foi possível receber o arquivo. Tente novamente.');
        }
        $bruto = (string) file_get_contents($arq['tmp_name']);
        $lido = importacao_ler($bruto, post('inverter', 1) === '1');
        $previa = importacao_preparar($lido);
        $_SESSION['importacao'] = [
            'uid' => uid(),
            'token' => bin2hex(random_bytes(16)),
            'expira' => time() + IMPORTACAO_VALIDADE,
            'nome' => mb_substr(texto_utf8(basename((string) $arq['name'])), 0, 120),
            'hash' => hash('sha256', $bruto),
            'previa' => $previa,
        ];
        redirecionar('importar.php#revisao');
    } catch (DomainException $ex) {
        $erro = $ex->getMessage();
    }
}

if ($acao === 'descartar') {
    unset($_SESSION['importacao']);
    flash('info', 'Importação descartada. Nada foi gravado.');
    redirecionar('importar.php');
}

if ($acao === 'importar') {
    try {
        if (!$sessao || !hash_equals($sessao['token'], post('token', 64))) {
            throw new DomainException('A revisão expirou ou foi substituída. Envie o arquivo novamente.');
        }
        if (post('fim', 1) !== '1') {
            // O PHP descarta campos acima de max_input_vars: sem o marcador final, a seleção veio incompleta.
            throw new DomainException('O formulário chegou incompleto. Importe um período menor.');
        }
        $sel = is_array($_POST['sel'] ?? null) ? $_POST['sel'] : [];
        $cats_post = is_array($_POST['cat'] ?? null) ? $_POST['cat'] : [];
        $escolhas = [];
        $marcadas = [];
        foreach ($sel as $v) {
            if (is_string($v) && preg_match('/^\d{1,4}$/', $v)) {
                $i = (int) $v;
                $c = $cats_post[$i] ?? '';
                $escolhas[$i] = is_string($c) ? $c : '';
                $marcadas[$i] = true;
            }
        }
        if (!senha_recente()) {
            $senha = (string) ($_POST['senha'] ?? '');
            if ($senha === '' || !conferir_senha_atual($senha)) {
                throw new DomainException('Senha incorreta. Digite sua senha para confirmar a importação.');
            }
        }
        $r = importacao_confirmar($sessao['previa'], $escolhas, $sessao['nome'], $sessao['hash']);
        unset($_SESSION['importacao']);
        $msg = $r['importadas'] . ' lançamento(s) importado(s): ' . moeda($r['entradas']) . ' em entradas e ' . moeda($r['saidas']) . ' em saídas.';
        if ($r['ja_existentes'] > 0) {
            $msg .= ' ' . $r['ja_existentes'] . ' já tinham sido importados e foram ignorados.';
        }
        flash('sucesso', $msg);
        redirecionar('movimentacoes.php');
    } catch (DomainException $ex) {
        $erro = $ex->getMessage();
    }
}

$previa = $sessao['previa'] ?? null;
$categorias = categorias_listar();
$historico = importacoes_listar();

$situacoes = [
    'nova'      => ['Nova', 'efetivada', 'Será importada.'],
    'parecida'  => ['Parece já lançada', 'pendente', 'Há um lançamento seu com a mesma data e valor. Marque só se não for o mesmo.'],
    'anterior'  => ['Antes do início', 'inativa', 'É anterior ao seu saldo inicial, que provavelmente já a inclui. Marque se quiser registrar o histórico.'],
    'compensada' => ['Se anulam', 'inativa', 'Entrada e saída de mesmo valor no mesmo dia (ex.: Pix pago com cartão de crédito): não mudam o saldo, e o gasto aparece no pagamento da fatura.'],
    'duplicada' => ['Já importada', 'cancelada', 'Esta linha já foi importada antes.'],
    'futura'    => ['Data futura', 'atrasada', 'Lançamentos futuros não são importados.'],
];
$contagem = array_fill_keys(array_keys($situacoes), 0);
$total_marcado = ['entrada' => 0, 'saida' => 0, 'n' => 0];
if ($previa) {
    foreach ($previa['linhas'] as $i => $l) {
        $contagem[$l['situacao']]++;
        if ($marcadas === null ? $l['marcada'] : isset($marcadas[$i])) {
            $total_marcado[$l['natureza']] += abs($l['valor']);
            $total_marcado['n']++;
        }
    }
}

$saldo_depois = $previa ? importacao_saldo_projetado($previa, db_para_centavos($usuario['saldo']), $marcadas) : 0;
$titulo = 'Importar extrato';
$ativo = 'importar';
require __DIR__ . '/../templates/cabecalho.php';
?>
<div class="pagina-titulo">
  <h1>Importar extrato do banco</h1>
  <div class="acoes"><a class="botao botao-secundario" href="movimentacoes.php">Movimentações</a></div>
</div>

<?php if ($erro): ?><div class="alerta alerta-erro" role="alert"><?= e($erro) ?></div><?php endif; ?>

<?php if (!$previa): ?>
  <section class="cartao" aria-labelledby="enviar-titulo">
    <h2 class="cartao-titulo" id="enviar-titulo">1. Envie o arquivo do extrato</h2>
    <p>No aplicativo ou internet banking do seu banco, abra o <strong>extrato</strong> e use a opção de
      <strong>exportar, baixar ou compartilhar</strong>. O melhor formato é <strong>OFX</strong> (às vezes chamado de “Money” ou “Quicken”);
      também servem <strong>CSV</strong> e o <strong>PDF do extrato</strong> gerado pelo banco (por exemplo, o do aplicativo do Itaú).</p>
    <form method="post" action="importar.php" enctype="multipart/form-data" class="formulario">
      <?= csrf_campo() ?>
      <input type="hidden" name="acao" value="ler">
      <input type="hidden" name="MAX_FILE_SIZE" value="<?= IMPORTACAO_MAX_BYTES ?>">
      <div class="campo">
        <label for="arquivo" class="obrigatorio">Arquivo OFX, CSV ou PDF</label>
        <input type="file" id="arquivo" name="arquivo" required accept=".ofx,.qfx,.csv,.txt,.pdf,application/x-ofx,text/csv,application/pdf" aria-describedby="arquivo_ajuda">
        <p class="ajuda" id="arquivo_ajuda">Até 2 MB e <?= IMPORTACAO_MAX_LINHAS ?> lançamentos (cerca de dois meses). Nada é gravado antes da sua revisão, e o arquivo é descartado depois da leitura.
          Extratos podem trazer nomes de outras pessoas (por exemplo, de quem enviou ou recebeu um Pix): importe só arquivos seus, para o seu próprio controle.
          No PDF, os lançamentos lidos são conferidos com os saldos diários impressos no próprio extrato; se não baterem, o arquivo é recusado. PDF de foto ou digitalização não funciona.</p>
      </div>
      <p class="ajuda">Não tem um extrato à mão? <a href="exemplo_extrato.php">Baixe um extrato de exemplo (CSV)</a> com dados fictícios para testar.</p>
      <div class="campo-check">
        <input type="checkbox" id="inverter" name="inverter" value="1" aria-describedby="inverter_ajuda">
        <label for="inverter">Inverter sinais (fatura de cartão de crédito)</label>
      </div>
      <p class="ajuda" id="inverter_ajuda">Normalmente deixe desmarcado. No extrato da conta, os gastos vêm com sinal de menos (−50,00) e o que
        entra vem sem sinal. Na fatura do cartão em CSV costuma ser o contrário: as compras aparecem sem sinal (50,00). Se na prévia
        suas compras aparecerem como entradas, volte e marque esta opção.</p>
      <div class="botoes">
        <button type="submit" class="botao botao-primario">Ler arquivo</button>
      </div>
    </form>
  </section>

  <section class="cartao" aria-labelledby="como-titulo">
    <h2 class="cartao-titulo" id="como-titulo">Como funciona</h2>
    <ul>
      <li>Entradas do extrato viram <strong>recebimentos</strong>; saídas viram <strong>pagamentos</strong>, com a categoria que você escolher.</li>
      <li>Linhas já importadas são reconhecidas e não entram de novo, mesmo que você envie o mesmo arquivo outra vez.</li>
      <li>Lançamentos anteriores ao seu saldo inicial ou parecidos com os que você já lançou vêm desmarcados, para não contar duas vezes.</li>
      <li>Errou? Cada lançamento importado pode ser estornado em <a href="movimentacoes.php">Movimentações</a>.</li>
    </ul>
  </section>

  <?php if ($historico): ?>
    <section class="cartao" aria-labelledby="hist-titulo">
      <h2 class="cartao-titulo" id="hist-titulo">Importações recentes</h2>
      <div class="tabela-wrap">
        <table class="tabela">
          <thead><tr><th scope="col">Quando</th><th scope="col">Arquivo</th><th scope="col" class="num">Importados</th><th scope="col" class="num">Entradas</th><th scope="col" class="num">Saídas</th></tr></thead>
          <tbody>
            <?php foreach ($historico as $h): ?>
              <tr>
                <td data-rotulo="Quando"><?= e(data_br(substr($h['criado_em'], 0, 10)) . ' ' . substr($h['criado_em'], 11, 5)) ?></td>
                <td data-rotulo="Arquivo"><?= e($h['arquivo_nome']) ?> <small class="texto-suave">(<?= e(strtoupper($h['formato'])) ?>)</small></td>
                <td data-rotulo="Importados" class="num"><?= e($h['qtd_importadas'] . ' de ' . $h['qtd_lidas']) ?></td>
                <td data-rotulo="Entradas" class="num positivo"><?= e(moeda($h['total_entradas'])) ?></td>
                <td data-rotulo="Saídas" class="num negativo"><?= e(moeda($h['total_saidas'])) ?></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </section>
  <?php endif; ?>

<?php else: ?>
  <section class="cartao" id="revisao" aria-labelledby="revisao-titulo">
    <h2 class="cartao-titulo" id="revisao-titulo">2. Revise antes de importar</h2>
    <p>Arquivo <strong><?= e($sessao['nome']) ?></strong> (<?= e(strtoupper($previa['formato'])) ?>):
      <?= count($previa['linhas']) ?> lançamento(s) lido(s)<?= $previa['ignoradas'] ? ', ' . (int) $previa['ignoradas'] . ' linha(s) ignorada(s) (saldos, valores zerados ou sem data)' : '' ?>.</p>
    <?php if (($previa['verificado'] ?? null) !== null): ?>
      <?php if ($previa['verificado'] > 0): ?>
        <div class="alerta alerta-sucesso" role="status">Leitura conferida: os lançamentos batem com <?= (int) $previa['verificado'] ?> saldo(s) diário(s) impresso(s) no extrato.</div>
      <?php else: ?>
        <div class="alerta alerta-aviso" role="status">Este PDF não traz saldos diários para conferir a leitura. Revise os valores com atenção antes de importar.</div>
      <?php endif; ?>
    <?php endif; ?>
    <ul class="lista-alertas">
      <?php foreach ($situacoes as $chave => [$rot, $selo, $explica]): ?>
        <?php if ($contagem[$chave] > 0): ?>
          <li><span class="selo selo-<?= e($selo) ?>"><?= e($rot) ?></span> <?= (int) $contagem[$chave] ?> — <?= e($explica) ?></li>
        <?php endif; ?>
      <?php endforeach; ?>
    </ul>

    <p class="ajuda">As categorias dos gastos já vêm sugeridas: o Somalto lembra a categoria que você usou da última vez para o
      mesmo estabelecimento ou pessoa e, se for a primeira vez, tenta adivinhar pela descrição. Confira e ajuste se precisar.</p>
    <form method="post" action="importar.php#revisao" class="formulario">
      <?= csrf_campo() ?>
      <input type="hidden" name="acao" value="importar">
      <input type="hidden" name="token" value="<?= e($sessao['token']) ?>">
      <div class="botoes marcar-todos" hidden>
        <button type="button" class="botao botao-pequeno botao-secundario" data-marcar="1">Marcar todos</button>
        <button type="button" class="botao botao-pequeno botao-secundario" data-marcar="0">Desmarcar todos</button>
      </div>
      <div class="tabela-wrap">
        <table class="tabela" data-importacao>
          <thead>
            <tr>
              <th scope="col">
                <span class="marcar-cabecalho" hidden><input type="checkbox" id="sel-todos" data-marcar-todos aria-label="Marcar ou desmarcar todos"> </span>Importar
              </th>
              <th scope="col">Data</th>
              <th scope="col">Descrição</th>
              <th scope="col" class="num">Valor</th>
              <th scope="col">Categoria</th>
              <th scope="col">Situação</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($previa['linhas'] as $i => $l): ?>
              <?php
              $pode = importacao_selecionavel($l);
              $marcada = $pode && ($marcadas === null ? $l['marcada'] : isset($marcadas[$i]));
              $cat_atual = isset($cats_post[$i]) && is_string($cats_post[$i]) ? (int) $cats_post[$i] : (int) ($l['categoria_id'] ?? 0);
              [$rot, $selo] = $situacoes[$l['situacao']];
              ?>
              <tr>
                <td data-rotulo="Importar">
                  <input type="checkbox" id="sel-<?= $i ?>" name="sel[]" value="<?= $i ?>" data-situacao="<?= e($l['situacao']) ?>" data-valor="<?= (int) $l['valor'] ?>"<?= $marcada ? ' checked' : '' ?><?= $pode ? '' : ' disabled' ?>>
                  <label for="sel-<?= $i ?>" class="sr-only">Importar <?= e($l['descricao']) ?> de <?= e(data_br($l['data'])) ?></label>
                </td>
                <td data-rotulo="Data" class="nowrap"><?= e(data_br($l['data'])) ?></td>
                <td data-rotulo="Descrição"><?= e($l['descricao']) ?></td>
                <td data-rotulo="Valor" class="num nowrap <?= $l['natureza'] === 'entrada' ? 'positivo' : 'negativo' ?>"><?= e(($l['natureza'] === 'entrada' ? '+ ' : '− ') . moeda(abs($l['valor']))) ?></td>
                <td data-rotulo="Categoria">
                  <?php if ($l['natureza'] === 'saida' && $pode): ?>
                    <select name="cat[<?= $i ?>]" aria-label="Categoria de <?= e($l['descricao']) ?>">
                      <option value="">Sem categoria</option>
                      <?php foreach ($categorias as $c): ?>
                        <option value="<?= (int) $c['id'] ?>"<?= $cat_atual === (int) $c['id'] ? ' selected' : '' ?>><?= e($c['nome']) ?></option>
                      <?php endforeach; ?>
                    </select>
                    <?php if (!isset($cats_post[$i]) && ($l['categoria_origem'] ?? null) === 'historico' && $cat_atual): ?>
                      <small class="texto-suave sugestao-categoria">como da última vez</small>
                    <?php elseif (!isset($cats_post[$i]) && ($l['categoria_origem'] ?? null) === 'palavra' && $cat_atual): ?>
                      <small class="texto-suave sugestao-categoria">sugerida pela descrição</small>
                    <?php endif; ?>
                  <?php elseif ($l['natureza'] === 'entrada'): ?>
                    <span class="texto-suave">Recebimento</span>
                  <?php else: ?>—<?php endif; ?>
                </td>
                <td data-rotulo="Situação"><span class="selo selo-<?= e($selo) ?>"><?= e($rot) ?></span></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>

      <div class="botoes marcar-todos" hidden>
        <button type="button" class="botao botao-pequeno botao-secundario" data-marcar="1">Marcar todos</button>
        <button type="button" class="botao botao-pequeno botao-secundario" data-marcar="0">Desmarcar todos</button>
      </div>
      <p class="resumo-importacao" aria-live="polite" data-saldo-atual="<?= (int) db_para_centavos($usuario['saldo']) ?>">Selecionados: <strong data-resumo="n"><?= (int) $total_marcado['n'] ?></strong> lançamento(s) —
        <span class="positivo">+ <span data-resumo="entrada"><?= e(moeda($total_marcado['entrada'])) ?></span></span> e
        <span class="negativo">− <span data-resumo="saida"><?= e(moeda($total_marcado['saida'])) ?></span></span>.
        Saldo atual: <strong><?= e(moeda($usuario['saldo'])) ?></strong>; depois da importação:
        <strong data-resumo="depois" class="<?= $saldo_depois < 0 ? 'negativo' : '' ?>"><?= e(moeda($saldo_depois)) ?></strong>.</p>
      <div class="alerta alerta-aviso" role="status" data-resumo="aviso-negativo"<?= $saldo_depois < 0 ? '' : ' hidden' ?>>Com esta seleção o seu saldo no Somalto fica negativo. Isso é normal se a conta usa o limite (cheque especial);
        se não usa, provavelmente falta alguma entrada do período ou o saldo inicial está desatualizado.</div>

      <?php if (!senha_recente()): ?>
        <div class="campo">
          <label for="senha" class="obrigatorio">Sua senha</label>
          <input type="password" id="senha" name="senha" required autocomplete="current-password" aria-describedby="senha_ajuda">
          <p class="ajuda" id="senha_ajuda">Por segurança, confirme sua identidade para importar.</p>
        </div>
      <?php endif; ?>
      <input type="hidden" name="fim" value="1">
      <div class="botoes">
        <button type="submit" class="botao botao-primario">Importar marcados</button>
      </div>
    </form>
    <form method="post" action="importar.php" class="nao-imprimir">
      <?= csrf_campo() ?>
      <input type="hidden" name="acao" value="descartar">
      <button type="submit" class="botao botao-secundario">Descartar e enviar outro arquivo</button>
    </form>
  </section>
<?php endif; ?>
<?php require __DIR__ . '/../templates/rodape.php'; ?>
