<?php
/** Meu perfil: dados, e-mail, lembretes, senha e privacidade. */
require __DIR__ . '/../includes/bootstrap.php';
$usuario = exigir_login();

$erros = ['dados' => null, 'email' => null, 'lembretes' => null, 'senha' => null];
$nome = $usuario['nome'];

if (metodo_post()) {
    $acao = post('acao', 20);
    try {
        if ($acao === 'nome') {
            $nome = trim(preg_replace('/\s+/', ' ', post('nome', 200)));
            if (mb_strlen($nome) < 2 || mb_strlen($nome) > 120) {
                throw new DomainException('Informe seu nome (2 a 120 caracteres).');
            }
            db_alterar('UPDATE usuarios SET nome = ? WHERE id = ?', [$nome, uid()]);
            auditar('nome_alterado');
            flash('sucesso', 'Nome atualizado.');
            redirecionar('perfil.php');
        } elseif ($acao === 'reenviar') {
            if ($usuario['email_confirmado_em']) {
                flash('info', 'Seu e-mail já está confirmado.');
                redirecionar('perfil.php');
            }
            $chave = 'confirmacao:' . uid();
            if (limite_bloqueado($chave)) {
                throw new DomainException('Você já pediu vários reenvios. Tente novamente em 1 hora.');
            }
            limite_registrar($chave, 3, 3600, 3600);
            try {
                enviar_confirmacao_email(uid());
            } catch (DomainException $ex) {
                throw $ex;
            } catch (Throwable $falha) {
                registrar_log('perfil: falha ao reenviar confirmação para usuário ' . uid() . ': ' . $falha->getMessage());
                throw new DomainException('Não foi possível enviar o e-mail agora. Tente novamente mais tarde.');
            }
            flash('sucesso', 'Enviamos um novo link de confirmação para ' . $usuario['email'] . '.');
            redirecionar('perfil.php');
        } elseif ($acao === 'lembretes') {
            $quer = ($_POST['lembrete_email'] ?? '') === '1';
            db_alterar('UPDATE usuarios SET lembrete_email = ? WHERE id = ?', [$quer ? 1 : 0, uid()]);
            auditar('lembrete_email', ['ativo' => $quer]);
            if ($quer && !$usuario['email_confirmado_em']) {
                flash('aviso', 'Preferência salva. Os lembretes só serão enviados depois que você confirmar o e-mail.');
            } else {
                flash('sucesso', $quer ? 'Lembretes por e-mail ativados.' : 'Lembretes por e-mail desativados.');
            }
            redirecionar('perfil.php');
        } elseif ($acao === 'senha') {
            $atual = is_string($_POST['senha_atual'] ?? null) ? $_POST['senha_atual'] : '';
            $nova = is_string($_POST['senha_nova'] ?? null) ? $_POST['senha_nova'] : '';
            $confirmacao = is_string($_POST['senha_confirmacao'] ?? null) ? $_POST['senha_confirmacao'] : '';
            if ($atual === '' || $nova === '') {
                throw new DomainException('Preencha a senha atual e a nova senha.');
            }
            if ($nova !== $confirmacao) {
                throw new DomainException('A confirmação não confere com a nova senha.');
            }
            if (!conferir_senha_atual($atual)) {
                throw new DomainException('Senha atual incorreta.');
            }
            if (hash_equals($atual, $nova)) {
                throw new DomainException('A nova senha deve ser diferente da atual.');
            }
            $id = uid();
            trocar_senha($id, $nova);
            abrir_sessao_usuario(db_linha('SELECT * FROM usuarios WHERE id = ?', [$id]));
            flash('sucesso', 'Senha alterada. As outras sessões abertas foram encerradas.');
            redirecionar('perfil.php');
        } else {
            throw new DomainException('Ação inválida.');
        }
    } catch (DomainException $ex) {
        $secao = ['nome' => 'dados', 'reenviar' => 'email', 'lembretes' => 'lembretes', 'senha' => 'senha'][$acao] ?? 'dados';
        $erros[$secao] = $ex->getMessage();
    }
}

$titulo = 'Meu perfil';
$ativo = 'perfil';
require __DIR__ . '/../templates/cabecalho.php';
?>
<div class="pagina-titulo"><h1>Meu perfil</h1></div>

<div class="grade-2">
  <section class="cartao" id="dados" aria-labelledby="dados-titulo">
    <h2 class="cartao-titulo" id="dados-titulo">Dados pessoais</h2>
    <?php if ($erros['dados']): ?><div class="alerta alerta-erro" role="alert"><?= e($erros['dados']) ?></div><?php endif; ?>
    <form method="post" action="perfil.php" class="formulario">
      <?= csrf_campo() ?>
      <input type="hidden" name="acao" value="nome">
      <div class="campo">
        <label for="nome" class="obrigatorio">Nome</label>
        <input type="text" id="nome" name="nome" value="<?= e($nome) ?>" required minlength="2" maxlength="120" autocomplete="name">
      </div>
      <div class="botoes">
        <button type="submit" class="botao botao-primario">Salvar nome</button>
      </div>
    </form>
  </section>

  <section class="cartao" id="email" aria-labelledby="email-titulo">
    <h2 class="cartao-titulo" id="email-titulo">E-mail</h2>
    <?php if ($erros['email']): ?><div class="alerta alerta-erro" role="alert"><?= e($erros['email']) ?></div><?php endif; ?>
    <dl class="detalhes">
      <dt>Endereço</dt>
      <dd><?= e($usuario['email']) ?></dd>
      <dt>Situação</dt>
      <dd>
        <?php if ($usuario['email_confirmado_em']): ?>
          <span class="selo selo-efetivada">Confirmado</span> em <?= e(data_hora_br($usuario['email_confirmado_em'])) ?>
        <?php else: ?>
          <span class="selo selo-pendente">Não confirmado</span>
        <?php endif; ?>
      </dd>
    </dl>
    <?php if (!$usuario['email_confirmado_em']): ?>
      <p>Confirme o e-mail para receber lembretes e poder recuperar a senha. Não recebeu o link? Verifique a caixa de spam ou peça outro.</p>
      <form method="post" action="perfil.php">
        <?= csrf_campo() ?>
        <input type="hidden" name="acao" value="reenviar">
        <button type="submit" class="botao">Reenviar confirmação</button>
      </form>
    <?php endif; ?>
  </section>

  <section class="cartao" id="lembretes" aria-labelledby="lembretes-titulo">
    <h2 class="cartao-titulo" id="lembretes-titulo">Lembretes</h2>
    <?php if ($erros['lembretes']): ?><div class="alerta alerta-erro" role="alert"><?= e($erros['lembretes']) ?></div><?php endif; ?>
    <form method="post" action="perfil.php" class="formulario">
      <?= csrf_campo() ?>
      <input type="hidden" name="acao" value="lembretes">
      <div class="campo-check">
        <input type="checkbox" id="lembrete_email" name="lembrete_email" value="1"<?= (int) $usuario['lembrete_email'] ? ' checked' : '' ?> aria-describedby="lembrete-ajuda">
        <label for="lembrete_email">Receber lembretes de vencimento por e-mail</label>
      </div>
      <p class="ajuda" id="lembrete-ajuda">
        <?php if ($usuario['email_confirmado_em']): ?>
          Avisamos quando uma conta estiver perto de vencer ou atrasada.
        <?php else: ?>
          Só funciona depois que você confirmar o seu e-mail.
        <?php endif; ?>
      </p>
      <div class="botoes">
        <button type="submit" class="botao botao-primario">Salvar preferência</button>
      </div>
    </form>
  </section>

  <section class="cartao" id="senha" aria-labelledby="senha-titulo">
    <h2 class="cartao-titulo" id="senha-titulo">Trocar senha</h2>
    <?php if ($erros['senha']): ?><div class="alerta alerta-erro" role="alert"><?= e($erros['senha']) ?></div><?php endif; ?>
    <form method="post" action="perfil.php" class="formulario">
      <?= csrf_campo() ?>
      <input type="hidden" name="acao" value="senha">
      <input type="text" name="username" value="<?= e($usuario['email']) ?>" autocomplete="username" hidden>
      <div class="campo">
        <label for="senha_atual" class="obrigatorio">Senha atual</label>
        <input type="password" id="senha_atual" name="senha_atual" required maxlength="255" autocomplete="current-password">
      </div>
      <div class="campo">
        <label for="senha_nova" class="obrigatorio">Nova senha</label>
        <input type="password" id="senha_nova" name="senha_nova" required minlength="<?= SENHA_MINIMA ?>" maxlength="<?= SENHA_MAXIMA ?>" autocomplete="new-password" aria-describedby="senha-nova-ajuda">
        <p class="ajuda" id="senha-nova-ajuda">Mínimo de <?= SENHA_MINIMA ?> caracteres, com letras e números. As outras sessões abertas serão encerradas.</p>
      </div>
      <div class="campo">
        <label for="senha_confirmacao" class="obrigatorio">Confirmar nova senha</label>
        <input type="password" id="senha_confirmacao" name="senha_confirmacao" required minlength="<?= SENHA_MINIMA ?>" maxlength="<?= SENHA_MAXIMA ?>" autocomplete="new-password">
      </div>
      <div class="botoes">
        <button type="submit" class="botao botao-primario">Trocar senha</button>
      </div>
    </form>
  </section>
</div>

<section class="cartao" id="privacidade" aria-labelledby="privacidade-titulo">
  <h2 class="cartao-titulo" id="privacidade-titulo">Privacidade e conta</h2>
  <ul>
    <li><a href="meus_acessos.php">Meus acessos</a> — histórico de entradas e ações na conta.</li>
    <li><a href="exportar_dados.php">Exportar meus dados</a> — baixe uma cópia de tudo que está no Somalto.</li>
    <li><a href="privacidade.php#direitos">Seus direitos (LGPD)</a> — o que você pode pedir e como, inclusive pelo canal de privacidade.</li>
    <li><a href="encerrar_conta.php">Encerrar conta</a></li>
  </ul>
</section>
<?php require __DIR__ . '/../templates/rodape.php'; ?>
