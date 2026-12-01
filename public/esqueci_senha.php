<?php
/** Esqueci minha senha: pede o link de redefinição (resposta sempre neutra). */
require __DIR__ . '/../includes/bootstrap.php';

$erro = null;
$email = '';

if (metodo_post()) {
    $email = post('email', 190);
    if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $erro = 'Informe um e-mail válido.';
    } else {
        solicitar_redefinicao($email);
        flash('info', 'Se houver uma conta com esse e-mail, enviaremos em instantes um link para criar uma nova senha. O link vale por 1 hora.');
        redirecionar('esqueci_senha.php');
    }
}

$titulo = 'Esqueci minha senha';
require __DIR__ . '/../templates/cabecalho_publico.php';
?>
<section class="cartao">
  <h1 class="cartao-titulo">Esqueci minha senha</h1>
  <p>Informe o e-mail da sua conta. Se houver uma conta com ele, você receberá um link para criar uma nova senha.</p>
  <?php if ($erro): ?><div class="alerta alerta-erro" role="alert"><?= e($erro) ?></div><?php endif; ?>
  <form method="post" action="esqueci_senha.php" class="formulario">
    <?= csrf_campo() ?>
    <div class="campo">
      <label for="email" class="obrigatorio">E-mail</label>
      <input type="email" id="email" name="email" value="<?= e($email) ?>" required maxlength="190" autocomplete="email" autofocus>
    </div>
    <div class="botoes">
      <button type="submit" class="botao botao-primario">Enviar link</button>
      <a href="login.php">Voltar para o login</a>
    </div>
  </form>
</section>
<?php require __DIR__ . '/../templates/rodape_publico.php'; ?>
