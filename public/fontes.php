<?php
/** Fontes de renda (RF03–RF05): lista com abas e ações. */
require __DIR__ . '/../includes/bootstrap.php';
$usuario = exigir_usuario_pronto();
$erro = null;

$abas = ['ativas' => 'Ativas', 'inativas' => 'Inativas', 'todas' => 'Todas'];
$aba = get('status', 20);
if (!isset($abas[$aba])) {
    $aba = 'ativas';
}

if (metodo_post()) {
    try {
        if (post('acao', 20) === 'reativar') {
            $id = id_param('id');
            if (!$id || !fonte_obter($id)) {
                abortar(404, 'Registro não encontrado.');
            }
            fonte_reativar($id);
            flash('sucesso', 'Fonte reativada.');
            redirecionar('fontes.php?status=ativas');
        }
        throw new DomainException('Ação inválida.');
    } catch (DomainException $ex) {
        $erro = $ex->getMessage();
    }
}

$filtro = ['ativas' => 'ativa', 'inativas' => 'inativa', 'todas' => null][$aba];
$fontes = fontes_listar($filtro);

$titulo = 'Fontes de renda';
$ativo = 'fontes';
require __DIR__ . '/../templates/cabecalho.php';
?>
<div class="pagina-titulo">
  <h1>Fontes de renda</h1>
  <div class="acoes"><a class="botao botao-primario" href="fonte_form.php">Nova fonte</a></div>
</div>
<?php if ($erro): ?><div class="alerta alerta-erro" role="alert"><?= e($erro) ?></div><?php endif; ?>

<nav class="abas" aria-label="Filtrar fontes">
  <?php foreach ($abas as $chave => $nome): ?>
    <a href="fontes.php?status=<?= e($chave) ?>"<?= $aba === $chave ? ' aria-current="page"' : '' ?>><?= e($nome) ?></a>
  <?php endforeach; ?>
</nav>

<?php if (!$fontes): ?>
  <section class="cartao vazio">
    <?php if ($aba === 'inativas'): ?>
      <p>Nenhuma fonte inativa.</p>
    <?php else: ?>
      <p>Você ainda não cadastrou fontes de renda.</p>
      <p>Cadastre seu salário, aluguel recebido ou outra renda para acompanhar o que entra.</p>
      <p><a class="botao botao-primario" href="fonte_form.php">Cadastrar fonte</a></p>
    <?php endif; ?>
  </section>
<?php else: ?>
  <div class="tabela-wrap">
    <table class="tabela">
      <thead>
        <tr>
          <th scope="col">Nome</th>
          <th scope="col">Tipo</th>
          <th scope="col" class="num">Valor previsto</th>
          <th scope="col">Dia</th>
          <th scope="col">Recorrente</th>
          <th scope="col">Status</th>
          <th scope="col">Ações</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($fontes as $f): ?>
          <tr>
            <td data-rotulo="Nome"><?= e($f['nome']) ?></td>
            <td data-rotulo="Tipo"><?= e(rotulo('tipo_fonte', $f['tipo'])) ?></td>
            <td data-rotulo="Valor previsto" class="num"><?= e(moeda($f['valor_previsto'])) ?></td>
            <td data-rotulo="Dia"><?= $f['dia_recebimento'] !== null ? e($f['dia_recebimento']) : '—' ?></td>
            <td data-rotulo="Recorrente"><?= (int) $f['recorrente'] ? 'Sim' : 'Não' ?></td>
            <td data-rotulo="Status"><span class="selo selo-<?= e($f['status']) ?>"><?= e(rotulo('status', $f['status'])) ?></span></td>
            <td data-rotulo="Ações">
              <div class="acoes-linha">
                <?php if ($f['status'] === 'ativa'): ?>
                  <a class="botao botao-pequeno botao-primario" href="recebimento_form.php?fonte_id=<?= (int) $f['id'] ?>">Registrar recebimento</a>
                  <a class="botao botao-pequeno" href="fonte_form.php?id=<?= (int) $f['id'] ?>">Editar</a>
                  <a class="botao botao-pequeno botao-perigo" href="fonte_inativar.php?id=<?= (int) $f['id'] ?>">Inativar</a>
                <?php else: ?>
                  <form method="post" action="fontes.php">
                    <?= csrf_campo() ?>
                    <input type="hidden" name="acao" value="reativar">
                    <input type="hidden" name="id" value="<?= (int) $f['id'] ?>">
                    <button type="submit" class="botao botao-pequeno">Reativar</button>
                  </form>
                <?php endif; ?>
              </div>
            </td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
<?php endif; ?>
<?php require __DIR__ . '/../templates/rodape.php'; ?>
