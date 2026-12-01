<?php
/**
 * Cancela um pedido de troca de e-mail feito pelo administrador (link enviado ao endereço ATUAL da conta).
 * O GET só mostra um botão; o cancelamento acontece no POST (pré-visualizadores de link não consomem o token).
 */
require __DIR__ . '/../includes/bootstrap.php';
header('Referrer-Policy: no-referrer'); // o token está na URL

$token = metodo_post() ? post('token', 64) : get('token', 64);
$resultado = null;
if (metodo_post()) {
    $resultado = $token !== '' && email_pendente_cancelar_por_token($token);
    if (!$resultado) {
        http_response_code(400);
    }
} elseif ($token === '' || token_validar($token, 'cancelar_email') === null) {
    http_response_code(400);
    $resultado = false;
}

$titulo = 'Cancelar troca de e-mail';
require __DIR__ . '/../templates/cabecalho_publico.php';
?>
<section class="cartao pilha">
  <h1 class="cartao-titulo">Cancelar troca de e-mail</h1>
  <?php if ($resultado === true): ?>
    <div class="alerta alerta-sucesso" role="status">Pronto: a troca foi cancelada e o e-mail da sua conta continua o mesmo.</div>
    <p>Se você não fez esse pedido, troque sua senha em <a href="esqueci_senha.php">Esqueci minha senha</a> e avise pelo canal de
      privacidade (veja a <a href="privacidade.php">Política de Privacidade</a>).</p>
  <?php elseif ($resultado === false): ?>
    <div class="alerta alerta-erro" role="alert">Este link não é válido: já foi usado, expirou ou a troca já foi aplicada.</div>
  <?php else: ?>
    <p>Recebemos um pedido para trocar o e-mail da sua conta no Somalto. Se você <strong>não</strong> pediu isso, cancele:</p>
    <form method="post" action="cancelar_troca_email.php">
      <?= csrf_campo() ?>
      <input type="hidden" name="token" value="<?= e($token) ?>">
      <button type="submit" class="botao botao-perigo">Cancelar a troca de e-mail</button>
    </form>
  <?php endif; ?>
</section>
<?php require __DIR__ . '/../templates/rodape_publico.php'; ?>
