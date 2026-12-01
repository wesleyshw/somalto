<?php
/** Encerrar conta (LGPD): anonimiza os dados pessoais e os textos livres; ficam só valores e datas, sem identificação. */
require __DIR__ . '/../includes/bootstrap.php';
$usuario = exigir_login();
$erro = null;

if (metodo_post()) {
    $senha = is_string($_POST['senha'] ?? null) ? $_POST['senha'] : '';
    $frase = post('confirmacao', 20);
    if ($senha === '' || $frase === '') {
        $erro = 'Informe sua senha e digite ENCERRAR para confirmar.';
    } elseif ($frase !== 'ENCERRAR') {
        $erro = 'Para confirmar, digite ENCERRAR (em letras maiúsculas).';
    } elseif (!conferir_senha_atual($senha)) {
        $erro = 'Senha incorreta.';
    } else {
        $id = uid();
        conta_anonimizar($id);
        encerramento_registrar($id);
        auditar('conta_encerrada', [], $id);
        encerrar_sessao();
        session_start();
        flash('sucesso', 'Sua conta foi encerrada e seus dados pessoais foram anonimizados. Obrigado por usar o Somalto.');
        redirecionar('login.php');
    }
}

$titulo = 'Encerrar conta';
$ativo = 'perfil';
require __DIR__ . '/../templates/cabecalho.php';
?>
<div class="pagina-titulo"><h1>Encerrar conta</h1> <div class="acoes"><a class="botao botao-secundario" href="perfil.php">Voltar ao perfil</a></div></div>
<?php if ($erro): ?><div class="alerta alerta-erro" role="alert"><?= e($erro) ?></div><?php endif; ?>
<section class="cartao pilha">
  <h2 class="cartao-titulo">O que acontece ao encerrar</h2>
  <ul>
    <li>Você sai do Somalto e <strong>não consegue mais entrar</strong> com este e-mail e senha.</li>
    <li>Seu nome e e-mail são <strong>substituídos por dados anônimos</strong> e a senha é descartada.</li>
    <li>Lembretes por e-mail param imediatamente.</li>
    <li>Os lançamentos financeiros <strong>não são apagados</strong> (regra de integridade do sistema), mas ficam <strong>anonimizados</strong>:
      descrições, nomes de credores, fontes, categorias e arquivos importados viram textos genéricos, e o registro de acessos perde IP e navegador.
      Sobram só valores, datas e tipos, sem como identificar você.</li>
    <li>Esta ação <strong>não pode ser desfeita</strong>. Se quiser uma cópia, <a href="exportar_dados.php">exporte seus dados</a> antes.</li>
  </ul>
</section>
<section class="cartao">
  <form method="post" action="encerrar_conta.php" class="formulario confirmar" data-confirmar="Encerrar sua conta definitivamente?">
    <?= csrf_campo() ?>
    <div class="campo">
      <label for="senha" class="obrigatorio">Sua senha atual</label>
      <input type="password" id="senha" name="senha" required maxlength="255" autocomplete="current-password">
    </div>
    <div class="campo">
      <label for="confirmacao" class="obrigatorio">Digite ENCERRAR para confirmar</label>
      <input type="text" id="confirmacao" name="confirmacao" required maxlength="20" autocomplete="off" autocapitalize="characters" spellcheck="false">
    </div>
    <div class="botoes">
      <button type="submit" class="botao botao-perigo">Encerrar minha conta</button>
      <a href="perfil.php">Cancelar</a>
    </div>
  </form>
</section>
<?php require __DIR__ . '/../templates/rodape.php'; ?>
