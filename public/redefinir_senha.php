<?php
/** Redefinir senha pelo link enviado por e-mail (token de uso único, 1 hora). */
require __DIR__ . '/../includes/bootstrap.php';
header('Referrer-Policy: no-referrer'); // o token está na URL: não vazar para outros sites

$token = metodo_post() ? post('token', 64) : get('token', 64);
$usuario_id = $token !== '' ? token_validar($token, 'redefinicao') : null;
$erro = null;

if (metodo_post() && $usuario_id !== null) {
    $senha = is_string($_POST['senha'] ?? null) ? $_POST['senha'] : '';
    $confirmacao = is_string($_POST['senha_confirmacao'] ?? null) ? $_POST['senha_confirmacao'] : '';
    $u = db_linha('SELECT id, nome, email FROM usuarios WHERE id = ?', [$usuario_id]);
    if ($senha !== $confirmacao) {
        $erro = 'A confirmação não confere com a nova senha.';
    } else {
        $erro = validar_nova_senha($senha, (string) $u['email'], (string) $u['nome']);
    }
    if ($erro === null) {
        try {
            db_transacao(function () use ($token, $usuario_id, $senha) {
                if (token_consumir($token, 'redefinicao') !== $usuario_id) {
                    throw new DomainException('Este link não é mais válido. Peça um novo.');
                }
                trocar_senha($usuario_id, $senha); // também derruba as sessões abertas
                // Quem abriu o link provou que controla a caixa de e-mail: o e-mail fica confirmado.
                db_alterar('UPDATE usuarios SET email_confirmado_em = COALESCE(email_confirmado_em, NOW()) WHERE id = ?', [$usuario_id]);
            });
            limite_zerar('login:conta:id:' . $usuario_id);
            auditar('senha_redefinida', [], $usuario_id);
            if (usuario_atual() !== null) {
                encerrar_sessao();
                session_start();
            }
            flash('sucesso', 'Senha alterada. Entre com a nova senha.');
            redirecionar('login.php');
        } catch (DomainException $ex) {
            $erro = $ex->getMessage();
            $usuario_id = token_validar($token, 'redefinicao');
        }
    }
}

$titulo = 'Criar nova senha';
require __DIR__ . '/../templates/cabecalho_publico.php';
?>
<section class="cartao">
  <h1 class="cartao-titulo">Criar nova senha</h1>
  <?php if ($usuario_id === null): ?>
    <div class="alerta alerta-erro" role="alert">Este link é inválido, já foi usado ou expirou.</div>
    <p><a class="botao botao-primario" href="esqueci_senha.php">Pedir um novo link</a></p>
  <?php else: ?>
    <?php if ($erro): ?><div class="alerta alerta-erro" role="alert"><?= e($erro) ?></div><?php endif; ?>
    <form method="post" action="redefinir_senha.php" class="formulario">
      <?= csrf_campo() ?>
      <input type="hidden" name="token" value="<?= e($token) ?>">
      <div class="campo">
        <label for="senha" class="obrigatorio">Nova senha</label>
        <input type="password" id="senha" name="senha" required minlength="<?= SENHA_MINIMA ?>" maxlength="<?= SENHA_MAXIMA ?>" autocomplete="new-password" autofocus aria-describedby="senha-ajuda">
        <p class="ajuda" id="senha-ajuda">Pelo menos <?= SENHA_MINIMA ?> caracteres, com letras e números.</p>
      </div>
      <div class="campo">
        <label for="senha_confirmacao" class="obrigatorio">Repita a nova senha</label>
        <input type="password" id="senha_confirmacao" name="senha_confirmacao" required maxlength="<?= SENHA_MAXIMA ?>" autocomplete="new-password">
      </div>
      <div class="botoes">
        <button type="submit" class="botao botao-primario">Salvar nova senha</button>
      </div>
    </form>
  <?php endif; ?>
</section>
<?php require __DIR__ . '/../templates/rodape_publico.php'; ?>
