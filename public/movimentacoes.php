<?php
/**
 * Movimentações (histórico completo) com filtros, paginação e estorno (RF11).
 * Nada é apagado: a movimentação estornada fica no histórico e um lançamento compensatório é criado.
 */
require __DIR__ . '/../includes/bootstrap.php';
$usuario = exigir_usuario_pronto();

const POR_PAGINA = 25;

$tipos = ['saldo_inicial', 'recebimento', 'pagamento', 'estorno'];
$situacoes = ['efetivada', 'prevista', 'cancelada', 'estornada'];

$filtro = [
    'tipo'   => in_array(get('tipo', 20), $tipos, true) ? get('tipo', 20) : '',
    'status' => in_array(get('status', 20), $situacoes, true) ? get('status', 20) : '',
    'de'     => validar_data(get('de', 10)) ?? '',
    'ate'    => validar_data(get('ate', 10)) ?? '',
    'q'      => trim(get('q', 60)),
];
$pagina = id_param('pagina') ?: 1;
$pagina = min($pagina, 10000);
$aviso_filtro = null;
if ((get('de', 10) !== '' && $filtro['de'] === '') || (get('ate', 10) !== '' && $filtro['ate'] === '')) {
    $aviso_filtro = 'Data inválida no filtro foi ignorada.';
}

/** Monta a query string mantendo os filtros. */
function mov_url(array $filtro, array $extra = []): string
{
    $q = http_build_query(array_filter(array_merge($filtro, $extra), fn($v) => $v !== '' && $v !== null));
    return 'movimentacoes.php' . ($q !== '' ? '?' . $q : '');
}

function mov_estornavel(array $m): bool
{
    return $m['status'] === 'efetivada' && $m['tipo'] !== 'estorno';
}

// ------------------------------------------------------------ estorno
$erro = null;
$estornar = null;
$motivo = '';
$estornar_id = id_param('estornar');
if (metodo_post()) {
    $estornar_id = id_param('id');
}
if ($estornar_id > 0) {
    $estornar = movimentacao_obter($estornar_id);
    if (!$estornar) {
        abortar(404, 'Registro não encontrado.');
    }
}

if (metodo_post()) {
    $motivo = post('motivo', 120);
    try {
        if (post('acao', 10) !== 'estornar') {
            throw new DomainException('Ação inválida.');
        }
        if ($motivo === '') {
            throw new DomainException('Informe o motivo do estorno.');
        }
        if (!senha_recente()) {
            $senha = (string) ($_POST['senha'] ?? '');
            if ($senha === '' || !conferir_senha_atual($senha)) {
                throw new DomainException('Senha incorreta. Digite sua senha para confirmar o estorno.');
            }
        }
        $id_estorno = estornar_movimentacao($estornar_id, $motivo);
        flash('sucesso', 'Estorno registrado. A movimentação original ficou marcada como estornada e o lançamento compensatório #' . $id_estorno . ' foi criado.');
        redirecionar(mov_url($filtro));
    } catch (DomainException $ex) {
        $erro = $ex->getMessage();
    }
}

$lista = movimentacoes_listar(array_merge($filtro, ['limite' => POR_PAGINA, 'pagina' => $pagina]));

$titulo = 'Movimentações';
$ativo = 'movimentacoes';
require __DIR__ . '/../templates/cabecalho.php';
?>
<div class="pagina-titulo">
  <h1>Movimentações</h1>
  <div class="acoes"><a class="botao botao-secundario" href="importar.php">Importar extrato do banco</a> <a class="botao botao-secundario" href="extrato.php">Ver extrato</a></div>
</div>

<?php if ($aviso_filtro): ?><div class="alerta alerta-aviso" role="status"><?= e($aviso_filtro) ?></div><?php endif; ?>

<?php if ($estornar): ?>
  <section class="cartao" id="estorno" aria-labelledby="estorno-titulo">
    <h2 class="cartao-titulo" id="estorno-titulo">Estornar movimentação #<?= e($estornar['id']) ?></h2>
    <?php if ($erro): ?><div class="alerta alerta-erro" role="alert"><?= e($erro) ?></div><?php endif; ?>
    <dl class="detalhes">
      <dt>Data</dt><dd><?= e(data_br($estornar['data_movimento'])) ?></dd>
      <dt>Tipo</dt><dd><?= e(rotulo('tipo_mov', $estornar['tipo'])) ?></dd>
      <dt>Descrição</dt><dd><?= e($estornar['descricao']) ?></dd>
      <dt>Valor</dt><dd class="<?= $estornar['natureza'] === 'entrada' ? 'positivo' : 'negativo' ?>"><?= e(($estornar['natureza'] === 'entrada' ? '+ ' : '− ') . moeda($estornar['valor'])) ?></dd>
      <?php if (db_para_centavos($estornar['valor_encargos']) > 0): ?>
        <dt>Principal / encargos</dt><dd><?= e(moeda($estornar['valor_principal'])) ?> / <?= e(moeda($estornar['valor_encargos'])) ?></dd>
      <?php endif; ?>
      <dt>Situação</dt><dd><span class="selo selo-<?= e($estornar['status']) ?>"><?= e(rotulo('status', $estornar['status'])) ?></span></dd>
    </dl>
    <?php if (!mov_estornavel($estornar)): ?>
      <div class="alerta alerta-aviso" role="status">Só é possível estornar movimentações efetivadas (exceto estornos).</div>
      <p><a class="botao" href="<?= e(mov_url($filtro)) ?>">Voltar</a></p>
    <?php else: ?>
      <p class="ajuda">
        <?php if ($estornar['tipo'] === 'pagamento' && $estornar['divida_id'] === null): ?>
          O valor volta para o seu saldo.
        <?php elseif ($estornar['tipo'] === 'pagamento'): ?>
          O valor volta para o seu saldo e a dívida retorna à situação anterior a este pagamento. Só o pagamento mais recente de cada dívida pode ser estornado.
        <?php else: ?>
          O valor sai do seu saldo. O estorno não é permitido se o saldo ficar negativo.
        <?php endif; ?>
        A movimentação continua no histórico, marcada como estornada.
      </p>
      <form method="post" action="<?= e(mov_url($filtro)) ?>" class="formulario">
        <?= csrf_campo() ?>
        <input type="hidden" name="acao" value="estornar">
        <input type="hidden" name="id" value="<?= e($estornar['id']) ?>">
        <div class="campo">
          <label for="motivo" class="obrigatorio">Motivo do estorno</label>
          <input type="text" id="motivo" name="motivo" required minlength="3" maxlength="120" autofocus value="<?= e($motivo) ?>" placeholder="Ex.: lançado em duplicidade">
        </div>
        <?php if (!senha_recente()): ?>
          <div class="campo">
            <label for="senha" class="obrigatorio">Sua senha</label>
            <input type="password" id="senha" name="senha" required autocomplete="current-password" aria-describedby="senha_ajuda">
            <p class="ajuda" id="senha_ajuda">Por segurança, confirme sua identidade para estornar.</p>
          </div>
        <?php endif; ?>
        <div class="botoes">
          <button type="submit" class="botao botao-perigo">Confirmar estorno</button>
          <a class="botao botao-secundario" href="<?= e(mov_url($filtro)) ?>">Cancelar</a>
        </div>
      </form>
    <?php endif; ?>
  </section>
<?php elseif ($erro): ?>
  <div class="alerta alerta-erro" role="alert"><?= e($erro) ?></div>
<?php endif; ?>

<form method="get" action="movimentacoes.php" class="filtros nao-imprimir">
  <div class="campo">
    <label for="f_q">Buscar</label>
    <input type="search" id="f_q" name="q" value="<?= e($filtro['q']) ?>" maxlength="60" placeholder="Ex.: aluguel, uber">
  </div>
  <div class="campo">
    <label for="f_tipo">Tipo</label>
    <select id="f_tipo" name="tipo">
      <option value="">Todos</option>
      <?php foreach ($tipos as $t): ?>
        <option value="<?= e($t) ?>"<?= $filtro['tipo'] === $t ? ' selected' : '' ?>><?= e(rotulo('tipo_mov', $t)) ?></option>
      <?php endforeach; ?>
    </select>
  </div>
  <div class="campo">
    <label for="f_status">Situação</label>
    <select id="f_status" name="status">
      <option value="">Todas</option>
      <?php foreach ($situacoes as $s): ?>
        <option value="<?= e($s) ?>"<?= $filtro['status'] === $s ? ' selected' : '' ?>><?= e(rotulo('status', $s)) ?></option>
      <?php endforeach; ?>
    </select>
  </div>
  <div class="campo">
    <label for="f_de">De</label>
    <input type="date" id="f_de" name="de" value="<?= e($filtro['de']) ?>">
  </div>
  <div class="campo">
    <label for="f_ate">Até</label>
    <input type="date" id="f_ate" name="ate" value="<?= e($filtro['ate']) ?>">
  </div>
  <div class="botoes">
    <button type="submit" class="botao">Filtrar</button>
    <a class="botao botao-secundario" href="movimentacoes.php">Limpar</a>
  </div>
</form>

<?php if (!$lista): ?>
  <div class="cartao vazio"><p>Nenhuma movimentação encontrada<?= $pagina > 1 ? ' nesta página' : '' ?>.</p></div>
<?php else: ?>
  <div class="tabela-wrap">
    <table class="tabela">
      <thead>
        <tr>
          <th scope="col">Data</th>
          <th scope="col">Descrição</th>
          <th scope="col">Tipo</th>
          <th scope="col">Origem</th>
          <th scope="col" class="num">Valor</th>
          <th scope="col">Situação</th>
          <th scope="col" class="nao-imprimir">Estornar</th>
        </tr>
      </thead>
      <tbody>
      <?php foreach ($lista as $m): ?>
        <tr>
          <td data-rotulo="Data"><?= e(data_br($m['data_movimento'])) ?></td>
          <td data-rotulo="Descrição">
            <?= e($m['descricao']) ?>
            <?php if ($m['estorno_de_id']): ?><br><small>Compensa a movimentação #<?= e($m['estorno_de_id']) ?></small><?php endif; ?>
            <?php if ($m['importacao_id']): ?><br><small class="texto-suave">Importado do extrato</small><?php endif; ?>
          </td>
          <td data-rotulo="Tipo"><?= e(rotulo('tipo_mov', $m['tipo'])) ?></td>
          <td data-rotulo="Origem"><?= e($m['fonte_nome'] ?? $m['divida_descricao'] ?? $m['categoria_nome'] ?? '—') ?></td>
          <td data-rotulo="Valor" class="num <?= $m['natureza'] === 'entrada' ? 'positivo' : 'negativo' ?>"><?= e(($m['natureza'] === 'entrada' ? '+ ' : '− ') . moeda($m['valor'])) ?></td>
          <td data-rotulo="Situação"><span class="selo selo-<?= e($m['status']) ?>"><?= e(rotulo('status', $m['status'])) ?></span></td>
          <td data-rotulo="Estornar" class="nao-imprimir">
            <?php if (mov_estornavel($m)): ?>
              <a class="botao botao-pequeno" href="<?= e(mov_url($filtro, ['pagina' => $pagina > 1 ? $pagina : '', 'estornar' => $m['id']])) ?>#estorno">Estornar</a>
            <?php else: ?>—<?php endif; ?>
          </td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
<?php endif; ?>

<?php if ($pagina > 1 || count($lista) === POR_PAGINA): ?>
  <nav class="paginacao nao-imprimir" aria-label="Paginação">
    <?php if ($pagina > 1): ?><a class="botao" href="<?= e(mov_url($filtro, ['pagina' => $pagina - 1])) ?>">← Anteriores</a><?php endif; ?>
    <span>Página <?= e($pagina) ?></span>
    <?php if (count($lista) === POR_PAGINA): ?><a class="botao" href="<?= e(mov_url($filtro, ['pagina' => $pagina + 1])) ?>">Próximas →</a><?php endif; ?>
  </nav>
<?php endif; ?>
<?php require __DIR__ . '/../templates/rodape.php'; ?>
