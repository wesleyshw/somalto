<?php
/**
 * Pagamento de dívida (RF10 / Figura 3), em 2 passos sem JavaScript:
 *   1) escolher a forma de pagamento e ver a prévia (POST acao=previa);
 *   2) confirmar (POST acao=pagar), com senha se não houver confirmação recente (RNF01).
 */
require __DIR__ . '/../includes/bootstrap.php';
$usuario = exigir_usuario_pronto();

$id = id_param('id');
$divida = $id > 0 ? divida_obter($id) : null;
if (!$divida) {
    abortar(404, 'Registro não encontrado.');
}

/** Impressão digital do estado da dívida (evita pagar duas vezes com a mesma prévia). */
function estado_divida(array $d): string
{
    return divida_impressao($d);
}

$erro = null;
$previa = null;
$modo = 'parcela';
$valor_txt = '';
$qtd = 2;

if (metodo_post() && $divida['status'] === 'pendente') {
    $acao = post('acao', 10);
    $modo = post('modo', 10);
    if (!in_array($modo, ['parcela', 'parcial', 'antecipar'], true)) {
        $modo = 'parcela';
    }
    $valor_txt = post('valor_parcial', 30);
    $qtd_txt = post('qtd', 4);
    $qtd = preg_match('/^\d{1,3}$/', $qtd_txt) ? (int) $qtd_txt : 0;
    try {
        $valor = $modo === 'parcial' ? validar_valor($valor_txt, 'o valor do pagamento') : 0;
        if ($modo === 'antecipar' && $qtd < 2) {
            throw new DomainException('Para antecipar, escolha 2 ou mais parcelas.');
        }
        $previa = divida_calcular_pagamento($divida, $modo, $valor, $modo === 'antecipar' ? $qtd : 1);

        if ($acao === 'pagar') {
            if (!hash_equals(estado_divida($divida), post('estado', 64))) {
                throw new DomainException('A dívida foi alterada; revise o pagamento.');
            }
            if (!senha_recente()) {
                $senha = (string) ($_POST['senha'] ?? '');
                if ($senha === '' || !conferir_senha_atual($senha)) {
                    throw new DomainException('Senha incorreta. Digite sua senha para confirmar o pagamento.');
                }
            }
            pagar_divida($id, $modo, $valor, $modo === 'antecipar' ? $qtd : 1, post('estado', 64));
            $depois = divida_obter($id);
            flash('sucesso', $depois['status'] === 'liquidada'
                ? 'Pagamento de ' . moeda($previa['total']) . ' registrado. Dívida liquidada!'
                : 'Pagamento de ' . moeda($previa['total']) . ' registrado.');
            redirecionar('dividas.php');
        }
    } catch (DomainException $ex) {
        $erro = $ex->getMessage();
        if ($acao === 'pagar') {
            // Recarrega o estado para que a nova prévia reflita a dívida atual.
            $divida = divida_obter($id);
            try {
                $previa = $divida['status'] === 'pendente'
                    ? divida_calcular_pagamento($divida, $modo, $modo === 'parcial' ? (dinheiro_para_centavos($valor_txt) ?? 0) : 0, $modo === 'antecipar' ? $qtd : 1)
                    : null;
            } catch (DomainException $ex2) {
                $previa = null;
            }
        } else {
            $previa = null;
        }
    }
}

$r = divida_resumo($divida);
$saldo = saldo_atual();
$pendente = $divida['status'] === 'pendente';

$titulo = 'Pagar dívida';
$ativo = 'dividas';
require __DIR__ . '/../templates/cabecalho.php';
?>
<div class="pagina-titulo">
  <h1>Pagar: <?= e($divida['descricao']) ?></h1>
  <div class="acoes"><a class="botao botao-secundario" href="dividas.php">Voltar</a></div>
</div>

<?php if ($erro): ?><div class="alerta alerta-erro" role="alert"><?= e($erro) ?></div><?php endif; ?>

<div class="grade-2">
  <section class="cartao">
    <h2 class="cartao-titulo">Situação da dívida</h2>
    <dl class="detalhes">
      <dt>Credor</dt><dd><?= e($divida['credor']) ?></dd>
      <dt>Categoria</dt><dd><?= e($divida['categoria_nome'] ?? 'Sem categoria') ?></dd>
      <dt>Situação</dt><dd><span class="selo selo-<?= e($divida['status']) ?>"><?= e(rotulo('status', $divida['status'])) ?></span></dd>
      <dt>Valor total</dt><dd><?= e(moeda($divida['valor_total'])) ?> em <?= e($divida['num_parcelas']) ?> parcela(s)</dd>
      <?php if ($pendente): ?>
        <dt>Parcela atual</dt><dd><?= e($r['parcela_atual'] . '/' . $divida['num_parcelas']) ?> — <?= e(moeda($r['valor_parcela_atual'])) ?></dd>
        <dt>Já pago nesta parcela</dt><dd><?= e(moeda($divida['pago_parcela_atual'])) ?></dd>
        <dt>Restante da parcela</dt><dd><?= e(moeda($r['restante_parcela'])) ?></dd>
        <dt>Vencimento</dt>
        <dd>
          <?= e(data_br($divida['vencimento'])) ?>
          <?php if ($r['atrasada']): ?><span class="selo selo-atrasada">Atrasada <?= e($r['dias_atraso']) ?> dia(s)</span>
          <?php elseif ($r['vence_em'] === 0): ?><span class="selo selo-pendente">Vence hoje</span><?php endif; ?>
        </dd>
        <dt>Saldo devedor</dt><dd><strong><?= e(moeda($r['saldo_devedor'])) ?></strong></dd>
      <?php endif; ?>
      <dt>Multa / juros</dt><dd><?= e(centavos_para_campo(pct_para_bp($divida['multa_pct']))) ?>% / <?= e(centavos_para_campo(pct_para_bp($divida['juros_mes_pct']))) ?>% ao mês</dd>
      <dt>Seu saldo</dt><dd class="<?= $saldo < 0 ? 'negativo' : '' ?>"><?= e(moeda($saldo)) ?></dd>
    </dl>
  </section>

  <?php if (!$pendente): ?>
    <section class="cartao vazio">
      <p>Esta dívida está <?= e(mb_strtolower(rotulo('status', $divida['status']))) ?> e não aceita pagamentos.</p>
      <p><a class="botao" href="dividas.php">Voltar às dívidas</a></p>
    </section>
  <?php else: ?>
    <section class="cartao">
      <h2 class="cartao-titulo">1. Como deseja pagar?</h2>
      <form method="post" action="divida_pagar.php?id=<?= e($divida['id']) ?>" class="formulario">
        <?= csrf_campo() ?>
        <input type="hidden" name="id" value="<?= e($divida['id']) ?>">
        <input type="hidden" name="acao" value="previa">
        <fieldset>
          <legend>Forma de pagamento</legend>
          <div class="campo-check">
            <input type="radio" id="modo_parcela" name="modo" value="parcela"<?= $modo === 'parcela' ? ' checked' : '' ?>>
            <label for="modo_parcela">Pagar parcela atual (<?= e(moeda($r['restante_parcela'])) ?>)</label>
          </div>
          <div class="campo-check">
            <input type="radio" id="modo_parcial" name="modo" value="parcial"<?= $modo === 'parcial' ? ' checked' : '' ?>>
            <label for="modo_parcial">Pagamento parcial</label>
          </div>
          <div class="campo">
            <label for="valor_parcial">Valor do pagamento parcial (R$)</label>
            <input type="text" id="valor_parcial" name="valor_parcial" inputmode="decimal" value="<?= e($valor_txt) ?>" placeholder="0,00">
          </div>
          <?php if ($r['parcelas_restantes'] >= 2): ?>
            <div class="campo-check">
              <input type="radio" id="modo_antecipar" name="modo" value="antecipar"<?= $modo === 'antecipar' ? ' checked' : '' ?>>
              <label for="modo_antecipar">Antecipar parcelas</label>
            </div>
            <div class="campo">
              <label for="qtd">Quantidade de parcelas (incluindo a atual)</label>
              <input type="number" id="qtd" name="qtd" min="2" max="<?= e($r['parcelas_restantes']) ?>" step="1" value="<?= e(max(2, min($qtd, $r['parcelas_restantes']))) ?>">
              <p class="ajuda">De 2 a <?= e($r['parcelas_restantes']) ?>.</p>
            </div>
          <?php endif; ?>
        </fieldset>
        <div class="botoes">
          <button type="submit" class="botao<?= $previa ? '' : ' botao-primario' ?>">Ver prévia</button>
        </div>
      </form>
    </section>
  <?php endif; ?>
</div>

<?php if ($pendente && $previa): ?>
  <section class="cartao" id="previa">
    <h2 class="cartao-titulo">2. Confira e confirme</h2>
    <?php if ($modo === 'parcial' && $previa['modo'] === 'parcela'): ?>
      <div class="alerta alerta-info" role="status">O valor cobre o restante da parcela: será registrado como pagamento da parcela atual.</div>
    <?php endif; ?>
    <dl class="detalhes">
      <dt>Forma</dt>
      <dd><?php
        if ($previa['modo'] === 'parcial') {
            echo 'Pagamento parcial da parcela ' . e($r['parcela_atual'] . '/' . $divida['num_parcelas']);
        } elseif ($previa['parcelas_quitadas'] > 1) {
            echo 'Antecipação das parcelas ' . e($r['parcela_atual']) . ' a ' . e($r['parcela_atual'] + $previa['parcelas_quitadas'] - 1) . '/' . e($divida['num_parcelas']);
        } else {
            echo 'Parcela ' . e($r['parcela_atual'] . '/' . $divida['num_parcelas']);
        }
      ?></dd>
      <dt>Principal</dt><dd><?= e(moeda($previa['principal'])) ?></dd>
      <dt>Multa</dt><dd><?= e(moeda($previa['encargos']['multa'])) ?></dd>
      <dt>Juros<?= $previa['encargos']['dias'] > 0 ? ' (' . e($previa['encargos']['dias']) . ' dia(s) de atraso)' : '' ?></dt><dd><?= e(moeda($previa['encargos']['juros'])) ?></dd>
      <dt>Total a pagar</dt><dd><strong><?= e(moeda($previa['total'])) ?></strong></dd>
      <dt>Saldo atual</dt><dd><?= e(moeda($saldo)) ?></dd>
      <dt>Saldo após o pagamento</dt><dd class="<?= $saldo - $previa['total'] < 0 ? 'negativo' : 'positivo' ?>"><?= e(moeda($saldo - $previa['total'])) ?></dd>
      <dt>Dívida após o pagamento</dt>
      <dd><?= $previa['novo']['status'] === 'liquidada'
          ? 'Liquidada'
          : e($previa['novo']['parcelas_pagas'] . ' de ' . $divida['num_parcelas'] . ' parcela(s) paga(s); próximo vencimento ' . data_br($previa['novo']['vencimento'])) ?></dd>
    </dl>
    <?php if ($previa['total'] > $saldo): ?>
      <div class="alerta alerta-aviso" role="status">Seu saldo não cobre este pagamento. Registre um recebimento antes ou escolha um valor menor.</div>
    <?php endif; ?>
    <form method="post" action="divida_pagar.php?id=<?= e($divida['id']) ?>" class="formulario">
      <?= csrf_campo() ?>
      <input type="hidden" name="id" value="<?= e($divida['id']) ?>">
      <input type="hidden" name="acao" value="pagar">
      <input type="hidden" name="modo" value="<?= e($modo) ?>">
      <input type="hidden" name="valor_parcial" value="<?= e($valor_txt) ?>">
      <input type="hidden" name="qtd" value="<?= e($qtd) ?>">
      <input type="hidden" name="estado" value="<?= e(estado_divida($divida)) ?>">
      <?php if (!senha_recente()): ?>
        <div class="campo">
          <label for="senha" class="obrigatorio">Sua senha</label>
          <input type="password" id="senha" name="senha" required autocomplete="current-password" autofocus aria-describedby="senha_ajuda">
          <p class="ajuda" id="senha_ajuda">Por segurança, confirme sua identidade para pagar.</p>
        </div>
      <?php endif; ?>
      <div class="botoes">
        <button type="submit" class="botao botao-primario">Confirmar pagamento de <?= e(moeda($previa['total'])) ?></button>
        <a class="botao botao-secundario" href="divida_pagar.php?id=<?= e($divida['id']) ?>">Recomeçar</a>
      </div>
    </form>
  </section>
<?php endif; ?>
<?php require __DIR__ . '/../templates/rodape.php'; ?>
