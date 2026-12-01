<?php
/** Categorias de despesa (RF06): criar, renomear, inativar e reativar. */
require __DIR__ . '/../includes/bootstrap.php';
$usuario = exigir_usuario_pronto();
$erro = null;
$novo_nome = '';

if (metodo_post()) {
    $acao = post('acao', 20);
    try {
        if ($acao === 'criar') {
            $novo_nome = post('nome', 60);
            categoria_criar($novo_nome);
            flash('sucesso', 'Categoria criada.');
            redirecionar('categorias.php');
        }
        if ($acao === 'orcamento') {
            $id = id_param('id');
            categoria_definir_orcamento($id, post('orcamento', 20));
            flash('sucesso', trim(post('orcamento', 20)) === '' ? 'Limite mensal removido.' : 'Limite mensal salvo.');
            redirecionar('categorias.php');
        }
        if (in_array($acao, ['renomear', 'inativar', 'reativar'], true)) {
            $id = id_param('id');
            $cat = $id ? categoria_obter($id) : null;
            if (!$cat) {
                abortar(404, 'Registro não encontrado.');
            }
            if ($acao === 'renomear') {
                categoria_renomear($id, post('nome', 60));
                flash('sucesso', 'Categoria renomeada.');
            } else {
                categoria_alterar_status($id, $acao === 'reativar');
                flash('sucesso', $acao === 'reativar'
                    ? 'Categoria "' . $cat['nome'] . '" reativada.'
                    : 'Categoria "' . $cat['nome'] . '" inativada. As despesas antigas continuam com ela.');
            }
            redirecionar('categorias.php');
        }
        throw new DomainException('Ação inválida.');
    } catch (DomainException $ex) {
        $erro = $ex->getMessage();
    }
}

$todas = categorias_listar(false);
$uso = [];
foreach (orcamento_mes() as $o) {
    $uso[$o['id']] = $o;
}
$ativas = array_values(array_filter($todas, fn($c) => $c['status'] === 'ativa'));
$inativas = array_values(array_filter($todas, fn($c) => $c['status'] !== 'ativa'));

$titulo = 'Categorias';
$ativo = 'categorias';
require __DIR__ . '/../templates/cabecalho.php';
?>
<div class="pagina-titulo"><h1>Categorias</h1></div>
<p class="ajuda">Defina um <strong>limite por mês</strong> para as categorias que quer controlar (ex.: Alimentação, Lazer). O painel mostra
  quanto já foi usado e avisa a partir de 80% do limite. Deixe em branco para não ter limite.</p>
<?php if ($erro): ?><div class="alerta alerta-erro" role="alert"><?= e($erro) ?></div><?php endif; ?>

<div class="pilha">
<section class="cartao">
  <h2 class="cartao-titulo">Nova categoria</h2>
  <form method="post" action="categorias.php" class="filtros">
    <?= csrf_campo() ?>
    <input type="hidden" name="acao" value="criar">
    <div class="campo">
      <label for="nova-nome" class="obrigatorio">Nome</label>
      <input type="text" id="nova-nome" name="nome" required minlength="2" maxlength="60" value="<?= e($novo_nome) ?>">
    </div>
    <button type="submit" class="botao botao-primario">Criar categoria</button>
  </form>
</section>

<section class="cartao">
  <h2 class="cartao-titulo">Ativas (<?= count($ativas) ?>)</h2>
  <?php if (!$ativas): ?>
    <p class="vazio">Nenhuma categoria ativa. Crie uma acima para organizar suas despesas.</p>
  <?php else: ?>
    <div class="tabela-wrap">
      <table class="tabela">
        <thead><tr><th scope="col">Nome</th><th scope="col">Limite por mês</th><th scope="col">Status</th><th scope="col">Ações</th></tr></thead>
        <tbody>
          <?php foreach ($ativas as $c): $cid = (int) $c['id']; ?>
            <tr>
              <td data-rotulo="Nome">
                <form method="post" action="categorias.php" class="filtros">
                  <?= csrf_campo() ?>
                  <input type="hidden" name="acao" value="renomear">
                  <input type="hidden" name="id" value="<?= $cid ?>">
                  <label for="nome-<?= $cid ?>">Nome</label>
                  <input type="text" id="nome-<?= $cid ?>" name="nome" required minlength="2" maxlength="60" value="<?= e($c['nome']) ?>">
                  <button type="submit" class="botao botao-pequeno">Renomear</button>
                </form>
              </td>
              <td data-rotulo="Limite por mês">
                <form method="post" action="categorias.php" class="filtros">
                  <?= csrf_campo() ?>
                  <input type="hidden" name="acao" value="orcamento">
                  <input type="hidden" name="id" value="<?= $cid ?>">
                  <label for="orc-<?= $cid ?>" class="sr-only">Limite mensal de <?= e($c['nome']) ?></label>
                  <input type="text" id="orc-<?= $cid ?>" name="orcamento" inputmode="decimal" maxlength="20" placeholder="Sem limite"
                         value="<?= $c['orcamento'] !== null ? e(number_format((float) $c['orcamento'], 2, ',', '.')) : '' ?>">
                  <button type="submit" class="botao botao-pequeno">Salvar</button>
                </form>
                <?php if (isset($uso[$cid])): $o = $uso[$cid]; ?>
                  <small class="<?= $o['pct'] >= 100 ? 'negativo' : ($o['pct'] >= 80 ? 'alerta-texto' : 'texto-suave') ?>">Este mês: <?= e(moeda($o['comprometido'])) ?> (<?= (int) $o['pct'] ?>%)<?= $o['a_pagar'] > 0 ? ' — ' . e(moeda($o['a_pagar'])) . ' ainda a pagar' : '' ?></small>
                <?php endif; ?>
              </td>
              <td data-rotulo="Status"><span class="selo selo-ativa">Ativa</span></td>
              <td data-rotulo="Ações">
                <div class="acoes-linha">
                  <form method="post" action="categorias.php" class="confirmar" data-confirmar="Inativar a categoria &quot;<?= e($c['nome']) ?>&quot;? Ela deixa de aparecer em novas despesas.">
                    <?= csrf_campo() ?>
                    <input type="hidden" name="acao" value="inativar">
                    <input type="hidden" name="id" value="<?= $cid ?>">
                    <button type="submit" class="botao botao-pequeno botao-perigo">Inativar</button>
                  </form>
                </div>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</section>

<section class="cartao">
  <h2 class="cartao-titulo">Inativas (<?= count($inativas) ?>)</h2>
  <?php if (!$inativas): ?>
    <p class="vazio">Nenhuma categoria inativa.</p>
  <?php else: ?>
    <div class="tabela-wrap">
      <table class="tabela">
        <thead><tr><th scope="col">Nome</th><th scope="col">Status</th><th scope="col">Ações</th></tr></thead>
        <tbody>
          <?php foreach ($inativas as $c): $cid = (int) $c['id']; ?>
            <tr>
              <td data-rotulo="Nome"><?= e($c['nome']) ?></td>
              <td data-rotulo="Status"><span class="selo selo-inativa">Inativa</span></td>
              <td data-rotulo="Ações">
                <div class="acoes-linha">
                  <form method="post" action="categorias.php">
                    <?= csrf_campo() ?>
                    <input type="hidden" name="acao" value="reativar">
                    <input type="hidden" name="id" value="<?= $cid ?>">
                    <button type="submit" class="botao botao-pequeno">Reativar</button>
                  </form>
                </div>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</section>
</div>
<?php require __DIR__ . '/../templates/rodape.php'; ?>
