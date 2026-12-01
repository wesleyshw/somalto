<?php
/** Recebimentos (RF09): lista por status, confirmar/cancelar previstos. */
require __DIR__ . '/../includes/bootstrap.php';
$usuario = exigir_usuario_pronto();
$erro = null;

$abas = [
    'todos'     => 'Todos',
    'prevista'  => 'Previstos',
    'efetivada' => 'Efetivados',
    'cancelada' => 'Cancelados',
    'estornada' => 'Estornados',
];
$aba = get('status', 20);
if (!isset($abas[$aba])) {
    $aba = 'todos';
}
$pagina = max(1, min(100000, (int) get('pagina', 6)));
$por_pagina = 20;
$aqui = 'recebimentos.php?status=' . $aba . ($pagina > 1 ? '&pagina=' . $pagina : '');

if (metodo_post()) {
    $acao = post('acao', 20);
    $id = id_param('id');
    $mov = $id ? movimentacao_obter($id) : null;
    if (!$mov || $mov['tipo'] !== 'recebimento') {
        abortar(404, 'Registro não encontrado.');
    }
    try {
        if ($acao === 'confirmar') {
            $valor_txt = post('valor', 30);
            $data_txt = post('data', 10);
            $valor = $valor_txt === '' ? null : validar_valor($valor_txt, 'o valor recebido');
            $data = null;
            if ($data_txt !== '') {
                $data = validar_data($data_txt);
                if ($data === null) {
                    throw new DomainException('Informe uma data válida.');
                }
            }
            confirmar_recebimento($id, $valor, $data);
            flash('sucesso', 'Recebimento confirmado e somado ao saldo.');
            redirecionar($aqui);
        } elseif ($acao === 'cancelar') {
            cancelar_previsto($id);
            flash('sucesso', 'Recebimento previsto cancelado. O saldo não foi alterado.');
            redirecionar($aqui);
        }
        throw new DomainException('Ação inválida.');
    } catch (DomainException $ex) {
        $erro = $ex->getMessage();
    }
}

$filtro = ['tipo' => 'recebimento', 'limite' => $por_pagina, 'pagina' => $pagina];
$sql_total = "SELECT COUNT(*) FROM movimentacoes WHERE usuario_id = ? AND tipo = 'recebimento'";
$p_total = [uid()];
if ($aba !== 'todos') {
    $filtro['status'] = $aba;
    $sql_total .= ' AND status = ?';
    $p_total[] = $aba;
}
$lista = movimentacoes_listar($filtro);
$total = (int) db_valor($sql_total, $p_total);
$paginas = max(1, (int) ceil($total / $por_pagina));

$titulo = 'Recebimentos';
$ativo = 'recebimentos';
require __DIR__ . '/../templates/cabecalho.php';
?>
<div class="pagina-titulo">
  <h1>Recebimentos</h1>
  <div class="acoes"><a class="botao botao-primario" href="recebimento_form.php">Registrar recebimento</a></div>
</div>
<?php if ($erro): ?><div class="alerta alerta-erro" role="alert"><?= e($erro) ?></div><?php endif; ?>

<nav class="abas" aria-label="Filtrar por status">
  <?php foreach ($abas as $chave => $nome): ?>
    <a href="recebimentos.php?status=<?= e($chave) ?>"<?= $aba === $chave ? ' aria-current="page"' : '' ?>><?= e($nome) ?></a>
  <?php endforeach; ?>
</nav>

<?php if (!$lista): ?>
  <section class="cartao vazio">
    <?php if ($pagina > 1): ?>
      <p>Não há mais recebimentos nesta lista.</p>
      <p><a class="botao" href="recebimentos.php?status=<?= e($aba) ?>">Voltar à primeira página</a></p>
    <?php elseif ($aba === 'todos'): ?>
      <p>Nenhum recebimento registrado ainda.</p>
      <p>Registre o dinheiro que entrou (ou que vai entrar) para manter seu saldo em dia.</p>
      <p><a class="botao botao-primario" href="recebimento_form.php">Registrar recebimento</a></p>
    <?php else: ?>
      <p>Nenhum recebimento <?= e(mb_strtolower($abas[$aba])) ?>.</p>
    <?php endif; ?>
  </section>
<?php else: ?>
  <div class="tabela-wrap">
    <table class="tabela">
      <thead>
        <tr>
          <th scope="col">Data</th>
          <th scope="col">Descrição</th>
          <th scope="col">Fonte</th>
          <th scope="col" class="num">Valor</th>
          <th scope="col">Status</th>
          <th scope="col">Ações</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($lista as $m): $mid = (int) $m['id']; ?>
          <tr>
            <td data-rotulo="Data"><?= e(data_br($m['data_movimento'])) ?></td>
            <td data-rotulo="Descrição"><?= e($m['descricao']) ?></td>
            <td data-rotulo="Fonte"><?= $m['fonte_nome'] !== null ? e($m['fonte_nome']) : '—' ?></td>
            <td data-rotulo="Valor" class="num"><?= e(moeda($m['valor'])) ?></td>
            <td data-rotulo="Status"><span class="selo selo-<?= e($m['status']) ?>"><?= e(rotulo('status', $m['status'])) ?></span></td>
            <td data-rotulo="Ações">
              <div class="acoes-linha">
                <?php if ($m['status'] === 'prevista'): ?>
                  <form method="post" action="<?= e($aqui) ?>" class="filtros">
                    <?= csrf_campo() ?>
                    <input type="hidden" name="acao" value="confirmar">
                    <input type="hidden" name="id" value="<?= $mid ?>">
                    <div class="campo">
                      <label for="valor-<?= $mid ?>">Valor recebido</label>
                      <input type="text" id="valor-<?= $mid ?>" name="valor" inputmode="decimal" maxlength="30" placeholder="<?= e(centavos_para_campo(db_para_centavos($m['valor']))) ?>">
                    </div>
                    <div class="campo">
                      <label for="data-<?= $mid ?>">Data</label>
                      <input type="date" id="data-<?= $mid ?>" name="data" max="<?= e(hoje()) ?>">
                    </div>
                    <button type="submit" class="botao botao-pequeno botao-primario">Confirmar</button>
                  </form>
                  <form method="post" action="<?= e($aqui) ?>" class="confirmar" data-confirmar="Cancelar este recebimento previsto? O saldo não será alterado.">
                    <?= csrf_campo() ?>
                    <input type="hidden" name="acao" value="cancelar">
                    <input type="hidden" name="id" value="<?= $mid ?>">
                    <button type="submit" class="botao botao-pequeno botao-perigo">Cancelar</button>
                  </form>
                <?php elseif ($m['status'] === 'efetivada'): ?>
                  <a class="botao botao-pequeno" href="movimentacoes.php?estornar=<?= $mid ?>">Estornar</a>
                <?php else: ?>
                  <span class="neutro">—</span>
                <?php endif; ?>
              </div>
            </td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <p class="ajuda">Em "Confirmar", deixe valor e data em branco para usar o valor previsto e a data de hoje (ou a data prevista, se já passou).</p>

  <?php if ($paginas > 1): ?>
    <nav class="paginacao" aria-label="Paginação">
      <?php if ($pagina > 1): ?>
        <a class="botao botao-pequeno" href="recebimentos.php?status=<?= e($aba) ?>&amp;pagina=<?= $pagina - 1 ?>">Anterior</a>
      <?php endif; ?>
      <span>Página <?= $pagina ?> de <?= $paginas ?></span>
      <?php if ($pagina < $paginas): ?>
        <a class="botao botao-pequeno" href="recebimentos.php?status=<?= e($aba) ?>&amp;pagina=<?= $pagina + 1 ?>">Próxima</a>
      <?php endif; ?>
    </nav>
  <?php endif; ?>
<?php endif; ?>
<?php require __DIR__ . '/../templates/rodape.php'; ?>
