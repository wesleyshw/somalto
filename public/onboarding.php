<?php
/** Configuração inicial: saldo inicial e/ou fonte de renda principal. */
require __DIR__ . '/../includes/bootstrap.php';
$usuario = exigir_login();

if (e_admin($usuario)) {
    redirecionar('admin.php'); // conta de administrador não usa a parte financeira
}
if ((int) $usuario['onboarding_concluido']) {
    redirecionar('painel.php');
}

$v = [
    'saldo' => '', 'saldo_negativo' => false, 'fonte_nome' => '', 'fonte_tipo' => 'salario',
    'fonte_valor' => '', 'fonte_dia' => '', 'fonte_recorrente' => false,
];
$erro = null;

if (metodo_post()) {
    $v['saldo'] = post('saldo', 20);
    $v['saldo_negativo'] = ($_POST['saldo_negativo'] ?? '') === '1';
    $v['fonte_nome'] = post('fonte_nome', 120);
    $v['fonte_tipo'] = post('fonte_tipo', 20);
    $v['fonte_valor'] = post('fonte_valor', 20);
    $v['fonte_dia'] = post('fonte_dia', 2);
    $v['fonte_recorrente'] = ($_POST['fonte_recorrente'] ?? '') === '1';
    try {
        // Negativo pela caixa "Estou no negativo" ou com sinal de menos (o teclado numérico do celular nem sempre tem "-").
        $texto = ltrim(trim($v['saldo']), '-');
        $negativo = $v['saldo_negativo'] || str_starts_with(trim($v['saldo']), '-');
        $saldo = $texto === '' ? 0 : validar_valor($texto, 'o saldo inicial', true);
        if ($negativo) {
            $saldo = -$saldo;
        }
        $fonte = null;
        if ($v['fonte_nome'] !== '') {
            $fonte = [
                'nome'            => $v['fonte_nome'],
                'tipo'            => $v['fonte_tipo'],
                'valor_previsto'  => $v['fonte_valor'] === '' ? '0' : $v['fonte_valor'],
                'dia_recebimento' => $v['fonte_dia'],
                'recorrente'      => $v['fonte_recorrente'],
            ];
        }
        onboarding_concluir($saldo, $fonte);
        flash('sucesso', 'Tudo pronto! Sua conta está configurada.');
        redirecionar('painel.php');
    } catch (DomainException $ex) {
        $erro = $ex->getMessage();
    }
}

$titulo = 'Configuração inicial';
$ativo = '';
require __DIR__ . '/../templates/cabecalho.php';
?>
<div class="pagina-titulo"><h1>Configuração inicial</h1></div>
<?php if ($erro): ?><div class="alerta alerta-erro" role="alert"><?= e($erro) ?></div><?php endif; ?>
<section class="cartao pilha">
  <p>Olá, <?= e($usuario['nome']) ?>! Como na abertura de uma conta, para começar informe <strong>um saldo inicial</strong>
    (quanto você tem hoje) <strong>ou a sua fonte de renda principal</strong>. Pode informar os dois.</p>
  <form method="post" action="onboarding.php" class="formulario">
    <?= csrf_campo() ?>
    <div class="campo">
      <label for="saldo">Saldo inicial (R$)</label>
      <input type="text" id="saldo" name="saldo" value="<?= e($v['saldo']) ?>" inputmode="decimal" maxlength="20" placeholder="0,00" aria-describedby="saldo-ajuda">
      <p class="ajuda" id="saldo-ajuda">Quanto você tem disponível hoje. Deixe em branco se preferir informar só a renda.</p>
    </div>
    <div class="campo-check">
      <input type="checkbox" id="saldo_negativo" name="saldo_negativo" value="1"<?= $v['saldo_negativo'] ? ' checked' : '' ?> aria-describedby="saldo-negativo-ajuda">
      <label for="saldo_negativo">Estou no negativo</label>
    </div>
    <p class="ajuda" id="saldo-negativo-ajuda">Marque se a conta está devendo (cheque especial, por exemplo). O valor acima vira saldo negativo.
      Enquanto o saldo estiver negativo, pagamentos de dívidas ficam bloqueados; registre seus recebimentos para voltar ao positivo.</p>

    <fieldset class="pilha">
      <legend>Fonte de renda principal (opcional)</legend>
      <p class="ajuda">Preencha o nome para cadastrar a fonte.</p>
      <div class="campo-linha">
        <div class="campo">
          <label for="fonte_nome">Nome</label>
          <input type="text" id="fonte_nome" name="fonte_nome" value="<?= e($v['fonte_nome']) ?>" maxlength="120" placeholder="Ex.: Salário da empresa" autocomplete="off">
        </div>
        <div class="campo">
          <label for="fonte_tipo">Tipo</label>
          <select id="fonte_tipo" name="fonte_tipo">
            <?php foreach (TIPOS_FONTE as $tipo): ?>
              <option value="<?= e($tipo) ?>"<?= $v['fonte_tipo'] === $tipo ? ' selected' : '' ?>><?= e(rotulo('tipo_fonte', $tipo)) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
      </div>
      <div class="campo-linha">
        <div class="campo">
          <label for="fonte_valor">Valor previsto (R$)</label>
          <input type="text" id="fonte_valor" name="fonte_valor" value="<?= e($v['fonte_valor']) ?>" inputmode="decimal" maxlength="20" placeholder="0,00">
        </div>
        <div class="campo">
          <label for="fonte_dia">Dia de recebimento</label>
          <input type="number" id="fonte_dia" name="fonte_dia" value="<?= e($v['fonte_dia']) ?>" min="1" max="31" step="1" inputmode="numeric">
        </div>
      </div>
      <div class="campo-check">
        <input type="checkbox" id="fonte_recorrente" name="fonte_recorrente" value="1"<?= $v['fonte_recorrente'] ? ' checked' : '' ?>>
        <label for="fonte_recorrente">Gerar recebimento previsto todo mês</label>
      </div>
    </fieldset>

    <div class="botoes">
      <button type="submit" class="botao botao-primario">Concluir configuração</button>
    </div>
  </form>
</section>
<?php require __DIR__ . '/../templates/rodape.php'; ?>
