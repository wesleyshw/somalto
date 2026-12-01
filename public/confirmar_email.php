<?php
/**
 * Confirma o e-mail pelo link enviado (token de uso único, 48 horas).
 * O GET só mostra um botão; a confirmação acontece no POST. Assim, antivírus e
 * pré-visualizadores de link que abrem a URL não consomem o token sozinhos.
 */
require __DIR__ . '/../includes/bootstrap.php';
header('Referrer-Policy: no-referrer'); // o token está na URL

$token = metodo_post() ? post('token', 64) : get('token', 64);

if (metodo_post()) {
    $usuario_id = $token !== '' ? token_consumir($token, 'confirmacao') : null;
    if ($usuario_id !== null) {
        db_alterar(
            'UPDATE usuarios SET email_confirmado_em = COALESCE(email_confirmado_em, NOW()) WHERE id = ?',
            [$usuario_id]
        );
        auditar('email_confirmado', [], $usuario_id);
        flash('sucesso', 'E-mail confirmado. Obrigado!');
        redirecionar(usuario_atual() !== null ? 'painel.php' : 'login.php');
    }
    $valido = false;
} else {
    $valido = $token !== '' && token_validar($token, 'confirmacao') !== null;
}

if (!$valido) {
    http_response_code(400);
}
$titulo = 'Confirmar e-mail';
require __DIR__ . '/../templates/cabecalho_publico.php';
?>
<section class="cartao">
  <h1 class="cartao-titulo">Confirmar e-mail</h1>
  <?php if ($valido): ?>
    <p>Clique no botão para confirmar que este endereço de e-mail é seu.</p>
    <form method="post" action="confirmar_email.php" class="formulario">
      <?= csrf_campo() ?>
      <input type="hidden" name="token" value="<?= e($token) ?>">
      <div class="botoes"><button type="submit" class="botao botao-primario">Confirmar meu e-mail</button></div>
    </form>
  <?php else: ?>
    <div class="alerta alerta-erro" role="alert">Este link é inválido, já foi usado ou expirou.</div>
    <p>Entre na sua conta e peça um novo link em <strong>Perfil</strong>.</p>
    <p><a class="botao botao-primario" href="login.php">Ir para o login</a></p>
  <?php endif; ?>
</section>
<?php require __DIR__ . '/../templates/rodape_publico.php'; ?>
