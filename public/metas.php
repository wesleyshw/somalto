<?php
/** Metas de economia: criar, guardar, retirar, editar, concluir e cancelar. */
require __DIR__ . '/../includes/bootstrap.php';
$usuario = exigir_usuario_pronto();
$erro = null;
$form = ['nome' => '', 'alvo' => '', 'data' => ''];

if (metodo_post()) {
    $acao = post('acao', 20);
    try {
        if ($acao === 'criar') {
            $form = ['nome' => post('nome', META_NOME_MAX), 'alvo' => post('alvo', 20), 'data' => post('data', 10)];
            meta_criar($form['nome'], $form['alvo'], $form['data']);
            flash('sucesso', 'Meta criada. Agora é só ir guardando.');
            redirecionar('metas.php');
        }
        $id = id_param('id');
        $meta = $id ? meta_obter($id) : null;
        if (!$meta) {
            abortar(404, 'Registro não encontrado.');
        }
        if ($acao === 'guardar') {
            $v = meta_guardar($id, post('valor', 20));
            flash('sucesso', moeda($v) . ' guardados em "' . $meta['nome'] . '".');
        } elseif ($acao === 'retirar') {
            $v = meta_retirar($id, post('valor', 20));
            flash('sucesso', moeda($v) . ' retirados de "' . $meta['nome'] . '". O valor voltou a ficar livre no saldo.');
        } elseif ($acao === 'editar') {
            meta_editar($id, post('nome', META_NOME_MAX), post('alvo', 20), post('data', 10));
            flash('sucesso', 'Meta atualizada.');
        } elseif ($acao === 'concluir' || $acao === 'cancelar') {
            meta_encerrar($id, $acao === 'concluir');
            flash('sucesso', ($acao === 'concluir' ? 'Meta concluída. Parabéns! ' : 'Meta cancelada. ')
                . 'O que estava guardado voltou a ficar livre no saldo.');
        } else {
            throw new DomainException('Ação inválida.');
        }
        redirecionar('metas.php#meta-' . $id);
    } catch (DomainException $ex) {
        $erro = $ex->getMessage();
    }
}

$saldo = saldo_atual();
$reservado = metas_reservado();
$livre = $saldo - $reservado;
$todas = metas_listar(null);
$ativas = array_values(array_filter($todas, fn($m) => $m['status'] === 'ativa'));
$encerradas = array_values(array_filter($todas, fn($m) => $m['status'] !== 'ativa'));

$titulo = 'Metas';
$ativo = 'metas';
require __DIR__ . '/../templates/cabecalho.php';
?>
<div class="pagina-titulo"><h1>Metas de economia</h1></div>
<p class="ajuda">Defina quanto quer juntar e até quando. O que você guarda numa meta fica <strong>reservado dentro do saldo</strong>:
  não sai do saldo, mas deixa de estar livre para gastar. <a href="duvidas.php#metas">Como funciona</a></p>
<?php if ($erro): ?><div class="alerta alerta-erro" role="alert"><?= e($erro) ?></div><?php endif; ?>

<div class="grade">
  <div class="cartao indicador">
    <span class="indicador-rotulo">Saldo atual</span>
    <span class="indicador-valor <?= $saldo < 0 ? 'negativo' : 'neutro' ?>"><?= e(moeda($saldo)) ?></span>
  </div>
  <div class="cartao indicador">
    <span class="indicador-rotulo">Reservado nas metas</span>
    <span class="indicador-valor neutro"><?= e(moeda($reservado)) ?></span>
  </div>
  <div class="cartao indicador">
    <span class="indicador-rotulo">Livre para usar</span>
    <span class="indicador-valor <?= $livre < 0 ? 'negativo' : 'positivo' ?>"><?= e(moeda($livre)) ?></span>
  </div>
</div>
<?php if ($livre < 0): ?>
  <div class="alerta alerta-aviso" role="status">O saldo ficou abaixo do que está reservado nas metas. Se usou esse dinheiro, retire o valor da meta
    correspondente para os números voltarem a bater.</div>
<?php endif; ?>

<div class="pilha">
<section class="cartao" aria-labelledby="nova-meta">
  <h2 class="cartao-titulo" id="nova-meta">Nova meta</h2>
  <form method="post" action="metas.php" class="filtros">
    <?= csrf_campo() ?>
    <input type="hidden" name="acao" value="criar">
    <div class="campo">
      <label for="meta-nome" class="obrigatorio">Para quê?</label>
      <input type="text" id="meta-nome" name="nome" required minlength="2" maxlength="<?= META_NOME_MAX ?>" placeholder="Ex.: Reserva de emergência" value="<?= e($form['nome']) ?>">
    </div>
    <div class="campo">
      <label for="meta-alvo" class="obrigatorio">Quanto quer juntar (R$)</label>
      <input type="text" id="meta-alvo" name="alvo" required inputmode="decimal" maxlength="20" placeholder="2.000,00" value="<?= e($form['alvo']) ?>">
    </div>
    <div class="campo">
      <label for="meta-data">Até quando (opcional)</label>
      <input type="date" id="meta-data" name="data" min="<?= e(hoje()) ?>" value="<?= e($form['data']) ?>">
    </div>
    <button type="submit" class="botao botao-primario">Criar meta</button>
  </form>
</section>

<?php if (!$ativas): ?>
  <section class="cartao"><p class="vazio">Nenhuma meta ativa. Crie uma acima, por exemplo “Reserva de emergência” ou “Viagem de férias”.</p></section>
<?php endif; ?>

<?php foreach ($ativas as $m): $mid = $m['id']; ?>
  <section class="cartao pilha meta" id="meta-<?= $mid ?>" aria-labelledby="meta-<?= $mid ?>-t">
    <div class="meta-topo">
      <h2 class="cartao-titulo" id="meta-<?= $mid ?>-t"><?= e($m['nome']) ?></h2>
      <?php if ($m['alcancada']): ?><span class="selo selo-ativa">Meta alcançada</span><?php endif; ?>
    </div>
    <p><strong><?= e(moeda($m['guardado'])) ?></strong> de <?= e(moeda($m['alvo'])) ?>
      <span class="texto-suave">(<?= $m['pct'] ?>%)</span>
      <?php if ($m['data_alvo']): ?> · até <?= e(data_br($m['data_alvo'])) ?><?php endif; ?></p>
    <div class="barra" aria-hidden="true"><div class="barra-preenchida orcamento-ok p<?= (int) (round($m['pct'] / 5) * 5) ?>"></div></div>
    <?php if ($m['alcancada']): ?>
      <p class="positivo">Você juntou o valor da meta. Quando for usar o dinheiro, clique em <strong>Concluir</strong>.</p>
    <?php elseif ($m['prazo_passou']): ?>
      <p class="alerta-texto">O prazo passou e faltam <?= e(moeda($m['falta'])) ?>. Escolha uma nova data em <strong>Editar</strong>.</p>
    <?php elseif ($m['por_mes'] !== null): ?>
      <p class="texto-suave">Faltam <?= e(moeda($m['falta'])) ?>: guarde cerca de <strong><?= e(moeda($m['por_mes'])) ?> por mês</strong>
        (<?= $m['meses'] ?> <?= $m['meses'] === 1 ? 'mês' : 'meses' ?>, contando este) para chegar lá.</p>
    <?php else: ?>
      <p class="texto-suave">Faltam <?= e(moeda($m['falta'])) ?>.</p>
    <?php endif; ?>

    <div class="meta-acoes">
      <form method="post" action="metas.php" class="meta-form">
        <?= csrf_campo() ?>
        <input type="hidden" name="acao" value="guardar">
        <input type="hidden" name="id" value="<?= $mid ?>">
        <label for="guardar-<?= $mid ?>">Guardar (R$)</label>
        <input type="text" id="guardar-<?= $mid ?>" name="valor" required inputmode="decimal" maxlength="20" size="10"
               placeholder="<?= $m['por_mes'] ? e(centavos_para_campo(min($m['por_mes'], max(0, $livre)) ?: $m['por_mes'])) : '0,00' ?>">
        <button type="submit" class="botao botao-primario botao-pequeno">Guardar</button>
      </form>
      <?php if ($m['guardado'] > 0): ?>
        <form method="post" action="metas.php" class="meta-form">
          <?= csrf_campo() ?>
          <input type="hidden" name="acao" value="retirar">
          <input type="hidden" name="id" value="<?= $mid ?>">
          <label for="retirar-<?= $mid ?>">Retirar (R$)</label>
          <input type="text" id="retirar-<?= $mid ?>" name="valor" required inputmode="decimal" maxlength="20" size="10" placeholder="0,00">
          <button type="submit" class="botao botao-pequeno">Retirar</button>
        </form>
      <?php endif; ?>
    </div>

    <details>
      <summary>Editar ou encerrar</summary>
      <div class="pilha">
        <form method="post" action="metas.php" class="filtros">
          <?= csrf_campo() ?>
          <input type="hidden" name="acao" value="editar">
          <input type="hidden" name="id" value="<?= $mid ?>">
          <div class="campo">
            <label for="ed-nome-<?= $mid ?>" class="obrigatorio">Para quê?</label>
            <input type="text" id="ed-nome-<?= $mid ?>" name="nome" required minlength="2" maxlength="<?= META_NOME_MAX ?>" value="<?= e($m['nome']) ?>">
          </div>
          <div class="campo">
            <label for="ed-alvo-<?= $mid ?>" class="obrigatorio">Quanto quer juntar (R$)</label>
            <input type="text" id="ed-alvo-<?= $mid ?>" name="alvo" required inputmode="decimal" maxlength="20" value="<?= e(centavos_para_campo($m['alvo'])) ?>">
          </div>
          <div class="campo">
            <label for="ed-data-<?= $mid ?>">Até quando (opcional)</label>
            <input type="date" id="ed-data-<?= $mid ?>" name="data" min="<?= e(hoje()) ?>" value="<?= e($m['prazo_passou'] ? '' : (string) $m['data_alvo']) ?>">
          </div>
          <button type="submit" class="botao botao-pequeno">Salvar alterações</button>
        </form>
        <div class="acoes-linha">
          <form method="post" action="metas.php" class="confirmar" data-confirmar="Concluir a meta &quot;<?= e($m['nome']) ?>&quot;? O valor guardado volta a ficar livre no saldo para você usar.">
            <?= csrf_campo() ?>
            <input type="hidden" name="acao" value="concluir">
            <input type="hidden" name="id" value="<?= $mid ?>">
            <button type="submit" class="botao botao-pequeno">Concluir</button>
          </form>
          <form method="post" action="metas.php" class="confirmar" data-confirmar="Cancelar a meta &quot;<?= e($m['nome']) ?>&quot;? Ela fica no histórico e o valor guardado volta a ficar livre.">
            <?= csrf_campo() ?>
            <input type="hidden" name="acao" value="cancelar">
            <input type="hidden" name="id" value="<?= $mid ?>">
            <button type="submit" class="botao botao-pequeno botao-perigo">Cancelar meta</button>
          </form>
        </div>
      </div>
    </details>

    <?php $hist = meta_historico($mid, 12); if ($hist): ?>
      <details>
        <summary>Histórico</summary>
        <ul class="meta-historico">
          <?php foreach ($hist as $h): ?>
            <li><?= e(data_br($h['data'])) ?> — <?= $h['tipo'] === 'guardar' ? 'guardou' : 'retirou' ?>
              <strong class="<?= $h['tipo'] === 'guardar' ? 'positivo' : '' ?>"><?= e(moeda($h['valor'])) ?></strong></li>
          <?php endforeach; ?>
        </ul>
      </details>
    <?php endif; ?>
  </section>
<?php endforeach; ?>

<?php if ($encerradas): ?>
  <section class="cartao">
    <details>
      <summary>Metas encerradas (<?= count($encerradas) ?>)</summary>
      <ul class="meta-historico">
        <?php foreach ($encerradas as $m): ?>
          <li><strong><?= e($m['nome']) ?></strong> — <?= $m['status'] === 'concluida' ? 'concluída' : 'cancelada' ?>
            em <?= e(data_br(substr((string) $m['encerrada_em'], 0, 10))) ?>, com <?= e(moeda($m['guardado'])) ?> de <?= e(moeda($m['alvo'])) ?></li>
        <?php endforeach; ?>
      </ul>
    </details>
  </section>
<?php endif; ?>
</div>
<?php require __DIR__ . '/../templates/rodape.php'; ?>
