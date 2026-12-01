<?php
/** Inativar fonte de renda (RF05 / Figura 4). */
require __DIR__ . '/../includes/bootstrap.php';
$usuario = exigir_usuario_pronto();
$erro = null;

$id = id_param('id');
$fonte = $id ? fonte_obter($id) : null;
if (!$fonte) {
    abortar(404, 'Registro não encontrado.');
}
if ($fonte['status'] !== 'ativa') {
    flash('info', 'Esta fonte já está inativa.');
    redirecionar('fontes.php?status=inativas');
}

if (metodo_post()) {
    try {
        $confirmar = post('confirmar', 1) === '1';
        $cancelados = fonte_inativar($id, $confirmar);
        $msg = 'Fonte "' . $fonte['nome'] . '" inativada. O histórico foi preservado.';
        if ($cancelados > 0) {
            $msg .= ' ' . ($cancelados === 1
                ? '1 recebimento previsto foi cancelado.'
                : $cancelados . ' recebimentos previstos foram cancelados.');
        }
        flash('sucesso', $msg);
        redirecionar('fontes.php');
    } catch (DomainException $ex) {
        $erro = $ex->getMessage();
    }
}

$previstos = fonte_previstos($id);
$qtd = count($previstos);

$titulo = 'Inativar fonte de renda';
$ativo = 'fontes';
require __DIR__ . '/../templates/cabecalho.php';
?>
<div class="pagina-titulo">
  <h1>Inativar fonte de renda</h1>
  <div class="acoes"><a class="botao botao-secundario" href="fontes.php">Voltar</a></div>
</div>
<?php if ($erro): ?><div class="alerta alerta-erro" role="alert"><?= e($erro) ?></div><?php endif; ?>

<section class="cartao pilha">
  <h2 class="cartao-titulo"><?= e($fonte['nome']) ?></h2>
  <dl class="detalhes">
    <dt>Tipo</dt><dd><?= e(rotulo('tipo_fonte', $fonte['tipo'])) ?></dd>
    <dt>Valor previsto</dt><dd><?= e(moeda($fonte['valor_previsto'])) ?></dd>
    <dt>Dia de recebimento</dt><dd><?= $fonte['dia_recebimento'] !== null ? e($fonte['dia_recebimento']) : '—' ?></dd>
    <dt>Recorrente</dt><dd><?= (int) $fonte['recorrente'] ? 'Sim' : 'Não' ?></dd>
  </dl>

  <?php if ($qtd === 0): ?>
    <p>A fonte será marcada como inativa e não será apagada; o histórico fica preservado.</p>
    <form method="post" action="fonte_inativar.php?id=<?= (int) $id ?>" class="formulario">
      <?= csrf_campo() ?>
      <input type="hidden" name="id" value="<?= (int) $id ?>">
      <div class="botoes">
        <button type="submit" class="botao botao-perigo">Confirmar inativação</button>
        <a class="botao botao-secundario" href="fontes.php">Cancelar</a>
      </div>
    </form>
  <?php else: ?>
    <div class="alerta alerta-aviso" role="alert">
      <strong>Há <?= $qtd ?> <?= $qtd === 1 ? 'recebimento previsto' : 'recebimentos previstos' ?> vinculado<?= $qtd === 1 ? '' : 's' ?> a esta fonte; <?= $qtd === 1 ? 'ele será cancelado' : 'eles serão cancelados' ?>.</strong>
      A fonte será marcada como inativa e não será apagada; o histórico fica preservado.
    </div>
    <div class="tabela-wrap">
      <table class="tabela">
        <thead>
          <tr><th scope="col">Data</th><th scope="col">Descrição</th><th scope="col" class="num">Valor</th></tr>
        </thead>
        <tbody>
          <?php foreach ($previstos as $p): ?>
            <tr>
              <td data-rotulo="Data"><?= e(data_br($p['data_movimento'])) ?></td>
              <td data-rotulo="Descrição"><?= e($p['descricao']) ?></td>
              <td data-rotulo="Valor" class="num"><?= e(moeda($p['valor'])) ?></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <form method="post" action="fonte_inativar.php?id=<?= (int) $id ?>" class="formulario">
      <?= csrf_campo() ?>
      <input type="hidden" name="id" value="<?= (int) $id ?>">
      <div class="campo-check">
        <input type="checkbox" id="confirmar" name="confirmar" value="1" required>
        <label for="confirmar">Entendo que <?= $qtd === 1 ? 'o recebimento previsto será cancelado' : 'os ' . $qtd . ' recebimentos previstos serão cancelados' ?> e quero inativar a fonte.</label>
      </div>
      <div class="botoes">
        <button type="submit" class="botao botao-perigo">Inativar e cancelar previstos</button>
        <a class="botao botao-secundario" href="fontes.php">Manter fonte ativa</a>
      </div>
    </form>
  <?php endif; ?>
</section>
<?php require __DIR__ . '/../templates/rodape.php'; ?>
