<?php
/** Painel: saldo (RF12), resumo do mês, alertas, próximas dívidas, últimas movimentações e gastos. */
require __DIR__ . '/../includes/bootstrap.php';
$usuario = exigir_usuario_pronto();

gerar_recorrencias(uid()); // idempotente: cria as contas/recebimentos do mês se faltarem

$saldo = saldo_atual();
$resumo = resumo_mes();
$alertas = alertas_usuario(uid());
$dividas = array_slice(dividas_listar('pendente'), 0, 5);
$movimentacoes = movimentacoes_listar(['limite' => 8]);
$gastos = gastos_por_categoria();
$total_gastos = 0;
foreach ($gastos as $g) {
    $total_gastos += db_para_centavos($g['total']);
}
$orcamento = orcamento_mes();
$evolucao = saldo_mensal(6);
$metas = array_slice(metas_listar('ativa'), 0, 3);
$reservado = metas_reservado();
$meses = ['', 'janeiro', 'fevereiro', 'março', 'abril', 'maio', 'junho', 'julho', 'agosto', 'setembro', 'outubro', 'novembro', 'dezembro'];
$mes_nome = $meses[(int) date('n')] . ' de ' . date('Y');

$titulo = 'Painel';
$ativo = 'painel';
require __DIR__ . '/../templates/cabecalho.php';
?>
<div class="pagina-titulo">
  <h1>Painel</h1>
  <div class="acoes">
    <a class="botao botao-primario" href="divida_form.php">Nova despesa</a>
    <a class="botao" href="recebimento_form.php">Registrar recebimento</a>
  </div>
</div>

<section class="cartao" aria-labelledby="saldo-titulo">
  <div class="indicador">
    <h2 class="indicador-rotulo" id="saldo-titulo">Saldo atual</h2>
    <p class="indicador-valor <?= $saldo < 0 ? 'negativo' : 'positivo' ?>"><?= e(moeda($saldo)) ?></p>
    <?php if ($reservado > 0): ?>
      <p class="texto-suave"><?= e(moeda($reservado)) ?> reservados em <a href="metas.php">metas</a> ·
        <strong class="<?= $saldo - $reservado < 0 ? 'negativo' : '' ?>"><?= e(moeda($saldo - $reservado)) ?></strong> livres para usar</p>
    <?php endif; ?>
  </div>
</section>

<section aria-labelledby="mes-titulo" class="pilha">
  <h2 id="mes-titulo">Resumo de <?= e($mes_nome) ?></h2>
  <div class="grade">
    <div class="cartao indicador">
      <span class="indicador-rotulo">Entradas no mês</span>
      <span class="indicador-valor positivo"><?= e(moeda($resumo['entradas'])) ?></span>
    </div>
    <div class="cartao indicador">
      <span class="indicador-rotulo">Saídas no mês</span>
      <span class="indicador-valor negativo"><?= e(moeda($resumo['saidas'])) ?></span>
    </div>
    <div class="cartao indicador">
      <span class="indicador-rotulo">A pagar até o fim do mês</span>
      <span class="indicador-valor neutro"><?= e(moeda($resumo['a_pagar'])) ?></span>
    </div>
    <div class="cartao indicador">
      <span class="indicador-rotulo">A receber</span>
      <span class="indicador-valor neutro"><?= e(moeda($resumo['a_receber'])) ?></span>
    </div>
  </div>
</section>

<div class="grade-2">
  <section class="cartao" aria-labelledby="evolucao-titulo">
    <h2 class="cartao-titulo" id="evolucao-titulo">Evolução do saldo</h2>
    <?= grafico_saldo_svg($evolucao) ?>
    <p class="ajuda">Cada ponto mostra quanto sobrou no fim do mês; o último é o saldo de hoje. Acima da linha tracejada (R$ 0) o saldo está positivo.</p>
  </section>

  <section class="cartao" aria-labelledby="orcamento-titulo">
    <h2 class="cartao-titulo" id="orcamento-titulo">Orçamento do mês</h2>
    <?php if (!$orcamento): ?>
      <p class="vazio">Nenhum limite definido. Em <a href="categorias.php">Categorias</a>, defina quanto quer gastar por mês em cada uma.</p>
    <?php else: ?>
      <ul class="pilha orcamento-lista">
        <?php foreach ($orcamento as $o): ?>
          <?php
          $classe = 'p' . min(100, max(0, (int) (round(min($o['pct'], 100) / 5) * 5)));
          $estado = $o['pct'] >= 100 ? 'estourado' : ($o['pct'] >= 80 ? 'perto' : 'ok');
          ?>
          <li>
            <div><strong><?= e($o['nome']) ?></strong> — <?= e(moeda($o['comprometido'])) ?> de <?= e(moeda($o['limite'])) ?>
              <span class="<?= $estado === 'estourado' ? 'negativo' : ($estado === 'perto' ? 'alerta-texto' : 'texto-suave') ?>">(<?= (int) $o['pct'] ?>%)</span>
              <?php if ($o['a_pagar'] > 0): ?><br><small class="texto-suave"><?= e(moeda($o['gasto'])) ?> pagos e <?= e(moeda($o['a_pagar'])) ?> a pagar este mês</small><?php endif; ?></div>
            <div class="barra" aria-hidden="true"><div class="barra-preenchida orcamento-<?= e($estado) ?> <?= e($classe) ?>"></div></div>
          </li>
        <?php endforeach; ?>
      </ul>
      <p class="ajuda">Soma o que já foi pago no mês e as despesas pendentes que vencem no mês, em cada categoria.
        Despesas e lançamentos sem categoria não entram. <a href="duvidas.php#orcamento-zerado">Saiba mais</a></p>
    <?php endif; ?>
  </section>
</div>

<section class="cartao" aria-labelledby="metas-titulo">
  <h2 class="cartao-titulo" id="metas-titulo">Metas de economia</h2>
  <?php if (!$metas): ?>
    <p class="vazio">Nenhuma meta ainda. <a href="metas.php">Crie uma meta</a>, por exemplo “juntar R$ 2.000 até março”.</p>
  <?php else: ?>
    <ul class="pilha orcamento-lista">
      <?php foreach ($metas as $m): ?>
        <li>
          <div><strong><?= e($m['nome']) ?></strong> — <?= e(moeda($m['guardado'])) ?> de <?= e(moeda($m['alvo'])) ?>
            <span class="texto-suave">(<?= $m['pct'] ?>%<?= $m['data_alvo'] ? ', até ' . e(data_br($m['data_alvo'])) : '' ?>)</span>
            <?php if ($m['por_mes'] !== null): ?><br><small class="texto-suave">Guarde cerca de <?= e(moeda($m['por_mes'])) ?> por mês para chegar lá.</small><?php endif; ?></div>
          <div class="barra" aria-hidden="true"><div class="barra-preenchida orcamento-ok p<?= (int) (round($m['pct'] / 5) * 5) ?>"></div></div>
        </li>
      <?php endforeach; ?>
    </ul>
    <p class="ajuda"><a href="metas.php">Ver e guardar nas metas</a></p>
  <?php endif; ?>
</section>

<section class="cartao" aria-labelledby="alertas-titulo">
  <h2 class="cartao-titulo" id="alertas-titulo">Alertas</h2>
  <?php if (!$alertas): ?>
    <p class="vazio">Nenhum alerta. Tudo em dia!</p>
  <?php else: ?>
    <ul class="lista-alertas">
      <?php foreach ($alertas as $a): ?>
        <?php $tipo = in_array($a['tipo'], ['erro', 'aviso', 'info'], true) ? $a['tipo'] : 'info'; ?>
        <li class="alerta alerta-<?= e($tipo) ?>">
          <a href="<?= e(url_interna_segura((string) $a['link'], 'painel.php')) ?>"><?= e($a['mensagem']) ?></a>
        </li>
      <?php endforeach; ?>
    </ul>
  <?php endif; ?>
</section>

<div class="grade-2">
  <section class="cartao" aria-labelledby="dividas-titulo">
    <h2 class="cartao-titulo" id="dividas-titulo">Próximas contas a pagar</h2>
    <?php if (!$dividas): ?>
      <div class="vazio">
        <p>Nenhuma conta pendente.</p>
        <p><a class="botao" href="divida_form.php">Cadastrar despesa</a></p>
      </div>
    <?php else: ?>
      <div class="tabela-wrap">
        <table class="tabela">
          <thead>
            <tr><th scope="col">Descrição</th><th scope="col">Parcela</th><th scope="col">Vencimento</th><th scope="col" class="num">A pagar</th><th scope="col">Ações</th></tr>
          </thead>
          <tbody>
            <?php foreach ($dividas as $d): ?>
              <?php $r = divida_resumo($d); ?>
              <tr>
                <td data-rotulo="Descrição">
                  <?= e($d['descricao']) ?>
                  <?php if ($r['atrasada']): ?> <span class="selo selo-atrasada">Atrasada</span><?php endif; ?>
                </td>
                <td data-rotulo="Parcela"><?= e($r['parcela_atual'] . '/' . $d['num_parcelas']) ?></td>
                <td data-rotulo="Vencimento"><?= e(data_br($d['vencimento'])) ?></td>
                <td data-rotulo="A pagar" class="num"><?= e(moeda($r['restante_parcela'])) ?></td>
                <td class="acoes-linha"><a class="botao botao-pequeno botao-primario" href="divida_pagar.php?id=<?= (int) $d['id'] ?>" aria-label="Pagar <?= e($d['descricao']) ?>">Pagar</a></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
      <p><a href="dividas.php">Ver todas as dívidas</a></p>
    <?php endif; ?>
  </section>

  <section class="cartao" aria-labelledby="gastos-titulo">
    <h2 class="cartao-titulo" id="gastos-titulo">Gastos por categoria no mês</h2>
    <?php if (!$gastos || $total_gastos <= 0): ?>
      <p class="vazio">Nenhum pagamento registrado neste mês.</p>
    <?php else: ?>
      <ul class="pilha">
        <?php foreach ($gastos as $g): ?>
          <?php
          $valor = db_para_centavos($g['total']);
          $pct = (int) round($valor * 100 / $total_gastos);
          $classe = 'p' . min(100, max(0, (int) (round($pct / 5) * 5)));
          ?>
          <li>
            <div><strong><?= e($g['categoria']) ?></strong> — <?= e(moeda($valor)) ?> (<?= $pct ?>%)</div>
            <div class="barra" aria-hidden="true"><div class="barra-preenchida <?= e($classe) ?>"></div></div>
          </li>
        <?php endforeach; ?>
      </ul>
    <?php endif; ?>
  </section>
</div>

<section class="cartao" aria-labelledby="mov-titulo">
  <h2 class="cartao-titulo" id="mov-titulo">Últimas movimentações</h2>
  <?php if (!$movimentacoes): ?>
    <p class="vazio">Nenhuma movimentação ainda.</p>
  <?php else: ?>
    <div class="tabela-wrap">
      <table class="tabela">
        <thead>
          <tr><th scope="col">Data</th><th scope="col">Descrição</th><th scope="col">Tipo</th><th scope="col">Situação</th><th scope="col" class="num">Valor</th></tr>
        </thead>
        <tbody>
          <?php foreach ($movimentacoes as $m): ?>
            <?php $entrada = $m['natureza'] === 'entrada'; ?>
            <tr>
              <td data-rotulo="Data"><?= e(data_br($m['data_movimento'])) ?></td>
              <td data-rotulo="Descrição"><?= e($m['descricao']) ?><?php if ($m['categoria_nome']): ?> <small>(<?= e($m['categoria_nome']) ?>)</small><?php endif; ?></td>
              <td data-rotulo="Tipo"><?= e(rotulo('tipo_mov', $m['tipo'])) ?></td>
              <td data-rotulo="Situação"><span class="selo selo-<?= e($m['status']) ?>"><?= e(rotulo('status', $m['status'])) ?></span></td>
              <td data-rotulo="Valor" class="num <?= $entrada ? 'positivo' : 'negativo' ?>"><?= e(($entrada ? '+ ' : '- ') . moeda($m['valor'])) ?></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <p><a href="movimentacoes.php">Ver todas as movimentações</a></p>
  <?php endif; ?>
</section>
<?php require __DIR__ . '/../templates/rodape.php'; ?>
