<?php
/**
 * Portão de senha (RNF01 / Figura 2 — "Validar identidade"): confirma a senha do usuário logado
 * antes de uma operação sensível e volta para a página de origem.
 */
require __DIR__ . '/../includes/bootstrap.php';
$usuario = exigir_login();

$volta = url_interna_segura(metodo_post() ? post('volta', 500) : get('volta', 500), 'painel.php');
$erro = null;

if (metodo_post()) {
    $senha = (string) ($_POST['senha'] ?? '');
    if ($senha !== '' && conferir_senha_atual($senha)) {
        redirecionar($volta);
    }
    $erro = 'Senha inválida. Tente novamente.';
}

$titulo = 'Confirmar senha';
$ativo = '';
require __DIR__ . '/../templates/cabecalho.php';
?>
<div class="pagina-titulo"><h1>Confirme sua identidade</h1></div>

<?php if ($erro): ?><div class="alerta alerta-erro" role="alert"><?= e($erro) ?></div><?php endif; ?>

<form method="post" action="confirmar_senha.php" class="formulario cartao">
  <?= csrf_campo() ?>
  <input type="hidden" name="volta" value="<?= e($volta) ?>">
  <p>Esta área mostra informações sensíveis. Por segurança, digite sua senha para continuar.</p>
  <div class="campo">
    <label for="senha" class="obrigatorio">Senha</label>
    <input type="password" id="senha" name="senha" required autofocus autocomplete="current-password" maxlength="4096">
  </div>
  <div class="botoes">
    <button type="submit" class="botao botao-primario">Confirmar</button>
    <a class="botao botao-secundario" href="painel.php">Cancelar</a>
  </div>
</form>
<?php require __DIR__ . '/../templates/rodape.php'; ?>
