<?php
/** Criar conta (RF01). */
require __DIR__ . '/../includes/bootstrap.php';

if (usuario_atual()) {
    redirecionar('painel.php');
}

$nome = '';
$email = '';
$aceite = false;
$erro = null;

if (metodo_post()) {
    $nome = post('nome', 120);
    $email = post('email', 190);
    $senha = is_string($_POST['senha'] ?? null) ? $_POST['senha'] : '';
    $confirmacao = is_string($_POST['senha_confirmacao'] ?? null) ? $_POST['senha_confirmacao'] : '';
    $aceite = ($_POST['aceite'] ?? '') === '1';
    $chave_limite = 'cadastro:ip:' . ip_para_limite(ip_cliente());

    try {
        if (limite_bloqueado($chave_limite)) {
            throw new DomainException('Muitas tentativas de cadastro. Tente novamente mais tarde.');
        }
        limite_registrar($chave_limite, 10, 3600, 3600);
        if ($senha !== $confirmacao) {
            throw new DomainException('A confirmação não confere com a senha.');
        }
        if (!$aceite) {
            throw new DomainException('Para criar a conta, declare ter 18 anos ou mais e aceite os Termos de Uso e a Política de Privacidade.');
        }
        $id = cadastrar_usuario($nome, $email, $senha);
        abrir_sessao_usuario(db_linha('SELECT * FROM usuarios WHERE id = ?', [$id]));
        try {
            enviar_confirmacao_email($id);
        } catch (Throwable $falha) {
            registrar_log('cadastro: falha ao enviar confirmação para usuário ' . $id . ': ' . $falha->getMessage());
        }
        auditar('cadastro', [], $id);
        flash('sucesso', 'Conta criada! Enviamos um link de confirmação para o seu e-mail.');
        redirecionar('onboarding.php');
    } catch (DomainException $ex) {
        $erro = $ex->getMessage();
    }
}

$titulo = 'Criar conta';
require __DIR__ . '/../templates/cabecalho_publico.php';
?>
<section class="cartao">
  <h1 class="cartao-titulo">Criar conta</h1>
  <?php if ($erro): ?><div class="alerta alerta-erro" role="alert"><?= e($erro) ?></div><?php endif; ?>
  <form method="post" action="cadastro.php" class="formulario">
    <?= csrf_campo() ?>
    <div class="campo">
      <label for="nome" class="obrigatorio">Nome</label>
      <input type="text" id="nome" name="nome" value="<?= e($nome) ?>" required minlength="2" maxlength="120" autocomplete="name" autofocus>
    </div>
    <div class="campo">
      <label for="email" class="obrigatorio">E-mail</label>
      <input type="email" id="email" name="email" value="<?= e($email) ?>" required maxlength="190" autocomplete="email">
    </div>
    <div class="campo">
      <label for="senha" class="obrigatorio">Senha</label>
      <input type="password" id="senha" name="senha" required minlength="<?= SENHA_MINIMA ?>" maxlength="<?= SENHA_MAXIMA ?>" autocomplete="new-password" aria-describedby="senha-ajuda">
      <p class="ajuda" id="senha-ajuda">Mínimo de <?= SENHA_MINIMA ?> caracteres, com letras e números.</p>
    </div>
    <div class="campo">
      <label for="senha_confirmacao" class="obrigatorio">Confirmar senha</label>
      <input type="password" id="senha_confirmacao" name="senha_confirmacao" required minlength="<?= SENHA_MINIMA ?>" maxlength="<?= SENHA_MAXIMA ?>" autocomplete="new-password">
    </div>
    <div class="campo-check">
      <input type="checkbox" id="aceite" name="aceite" value="1" required<?= $aceite ? ' checked' : '' ?>>
      <label for="aceite" class="obrigatorio">Declaro ter 18 anos ou mais e aceito os <a href="termos.php">Termos de Uso</a>. Li a <a href="privacidade.php">Política de Privacidade</a>.</label>
    </div>
    <div class="botoes">
      <button type="submit" class="botao botao-primario">Criar conta</button>
    </div>
  </form>
  <p>Já tem conta? <a href="login.php">Entrar</a></p>
</section>
<?php require __DIR__ . '/../templates/rodape_publico.php'; ?>
