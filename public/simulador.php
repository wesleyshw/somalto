<?php
/**
 * Simulador de quitação: compara "Bola de neve" (menor saldo primeiro) e "Avalanche"
 * (maior juros primeiro). Não grava nada.
 */
require __DIR__ . '/../includes/bootstrap.php';
$usuario = exigir_usuario_pronto();

/**
 * simular_quitacao() estoura o inteiro (TypeError em intdiv) quando os juros crescem sem parar
 * por centenas de meses; nesse caso a dívida não é quitada, e é isso que mostramos.
 */
function simular_seguro(array $lista, int $extra, string $estrategia): array
{
    try {
        return simular_quitacao($lista, $extra, $estrategia);
    } catch (TypeError | ArithmeticError $ex) {
        return ['meses' => 600, 'juros_total' => 0, 'total_pago' => 0, 'ordem' => [], 'concluiu' => false, 'estourou' => true];
    }
}

$pendentes = [];
foreach (dividas_listar('pendente') as $d) {
    $r = divida_resumo($d);
    if ($r['saldo_devedor'] > 0) {
        $pendentes[(int) $d['id']] = ['d' => $d, 'r' => $r];
    }
}

// Valores do formulário (padrão: todas incluídas, juros cadastrados, sem extra).
$incluir = array_fill_keys(array_keys($pendentes), true);
$juros = [];
foreach ($pendentes as $id => $p) {
    $juros[$id] = centavos_para_campo(pct_para_bp($p['d']['juros_mes_pct']));
}
$extra_txt = '';
$erro = null;
$resultado = null;

if (metodo_post()) {
    $incluir = [];
    $marcados = $_POST['incluir'] ?? [];
    $marcados = is_array($marcados) ? $marcados : [];
    foreach ($marcados as $m) {
        if (is_string($m) && isset($pendentes[(int) $m])) {
            $incluir[(int) $m] = true;
        }
    }
    $juros_post = is_array($_POST['juros'] ?? null) ? $_POST['juros'] : [];
    foreach ($pendentes as $id => $p) {
        $j = $juros_post[$id] ?? '';
        $juros[$id] = is_string($j) ? mb_substr(trim($j), 0, 10) : '';
    }
    $extra_txt = post('extra', 30);
    try {
        $extra = $extra_txt === '' ? 0 : validar_valor($extra_txt, 'o valor extra', true);
        if (!$incluir) {
            throw new DomainException('Marque pelo menos uma dívida para simular.');
        }
        $lista = [];
        foreach (array_keys($incluir) as $id) {
            $p = $pendentes[$id];
            $lista[] = [
                'id'        => $id,
                'descricao' => $p['d']['descricao'],
                'saldo'     => $p['r']['saldo_devedor'],
                'parcela'   => $p['r']['valor_parcela_atual'],
                'taxa_bp'   => pct_para_bp(validar_pct($juros[$id], 'os juros de "' . $p['d']['descricao'] . '"')),
            ];
        }
        $resultado = [
            'bola_de_neve' => simular_seguro($lista, $extra, 'bola_de_neve'),
            'avalanche'    => simular_seguro($lista, $extra, 'avalanche'),
        ];
    } catch (DomainException $ex) {
        $erro = $ex->getMessage();
    }
}

$melhor = null;
if ($resultado) {
    $b = $resultado['bola_de_neve'];
    $a = $resultado['avalanche'];
    if ($a['concluiu'] && $b['concluiu']) {
        $ca = [$a['juros_total'], $a['meses']];
        $cb = [$b['juros_total'], $b['meses']];
        $melhor = $ca < $cb ? 'avalanche' : ($cb < $ca ? 'bola_de_neve' : 'empate');
    } elseif ($a['concluiu'] !== $b['concluiu']) {
        $melhor = $a['concluiu'] ? 'avalanche' : 'bola_de_neve';
    }
}
$nomes = ['bola_de_neve' => 'Bola de neve', 'avalanche' => 'Avalanche'];
$explicacao = [
    'bola_de_neve' => 'Quita primeiro a dívida de menor saldo: vitórias rápidas que motivam.',
    'avalanche'    => 'Quita primeiro a dívida com maior juros: em geral paga menos juros.',
];

$titulo = 'Simulador de quitação';
$ativo = 'simulador';
require __DIR__ . '/../templates/cabecalho.php';
?>
<div class="pagina-titulo"><h1>Simulador de quitação</h1></div>

<div class="alerta alerta-info" role="note">Simulação — nada é gravado. Considera o pagamento mínimo de cada dívida todo mês, mais o valor extra, e juros mensais sobre o saldo.</div>
<?php if ($erro): ?><div class="alerta alerta-erro" role="alert"><?= e($erro) ?></div><?php endif; ?>

<?php if (!$pendentes): ?>
  <div class="cartao vazio">
    <p>Você não tem dívidas pendentes para simular.</p>
    <p><a class="botao botao-primario" href="divida_form.php">Cadastrar dívida</a></p>
  </div>
<?php else: ?>
  <form method="post" action="simulador.php" class="formulario">
    <?= csrf_campo() ?>
    <div class="tabela-wrap">
      <table class="tabela">
        <caption>Dívidas pendentes</caption>
        <thead>
          <tr>
            <th scope="col">Incluir</th>
            <th scope="col">Dívida</th>
            <th scope="col" class="num">Saldo devedor</th>
            <th scope="col" class="num">Parcela mínima</th>
            <th scope="col">Juros % ao mês</th>
          </tr>
        </thead>
        <tbody>
        <?php foreach ($pendentes as $id => $p): ?>
          <tr>
            <td data-rotulo="Incluir">
              <input type="checkbox" id="incluir_<?= e($id) ?>" name="incluir[]" value="<?= e($id) ?>"<?= isset($incluir[$id]) ? ' checked' : '' ?>>
            </td>
            <td data-rotulo="Dívida"><label for="incluir_<?= e($id) ?>"><?= e($p['d']['descricao']) ?></label> <small>(<?= e($p['d']['credor']) ?>)</small></td>
            <td data-rotulo="Saldo devedor" class="num"><?= e(moeda($p['r']['saldo_devedor'])) ?></td>
            <td data-rotulo="Parcela mínima" class="num"><?= e(moeda($p['r']['valor_parcela_atual'])) ?></td>
            <td data-rotulo="Juros % ao mês">
              <input type="text" id="juros_<?= e($id) ?>" aria-label="Juros ao mês de <?= e($p['d']['descricao']) ?>" name="juros[<?= e($id) ?>]" inputmode="decimal" size="6" value="<?= e($juros[$id] ?? '') ?>">
            </td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <div class="campo">
      <label for="extra">Valor extra por mês (R$)</label>
      <input type="text" id="extra" name="extra" inputmode="decimal" value="<?= e($extra_txt) ?>" placeholder="0,00" aria-describedby="extra_ajuda">
      <p class="ajuda" id="extra_ajuda">Quanto além das parcelas mínimas você consegue pagar por mês.</p>
    </div>
    <div class="botoes">
      <button type="submit" class="botao botao-primario">Simular</button>
    </div>
  </form>
<?php endif; ?>

<?php if ($resultado): ?>
  <?php if ($melhor === 'empate'): ?>
    <div class="alerta alerta-info" role="status">As duas estratégias dão o mesmo resultado para estas dívidas.</div>
  <?php elseif ($melhor): ?>
    <?php $outra = $melhor === 'avalanche' ? 'bola_de_neve' : 'avalanche'; ?>
    <div class="alerta alerta-sucesso" role="status">
      <strong><?= e($nomes[$melhor]) ?></strong> economiza mais<?php
        if ($resultado[$outra]['concluiu']) {
            $eco = $resultado[$outra]['juros_total'] - $resultado[$melhor]['juros_total'];
            $dm = $resultado[$outra]['meses'] - $resultado[$melhor]['meses'];
            echo ': ' . e(moeda($eco)) . ' a menos em juros' . ($dm > 0 ? ' e ' . e($dm) . ' mês(es) mais cedo' : '');
        }
      ?>.
    </div>
  <?php endif; ?>
  <div class="grade-2">
    <?php foreach ($nomes as $chave => $nome): $s = $resultado[$chave]; ?>
      <section class="cartao" aria-labelledby="res-<?= e($chave) ?>">
        <h2 class="cartao-titulo" id="res-<?= e($chave) ?>"><?= e($nome) ?><?php if ($melhor === $chave): ?> <span class="selo selo-liquidada">Melhor opção</span><?php endif; ?></h2>
        <p class="ajuda"><?= e($explicacao[$chave]) ?></p>
        <?php if (!$s['concluiu']): ?>
          <div class="alerta alerta-aviso" role="status">Com estes valores, as dívidas não são quitadas em 50 anos: os juros crescem mais que os pagamentos. Aumente o valor extra.</div>
        <?php endif; ?>
        <dl class="detalhes">
          <dt>Meses até quitar</dt><dd><?= $s['concluiu'] ? e($s['meses']) : 'mais de 600' ?></dd>
          <?php if (empty($s['estourou'])): ?>
            <dt>Total de juros<?= $s['concluiu'] ? '' : ' (em 600 meses)' ?></dt><dd class="negativo"><?= e(moeda($s['juros_total'])) ?></dd>
            <dt>Total pago<?= $s['concluiu'] ? '' : ' (em 600 meses)' ?></dt><dd><?= e(moeda($s['total_pago'])) ?></dd>
          <?php endif; ?>
        </dl>
        <?php if ($s['ordem']): ?>
          <h3>Ordem de quitação</h3>
          <ol>
            <?php foreach ($s['ordem'] as $o): ?>
              <li><?= e($o['descricao']) ?> — mês <?= e($o['mes']) ?> (<?= e(date('m/Y', strtotime(date('Y-m-01') . ' +' . $o['mes'] . ' month'))) ?>)</li>
            <?php endforeach; ?>
          </ol>
        <?php endif; ?>
      </section>
    <?php endforeach; ?>
  </div>
<?php endif; ?>
<?php require __DIR__ . '/../templates/rodape.php'; ?>
