<?php
/**
 * Extrato do período (RF13 / Figura 2): protegido por senha recente (RNF01).
 * Formatos: HTML (com impressão/PDF pelo navegador) e CSV (?formato=csv).
 */
require __DIR__ . '/../includes/bootstrap.php';
$usuario = exigir_usuario_pronto();
exigir_senha_recente();

$inicio_mes = date('Y-m-01');
$fim_mes = date('Y-m-t');
$atalhos = [
    'Este mês'         => [$inicio_mes, $fim_mes],
    'Mês passado'      => [date('Y-m-01', strtotime($inicio_mes . ' -1 month')), date('Y-m-t', strtotime($inicio_mes . ' -1 month'))],
    'Últimos 90 dias'  => [date('Y-m-d', strtotime(hoje() . ' -89 days')), hoje()],
];

$erro = null;
$de = get('de', 10) === '' ? $inicio_mes : validar_data(get('de', 10));
$ate = get('ate', 10) === '' ? $fim_mes : validar_data(get('ate', 10));
$ext = null;
if ($de === null || $ate === null) {
    $erro = 'Informe datas válidas para o período.';
    $de = $de ?? $inicio_mes;
    $ate = $ate ?? $fim_mes;
} else {
    try {
        $ext = extrato($de, $ate);
    } catch (DomainException $ex) {
        $erro = $ex->getMessage();
    }
}

/** Centavos -> "1234,56" (sem separador de milhar, para planilhas). */
function csv_numero(int $c): string
{
    $sinal = $c < 0 ? '-' : '';
    $abs = abs($c);
    return sprintf('%s%d,%02d', $sinal, intdiv($abs, 100), $abs % 100);
}

/** Neutraliza injeção de fórmula em planilhas (CSV injection). */
function csv_texto(string $t): string
{
    if ($t !== '' && in_array($t[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
        return "'" . $t;
    }
    return $t;
}

function extrato_origem(array $l): string
{
    return (string) ($l['categoria_nome'] ?? $l['fonte_nome'] ?? '');
}

if ($ext && get('formato', 5) === 'csv') {
    auditar('extrato_csv', ['de' => $de, 'ate' => $ate]);
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="extrato-' . $de . '-a-' . $ate . '.csv"');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF");
    $linha = function (array $campos) use ($out) {
        fputcsv($out, $campos, ';', '"', '');
    };
    $linha(['Data', 'Descrição', 'Tipo', 'Categoria/Fonte', 'Situação', 'Entrada', 'Saída', 'Saldo após']);
    $linha([data_br($de), 'Saldo anterior', '', '', '', '', '', csv_numero($ext['saldo_anterior'])]);
    foreach ($ext['linhas'] as $l) {
        $v = db_para_centavos($l['valor']);
        $linha([
            data_br($l['data_movimento']),
            csv_texto($l['descricao']),
            rotulo('tipo_mov', $l['tipo']),
            csv_texto(extrato_origem($l)),
            rotulo('status', $l['status']),
            $l['natureza'] === 'entrada' ? csv_numero($v) : '',
            $l['natureza'] === 'saida' ? csv_numero($v) : '',
            csv_numero($l['saldo_apos']),
        ]);
    }
    $linha([data_br($ate), 'Totais do período', '', '', '', csv_numero($ext['entradas']), csv_numero($ext['saidas']), csv_numero($ext['saldo_final'])]);
    fclose($out);
    exit;
}

$csv_url = 'extrato.php?' . http_build_query(['de' => $de, 'ate' => $ate, 'formato' => 'csv']);

$titulo = 'Extrato';
$ativo = 'extrato';
require __DIR__ . '/../templates/cabecalho.php';
?>
<div class="somente-impressao">
  <h1>Somalto — Extrato</h1>
  <p><?= e($usuario['nome']) ?> · Período: <?= e(data_br($de)) ?> a <?= e(data_br($ate)) ?> · Emitido em <?= e(date('d/m/Y H:i')) ?></p>
</div>

<div class="pagina-titulo nao-imprimir">
  <h1>Extrato</h1>
  <?php if ($ext): ?>
    <div class="acoes">
      <button type="button" class="botao" data-imprimir>Imprimir / Salvar PDF</button>
      <a class="botao botao-secundario" href="<?= e($csv_url) ?>">Exportar CSV</a>
    </div>
  <?php endif; ?>
</div>

<?php if ($erro): ?><div class="alerta alerta-erro" role="alert"><?= e($erro) ?></div><?php endif; ?>

<form method="get" action="extrato.php" class="filtros nao-imprimir">
  <div class="campo">
    <label for="de">De</label>
    <input type="date" id="de" name="de" required value="<?= e($de) ?>">
  </div>
  <div class="campo">
    <label for="ate">Até</label>
    <input type="date" id="ate" name="ate" required value="<?= e($ate) ?>">
  </div>
  <div class="botoes">
    <button type="submit" class="botao botao-primario">Ver extrato</button>
  </div>
</form>
<nav class="abas nao-imprimir" aria-label="Períodos rápidos">
  <?php foreach ($atalhos as $nome => [$a_de, $a_ate]): ?>
    <a href="extrato.php?<?= e(http_build_query(['de' => $a_de, 'ate' => $a_ate])) ?>"<?= $a_de === $de && $a_ate === $ate ? ' aria-current="page"' : '' ?>><?= e($nome) ?></a>
  <?php endforeach; ?>
</nav>

<?php if ($ext): ?>
  <section class="grade">
    <div class="cartao indicador">
      <span class="indicador-rotulo">Saldo anterior (até <?= e(data_br(date('Y-m-d', strtotime($de . ' -1 day')))) ?>)</span>
      <strong class="indicador-valor <?= $ext['saldo_anterior'] < 0 ? 'negativo' : 'neutro' ?>"><?= e(moeda($ext['saldo_anterior'])) ?></strong>
    </div>
    <div class="cartao indicador">
      <span class="indicador-rotulo">Entradas</span>
      <strong class="indicador-valor positivo"><?= e(moeda($ext['entradas'])) ?></strong>
    </div>
    <div class="cartao indicador">
      <span class="indicador-rotulo">Saídas</span>
      <strong class="indicador-valor negativo"><?= e(moeda($ext['saidas'])) ?></strong>
    </div>
    <div class="cartao indicador">
      <span class="indicador-rotulo">Saldo final</span>
      <strong class="indicador-valor <?= $ext['saldo_final'] < 0 ? 'negativo' : 'positivo' ?>"><?= e(moeda($ext['saldo_final'])) ?></strong>
    </div>
  </section>

  <?php if (!$ext['linhas']): ?>
    <div class="cartao vazio"><p>Nenhuma movimentação efetivada neste período.</p></div>
  <?php else: ?>
    <div class="tabela-wrap">
      <table class="tabela">
        <caption>Movimentações de <?= e(data_br($de)) ?> a <?= e(data_br($ate)) ?></caption>
        <thead>
          <tr>
            <th scope="col">Data</th>
            <th scope="col">Descrição</th>
            <th scope="col">Tipo</th>
            <th scope="col">Categoria/Fonte</th>
            <th scope="col" class="num">Entrada</th>
            <th scope="col" class="num">Saída</th>
            <th scope="col" class="num">Saldo após</th>
          </tr>
        </thead>
        <tbody>
          <tr>
            <td data-rotulo="Data"><?= e(data_br($de)) ?></td>
            <td data-rotulo="Descrição" colspan="5"><strong>Saldo anterior</strong></td>
            <td data-rotulo="Saldo após" class="num"><?= e(moeda($ext['saldo_anterior'])) ?></td>
          </tr>
          <?php foreach ($ext['linhas'] as $l): $v = db_para_centavos($l['valor']); ?>
            <tr>
              <td data-rotulo="Data"><?= e(data_br($l['data_movimento'])) ?></td>
              <td data-rotulo="Descrição">
                <?= e($l['descricao']) ?>
                <?php if ($l['status'] === 'estornada'): ?><span class="selo selo-estornada">Estornada</span><?php endif; ?>
              </td>
              <td data-rotulo="Tipo"><?= e(rotulo('tipo_mov', $l['tipo'])) ?></td>
              <td data-rotulo="Categoria/Fonte"><?= e(extrato_origem($l) ?: '—') ?></td>
              <td data-rotulo="Entrada" class="num positivo"><?= $l['natureza'] === 'entrada' ? e(moeda($v)) : '' ?></td>
              <td data-rotulo="Saída" class="num negativo"><?= $l['natureza'] === 'saida' ? e(moeda($v)) : '' ?></td>
              <td data-rotulo="Saldo após" class="num"><?= e(moeda($l['saldo_apos'])) ?></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
        <tfoot>
          <tr>
            <th scope="row" colspan="4">Totais do período</th>
            <td data-rotulo="Entradas" class="num positivo"><?= e(moeda($ext['entradas'])) ?></td>
            <td data-rotulo="Saídas" class="num negativo"><?= e(moeda($ext['saidas'])) ?></td>
            <td data-rotulo="Saldo final" class="num"><strong><?= e(moeda($ext['saldo_final'])) ?></strong></td>
          </tr>
        </tfoot>
      </table>
    </div>
    <p class="ajuda">Movimentações estornadas continuam no extrato; o estorno aparece como lançamento compensatório.</p>
  <?php endif; ?>
<?php endif; ?>
<?php require __DIR__ . '/../templates/rodape.php'; ?>
