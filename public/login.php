<?php
/** Entrar (RF02). */
require __DIR__ . '/../includes/bootstrap.php';

if (usuario_atual()) {
    redirecionar('painel.php');
}

$volta = url_interna_segura(metodo_post() ? post('volta', 200) : get('volta', 200), 'painel.php');
$email = '';
$erro = null;

if (metodo_post()) {
    $email = post('email', 190);
    $senha = is_string($_POST['senha'] ?? null) ? $_POST['senha'] : '';
    if ($email === '' || $senha === '') {
        $erro = 'Informe e-mail e senha.';
    } else {
        $erro = fazer_login($email, $senha);
        if ($erro === null) {
            redirecionar($volta);
        }
    }
}

$titulo = 'Entrar';
require __DIR__ . '/../templates/cabecalho_publico.php';
?>
<section class="cartao">
  <h1 class="cartao-titulo">Entrar</h1>
  <?php if ($erro): ?><div class="alerta alerta-erro" role="alert"><?= e($erro) ?></div><?php endif; ?>
  <form method="post" action="login.php" class="formulario">
    <?= csrf_campo() ?>
    <input type="hidden" name="volta" value="<?= e($volta) ?>">
    <div class="campo">
      <label for="email" class="obrigatorio">E-mail</label>
      <input type="email" id="email" name="email" value="<?= e($email) ?>" required maxlength="190" autocomplete="email" autofocus>
    </div>
    <div class="campo">
      <label for="senha" class="obrigatorio">Senha</label>
      <input type="password" id="senha" name="senha" required maxlength="255" autocomplete="current-password">
    </div>
    <div class="botoes">
      <button type="submit" class="botao botao-primario">Entrar</button>
      <a href="esqueci_senha.php">Esqueci minha senha</a>
    </div>
  </form>
  <p>Ainda não tem conta? <a href="cadastro.php">Criar conta</a></p>
  <form method="post" action="demo.php" class="demo-entrada">
    <?= csrf_campo() ?>
    <button type="submit" class="botao botao-secundario">Experimentar sem cadastro</button>
    <p class="ajuda">Abre uma conta de demonstração com dados fictícios, apagada (anonimizada) em 24 horas.
      Ao experimentar, você concorda com os <a href="termos.php">Termos de Uso</a>.</p>
  </form>
</section>
<?php require __DIR__ . '/../templates/rodape_publico.php'; ?>
