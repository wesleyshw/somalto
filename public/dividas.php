<?php
/**
 * Dívidas e despesas (RF07, RF08): lista por situação, saldo devedor e ações.
 */
require __DIR__ . '/../includes/bootstrap.php';
$usuario = exigir_usuario_pronto();

$abas = [
    'pendente'  => 'Pendentes',
    'liquidada' => 'Liquidadas',
    'cancelada' => 'Canceladas',
    'todas'     => 'Todas',
];
$aba = get('status', 20);
if (!isset($abas[$aba])) {
    $aba = 'pendente';
}

if (metodo_post()) {
    $id = id_param('id');
    $acao = post('acao', 30);
    $volta = 'dividas.php' . ($aba !== 'pendente' ? '?status=' . $aba : '');
    if ($id === 0 || !divida_obter($id)) {
        abortar(404, 'Registro não encontrado.');
    }
    try {
        if ($acao === 'cancelar') {
            divida_cancelar($id);
            flash('sucesso', 'Dívida cancelada. Ela continua no histórico, na aba Canceladas.');
        } elseif ($acao === 'parar_recorrencia') {
            divida_parar_recorrencia($id);
            flash('sucesso', 'Recorrência encerrada: a conta não será mais gerada nos próximos meses.');
        } else {
            flash('erro', 'Ação inválida.');
        }
    } catch (DomainException $ex) {
        flash('erro', $ex->getMessage());
    }
    redirecionar($volta);
}

$dividas = dividas_listar($aba === 'todas' ? null : $aba);

$total_devedor = 0;
foreach (dividas_listar('pendente') as $p) {
    $total_devedor += divida_resumo($p)['saldo_devedor'];
}

$titulo = 'Dívidas';
$ativo = 'dividas';
require __DIR__ . '/../templates/cabecalho.php';
?>
<div class="pagina-titulo">
  <h1>Dívidas e despesas</h1>
  <div class="acoes">
    <a class="botao botao-primario" href="divida_form.php">+ Nova dívida</a>
    <a class="botao botao-secundario" href="simulador.php">Simular quitação</a>
  </div>
</div>

<section class="grade">
  <div class="cartao indicador">
    <span class="indicador-rotulo">Saldo devedor pendente</span>
    <strong class="indicador-valor <?= $total_devedor > 0 ? 'negativo' : 'neutro' ?>"><?= e(moeda($total_devedor)) ?></strong>
  </div>
</section>

<nav class="abas" aria-label="Filtrar por situação">
  <?php foreach ($abas as $chave => $nome): ?>
    <a href="dividas.php?status=<?= e($chave) ?>"<?= $aba === $chave ? ' aria-current="page"' : '' ?>><?= e($nome) ?></a>
  <?php endforeach; ?>
</nav>

<?php if (!$dividas): ?>
  <div class="cartao vazio">
    <p>Nenhuma dívida <?= e(mb_strtolower($abas[$aba])) ?> por aqui.</p>
    <?php if ($aba === 'pendente'): ?><p><a class="botao botao-primario" href="divida_form.php">Cadastrar dívida</a></p><?php endif; ?>
  </div>
<?php else: ?>
  <div class="tabela-wrap">
    <table class="tabela">
      <caption class="somente-impressao">Dívidas — <?= e($abas[$aba]) ?></caption>
      <thead>
        <tr>
          <th scope="col">Descrição</th>
          <th scope="col">Credor</th>
          <th scope="col">Categoria</th>
          <th scope="col">Parcela</th>
          <th scope="col">Vencimento</th>
          <th scope="col" class="num">Valor da parcela</th>
          <th scope="col" class="num">Restante da parcela</th>
          <th scope="col" class="num">Saldo devedor</th>
          <th scope="col">Situação</th>
          <th scope="col" class="nao-imprimir">Ações</th>
        </tr>
      </thead>
      <tbody>
      <?php foreach ($dividas as $d):
          $r = divida_resumo($d);
          $pendente = $d['status'] === 'pendente';
          $sem_pagamento = (int) $d['parcelas_pagas'] === 0 && db_para_centavos($d['pago_parcela_atual']) === 0;
          $raiz_ativa = (int) $d['recorrente'] && (int) db_valor(
              'SELECT recorrencia_ativa FROM dividas WHERE id = ? AND usuario_id = ?',
              [(int) ($d['recorrencia_id'] ?: $d['id']), uid()]
          );
      ?>
        <tr>
          <td data-rotulo="Descrição">
            <?= e($d['descricao']) ?>
            <?php if ((int) $d['recorrente']): ?><span class="selo selo-prevista">Mensal</span><?php endif; ?>
          </td>
          <td data-rotulo="Credor"><?= e($d['credor']) ?></td>
          <td data-rotulo="Categoria"><?= e($d['categoria_nome'] ?? 'Sem categoria') ?></td>
          <td data-rotulo="Parcela"><?= $pendente ? e($r['parcela_atual'] . '/' . $d['num_parcelas']) : e($d['parcelas_pagas'] . '/' . $d['num_parcelas'] . ' paga(s)') ?></td>
          <td data-rotulo="Vencimento">
            <?= e(data_br($d['vencimento'])) ?>
            <?php if ($pendente && $r['atrasada']): ?>
              <span class="selo selo-atrasada">Atrasada <?= e($r['dias_atraso']) ?> dia(s)</span>
            <?php elseif ($pendente && $r['vence_em'] === 0): ?>
              <span class="selo selo-pendente">Vence hoje</span>
            <?php endif; ?>
          </td>
          <td data-rotulo="Valor da parcela" class="num"><?= e(moeda($r['valor_parcela_atual'])) ?></td>
          <td data-rotulo="Restante da parcela" class="num"><?= $pendente ? e(moeda($r['restante_parcela'])) : '—' ?></td>
          <td data-rotulo="Saldo devedor" class="num"><?= e(moeda($r['saldo_devedor'])) ?></td>
          <td data-rotulo="Situação"><span class="selo selo-<?= e($d['status']) ?>"><?= e(rotulo('status', $d['status'])) ?></span></td>
          <td data-rotulo="Ações" class="nao-imprimir">
            <div class="acoes-linha">
              <?php if ($pendente): ?>
                <a class="botao botao-primario botao-pequeno" href="divida_pagar.php?id=<?= e($d['id']) ?>">Pagar</a>
                <?php if ($sem_pagamento): ?>
                  <a class="botao botao-pequeno" href="divida_form.php?id=<?= e($d['id']) ?>">Editar</a>
                  <form method="post" action="dividas.php?status=<?= e($aba) ?>" class="confirmar" data-confirmar="Cancelar a dívida &quot;<?= e($d['descricao']) ?>&quot;? Ela ficará no histórico como cancelada.">
                    <?= csrf_campo() ?>
                    <input type="hidden" name="id" value="<?= e($d['id']) ?>">
                    <input type="hidden" name="acao" value="cancelar">
                    <button type="submit" class="botao botao-perigo botao-pequeno">Cancelar</button>
                  </form>
                <?php endif; ?>
              <?php endif; ?>
              <?php if ($raiz_ativa): ?>
                <form method="post" action="dividas.php?status=<?= e($aba) ?>" class="confirmar" data-confirmar="Parar de gerar esta conta todo mês?">
                  <?= csrf_campo() ?>
                  <input type="hidden" name="id" value="<?= e($d['id']) ?>">
                  <input type="hidden" name="acao" value="parar_recorrencia">
                  <button type="submit" class="botao botao-secundario botao-pequeno">Parar recorrência</button>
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
