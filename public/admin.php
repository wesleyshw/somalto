<?php
/**
 * Administração (só para ADMIN_EMAILS; para todos os outros, inclusive anônimos, responde 404).
 * Entrada: senha + código por e-mail. Não mostra nenhum dado financeiro (ver includes/admin.php).
 */
define('CSRF_DEPOIS', true); // primeiro o 404 para não-admin, depois o CSRF (não revela que a página existe)
require __DIR__ . '/../includes/bootstrap.php';
$admin = admin_exigir();
if (metodo_post()) {
    csrf_verificar();
}

$aba = (string) ($_GET['aba'] ?? 'geral');
if (!in_array($aba, ['geral', 'contas', 'saude', 'registro'], true)) {
    $aba = 'geral';
}
$conta_id = (int) ($_GET['conta'] ?? 0);
$erro = null;
$senha_post = is_string($_POST['senha'] ?? null) ? $_POST['senha'] : '';

if (metodo_post()) {
    $acao = post('acao', 30);
    $alvo = (int) post('conta', 12);
    $volta = 'admin.php?aba=contas&conta=' . $alvo;
    try {
        if ($acao === 'entrar_senha') {
            if ($senha_post === '' || !conferir_senha_atual($senha_post)) {
                throw new DomainException('Senha incorreta.');
            }
            admin_codigo_enviar($admin);
            flash('sucesso', 'Enviamos um código de 6 dígitos para o seu e-mail.');
            redirecionar('admin.php');
        } elseif ($acao === 'entrar_codigo') {
            if (!admin_codigo_conferir(post('codigo', 12))) {
                throw new DomainException('Código incorreto.');
            }
            redirecionar('admin.php');
        } elseif ($acao === 'sair_admin') {
            admin_sair();
            redirecionar('painel.php');
        }

        if (!admin_verificado()) {
            throw new DomainException('Seu acesso à administração expirou. Entre de novo.');
        }
        // Ações que mudam ou apagam dados pessoais pedem a senha de novo.
        $exige_senha = in_array($acao, ['suspender', 'trocar_email', 'encerrar'], true);
        if ($exige_senha && ($senha_post === '' || !conferir_senha_atual($senha_post))) {
            throw new DomainException('Senha incorreta.');
        }
        switch ($acao) {
            case 'suspender':
                admin_suspender($admin, $alvo, post('motivo', 300));
                flash('sucesso', 'Conta suspensa. As sessões dela foram encerradas.');
                break;
            case 'reativar':
                admin_reativar($admin, $alvo);
                flash('sucesso', 'Conta reativada.');
                break;
            case 'trocar_email':
                admin_trocar_email($admin, $alvo, post('email', 190));
                flash('sucesso', 'Pedido de troca registrado. O endereço atual recebeu um link para cancelar; sem cancelamento, a troca vale em '
                    . ADMIN_EMAIL_CARENCIA_DIAS . ' dias e o novo endereço precisará ser confirmado.');
                break;
            case 'cancelar_troca':
                admin_cancelar_troca_email($admin, $alvo);
                flash('sucesso', 'Pedido de troca de e-mail cancelado.');
                break;
            case 'encerrar':
                if (post('confirmacao', 20) !== 'ENCERRAR') {
                    throw new DomainException('Para confirmar, digite ENCERRAR.');
                }
                admin_encerrar($admin, $alvo, post('motivo', 300));
                flash('sucesso', 'Conta encerrada e anonimizada.');
                break;
            case 'desbloquear':
                admin_desbloquear($admin, $alvo);
                flash('sucesso', 'Bloqueios de tentativas removidos.');
                break;
            case 'reenviar':
                admin_reenviar_confirmacao($admin, $alvo);
                flash('sucesso', 'Link de confirmação reenviado.');
                break;
            default:
                throw new DomainException('Ação desconhecida.');
        }
        redirecionar($volta);
    } catch (DomainException $ex) {
        $erro = $ex->getMessage();
        if (in_array($acao, ['suspender', 'reativar', 'trocar_email', 'cancelar_troca', 'encerrar', 'desbloquear', 'reenviar'], true)) {
            $aba = 'contas';
            $conta_id = $alvo;
        }
    }
}

$rotulos_admin = [
    'adm_entrou' => 'Entrou na administração', 'adm_codigo_enviado' => 'Código de acesso enviado',
    'adm_codigo_falhou' => 'Código de acesso incorreto', 'adm_suspendeu' => 'Suspendeu conta',
    'adm_reativou' => 'Reativou conta', 'adm_trocou_email' => 'Trocou e-mail de conta', 'adm_pediu_troca_email' => 'Pediu troca de e-mail (com carência)',
    'adm_cancelou_troca_email' => 'Cancelou troca de e-mail pendente', 'adm_aviso_email_falhou' => 'Falhou o aviso ao e-mail antigo', 'adm_encerrou' => 'Encerrou conta',
    'adm_desbloqueou' => 'Removeu bloqueio de tentativas', 'adm_reenviou_confirmacao' => 'Reenviou confirmação de e-mail',
];
$selo_status = ['ativo' => 'ativa', 'suspenso' => 'atrasada', 'encerrado' => 'cancelada'];

$titulo = 'Administração';
$ativo = 'admin';
require __DIR__ . '/../templates/cabecalho.php';
?>
<div class="pagina-titulo">
  <h1>Administração</h1>
  <?php if (admin_verificado()): ?>
    <form method="post" action="admin.php"><?= csrf_campo() ?><input type="hidden" name="acao" value="sair_admin">
      <button type="submit" class="botao botao-secundario botao-pequeno">Sair da administração</button></form>
  <?php endif; ?>
</div>
<?php if ($erro): ?><div class="alerta alerta-erro" role="alert"><?= e($erro) ?></div><?php endif; ?>

<?php if (!admin_verificado()): ?>
  <section class="cartao pilha" aria-labelledby="entrar-titulo">
    <h2 class="cartao-titulo" id="entrar-titulo">Confirme que é você</h2>
    <?php if (empty($_SESSION['admin_codigo'])): ?>
      <p>Para entrar na administração, confirme sua senha. Enviaremos um código de 6 dígitos para <strong><?= e($admin['email']) ?></strong>.</p>
      <form method="post" action="admin.php" class="formulario">
        <?= csrf_campo() ?><input type="hidden" name="acao" value="entrar_senha">
        <div class="campo"><label for="senha" class="obrigatorio">Sua senha</label>
          <input type="password" id="senha" name="senha" required autocomplete="current-password"></div>
        <div class="botoes"><button type="submit" class="botao botao-primario">Enviar código</button></div>
      </form>
    <?php else: ?>
      <p>Digite o código de 6 dígitos enviado para <strong><?= e($admin['email']) ?></strong>. Ele vale por 10 minutos.</p>
      <form method="post" action="admin.php" class="formulario">
        <?= csrf_campo() ?><input type="hidden" name="acao" value="entrar_codigo">
        <div class="campo"><label for="codigo" class="obrigatorio">Código</label>
          <input type="text" id="codigo" name="codigo" required inputmode="numeric" pattern="[0-9 ]{6,7}" maxlength="7" autocomplete="one-time-code" autofocus></div>
        <div class="botoes"><button type="submit" class="botao botao-primario">Entrar</button></div>
      </form>
      <form method="post" action="admin.php" class="formulario">
        <?= csrf_campo() ?><input type="hidden" name="acao" value="entrar_senha">
        <details><summary>Não recebeu? Pedir outro código</summary>
          <div class="campo"><label for="senha2">Sua senha</label><input type="password" id="senha2" name="senha" required autocomplete="current-password"></div>
          <div class="botoes"><button type="submit" class="botao botao-secundario botao-pequeno">Enviar outro código</button></div>
        </details>
      </form>
    <?php endif; ?>
  </section>
<?php require __DIR__ . '/../templates/rodape.php'; exit; endif; ?>

<nav class="documentos-nav abas-admin" aria-label="Seções da administração">
  <?php foreach (['geral' => 'Visão geral', 'contas' => 'Contas', 'saude' => 'Saúde do sistema', 'registro' => 'Registro do admin'] as $k => $r): ?>
    <a href="admin.php?aba=<?= e($k) ?>"<?= $aba === $k ? ' aria-current="page"' : '' ?>><?= e($r) ?></a>
  <?php endforeach; ?>
</nav>
<p class="ajuda">A administração não mostra dados financeiros de ninguém (saldos, lançamentos, extratos). Cada ação fica registrada aqui e em "Meus acessos" da pessoa afetada.</p>

<?php if ($aba === 'geral'): $st = admin_estatisticas(); ?>
  <div class="grade">
    <div class="cartao indicador"><span class="indicador-rotulo">Contas ativas</span><span class="indicador-valor"><?= (int) $st['por_status']['ativo'] ?></span></div>
    <div class="cartao indicador"><span class="indicador-rotulo">E-mail confirmado</span><span class="indicador-valor"><?= (int) $st['confirmados'] ?></span></div>
    <div class="cartao indicador"><span class="indicador-rotulo">Entraram nos últimos 30 dias</span><span class="indicador-valor"><?= (int) $st['ativos_30d'] ?></span></div>
    <div class="cartao indicador"><span class="indicador-rotulo">Importações (30 dias)</span><span class="indicador-valor"><?= (int) $st['importacoes_30d'] ?></span></div>
    <div class="cartao indicador"><span class="indicador-rotulo">Configuração inicial concluída</span><span class="indicador-valor"><?= (int) $st['configurados'] ?></span></div>
    <div class="cartao indicador"><span class="indicador-rotulo">Suspensas</span><span class="indicador-valor"><?= (int) $st['por_status']['suspenso'] ?></span></div>
    <div class="cartao indicador"><span class="indicador-rotulo">Demonstrações (24 h)</span><span class="indicador-valor"><?= (int) $st['demos_24h'] ?></span></div>
    <div class="cartao indicador"><span class="indicador-rotulo">Encerradas</span><span class="indicador-valor"><?= (int) $st['por_status']['encerrado'] ?></span></div>
  </div>
  <section class="cartao" aria-labelledby="cad-titulo">
    <h2 class="cartao-titulo" id="cad-titulo">Cadastros por mês</h2>
    <?php if (!$st['cadastros_mes']): ?><p class="texto-suave">Nenhum cadastro nos últimos 6 meses.</p><?php else: ?>
    <div class="tabela-wrap"><table class="tabela"><thead><tr><th scope="col">Mês</th><th scope="col" class="num">Cadastros</th></tr></thead><tbody>
      <?php foreach ($st['cadastros_mes'] as $m): ?>
        <tr><td data-rotulo="Mês"><?= e(date('m/Y', strtotime($m['mes'] . '-01'))) ?></td><td data-rotulo="Cadastros" class="num"><?= (int) $m['n'] ?></td></tr>
      <?php endforeach; ?>
    </tbody></table></div>
    <?php endif; ?>
  </section>

<?php elseif ($aba === 'contas'): ?>
  <?php $conta = $conta_id ? admin_conta($conta_id) : null; ?>
  <?php if ($conta): ?>
    <section class="cartao pilha" aria-labelledby="conta-titulo">
      <h2 class="cartao-titulo" id="conta-titulo">Conta #<?= (int) $conta['id'] ?></h2>
      <dl class="detalhes">
        <dt>Nome</dt><dd><?= e($conta['nome']) ?></dd>
        <dt>E-mail</dt><dd><?= e($conta['email']) ?> <?= $conta['email_confirmado_em'] ? '<span class="selo selo-ativa">confirmado</span>' : '<span class="selo selo-pendente">não confirmado</span>' ?></dd>
        <dt>Situação</dt><dd><span class="selo selo-<?= e($selo_status[$conta['status']] ?? 'inativa') ?>"><?= e(rotulo('status', $conta['status'])) ?></span><?= $conta['bloqueado'] ? ' <span class="selo selo-atrasada">bloqueio de tentativas ativo</span>' : '' ?></dd>
        <dt>Criada em</dt><dd><?= e(data_hora_br($conta['criado_em'])) ?></dd>
        <dt>Último acesso</dt><dd><?= $conta['ultimo_acesso'] ? e(data_hora_br($conta['ultimo_acesso'])) : '—' ?></dd>
        <dt>Configuração inicial</dt><dd><?= (int) $conta['onboarding_concluido'] ? 'concluída' : 'pendente' ?></dd>
        <?php if ($conta['email_pendente']): ?><dt>Troca de e-mail pendente</dt><dd><?= e(admin_mascarar_email((string) $conta['email_pendente'])) ?> — vale em <?= e(data_hora_br($conta['email_pendente_ate'])) ?> se o endereço atual não cancelar</dd><?php endif; ?>
        <?php if ($conta['encerrado_em']): ?><dt>Encerrada em</dt><dd><?= e(data_hora_br($conta['encerrado_em'])) ?></dd><?php endif; ?>
      </dl>
      <?php if ($conta['e_admin']): ?>
        <p class="alerta alerta-info">Conta de administrador: não pode ser alterada por aqui.</p>
      <?php elseif ($conta['status'] !== 'encerrado'): ?>
        <div class="botoes">
          <?php if ($conta['bloqueado']): ?>
            <form method="post" action="admin.php"><?= csrf_campo() ?><input type="hidden" name="acao" value="desbloquear"><input type="hidden" name="conta" value="<?= (int) $conta['id'] ?>">
              <button type="submit" class="botao botao-secundario botao-pequeno">Remover bloqueio de tentativas</button></form>
          <?php endif; ?>
          <?php if ($conta['status'] === 'ativo' && !$conta['email_confirmado_em']): ?>
            <form method="post" action="admin.php"><?= csrf_campo() ?><input type="hidden" name="acao" value="reenviar"><input type="hidden" name="conta" value="<?= (int) $conta['id'] ?>">
              <button type="submit" class="botao botao-secundario botao-pequeno">Reenviar link de confirmação</button></form>
          <?php endif; ?>
          <?php if ($conta['status'] === 'suspenso'): ?>
            <form method="post" action="admin.php"><?= csrf_campo() ?><input type="hidden" name="acao" value="reativar"><input type="hidden" name="conta" value="<?= (int) $conta['id'] ?>">
              <button type="submit" class="botao botao-primario botao-pequeno">Reativar conta</button></form>
          <?php endif; ?>
        </div>

        <?php if ($conta['email_pendente']): ?>
          <form method="post" action="admin.php"><?= csrf_campo() ?><input type="hidden" name="acao" value="cancelar_troca"><input type="hidden" name="conta" value="<?= (int) $conta['id'] ?>">
            <button type="submit" class="botao botao-secundario botao-pequeno">Cancelar a troca de e-mail pendente</button></form>
        <?php endif; ?>
        <details class="pilha"><summary><strong>Trocar e-mail</strong> (pedido pelo canal de privacidade)</summary>
          <form method="post" action="admin.php" class="formulario">
            <?= csrf_campo() ?><input type="hidden" name="acao" value="trocar_email"><input type="hidden" name="conta" value="<?= (int) $conta['id'] ?>">
            <p class="ajuda">A troca não é imediata: o endereço atual recebe um link para cancelar e, sem cancelamento, a troca vale em
              <?= ADMIN_EMAIL_CARENCIA_DIAS ?> dias (o novo endereço ainda precisará ser confirmado). Até lá, a recuperação de senha continua indo para o endereço atual.</p>
            <div class="campo"><label for="novo-email" class="obrigatorio">Novo e-mail</label><input type="email" id="novo-email" name="email" required maxlength="190" autocomplete="off"></div>
            <div class="campo"><label for="senha-email" class="obrigatorio">Sua senha</label><input type="password" id="senha-email" name="senha" required autocomplete="current-password"></div>
            <div class="botoes"><button type="submit" class="botao botao-primario botao-pequeno">Trocar e-mail</button></div>
          </form>
        </details>

        <?php if ($conta['status'] === 'ativo'): ?>
        <details class="pilha"><summary><strong>Suspender conta</strong> (violação dos Termos, menor de idade, suspeita de invasão)</summary>
          <form method="post" action="admin.php" class="formulario">
            <?= csrf_campo() ?><input type="hidden" name="acao" value="suspender"><input type="hidden" name="conta" value="<?= (int) $conta['id'] ?>">
            <div class="campo"><label for="motivo-s" class="obrigatorio">Motivo</label><input type="text" id="motivo-s" name="motivo" required minlength="5" maxlength="200"></div>
            <div class="campo"><label for="senha-s" class="obrigatorio">Sua senha</label><input type="password" id="senha-s" name="senha" required autocomplete="current-password"></div>
            <div class="botoes"><button type="submit" class="botao botao-perigo botao-pequeno">Suspender</button></div>
          </form>
        </details>
        <?php endif; ?>

        <details class="pilha"><summary><strong>Encerrar e anonimizar</strong> (irreversível)</summary>
          <form method="post" action="admin.php" class="formulario confirmar" data-confirmar="Encerrar e anonimizar esta conta? Não dá para desfazer.">
            <?= csrf_campo() ?><input type="hidden" name="acao" value="encerrar"><input type="hidden" name="conta" value="<?= (int) $conta['id'] ?>">
            <p class="ajuda">Use para pedidos de eliminação feitos pelo canal de privacidade ou contas de menores de 18 anos. Os dados pessoais são anonimizados como no encerramento feito pela própria pessoa.</p>
            <div class="campo"><label for="motivo-e" class="obrigatorio">Motivo</label><input type="text" id="motivo-e" name="motivo" required minlength="5" maxlength="200"></div>
            <div class="campo"><label for="conf-e" class="obrigatorio">Digite ENCERRAR</label><input type="text" id="conf-e" name="confirmacao" required maxlength="20" autocomplete="off" autocapitalize="characters" spellcheck="false"></div>
            <div class="campo"><label for="senha-e" class="obrigatorio">Sua senha</label><input type="password" id="senha-e" name="senha" required autocomplete="current-password"></div>
            <div class="botoes"><button type="submit" class="botao botao-perigo botao-pequeno">Encerrar conta</button></div>
          </form>
        </details>
      <?php endif; ?>
      <p><a href="admin.php?aba=contas">← Voltar para a lista</a></p>
    </section>
  <?php else: ?>
    <?php
    $busca = mb_substr((string) ($_GET['busca'] ?? ''), 0, 100);
    $filtro = (string) ($_GET['status'] ?? '');
    $pagina = min(max(1, (int) ($_GET['pagina'] ?? 1)), 10000);
    $res = admin_buscar_contas($busca, $filtro, $pagina);
    ?>
    <form method="get" action="admin.php" class="formulario filtros">
      <input type="hidden" name="aba" value="contas">
      <div class="campo"><label for="busca">Nome ou e-mail</label><input type="search" id="busca" name="busca" value="<?= e($busca) ?>" maxlength="100"></div>
      <div class="campo"><label for="status">Situação</label>
        <select id="status" name="status"><option value="">Todas</option>
          <?php foreach (['ativo', 'suspenso', 'encerrado'] as $s): ?><option value="<?= $s ?>"<?= $filtro === $s ? ' selected' : '' ?>><?= e(rotulo('status', $s)) ?></option><?php endforeach; ?>
        </select></div>
      <div class="botoes"><button type="submit" class="botao botao-secundario">Buscar</button></div>
    </form>
    <div class="tabela-wrap"><table class="tabela">
      <thead><tr><th scope="col">Nome</th><th scope="col">E-mail</th><th scope="col">Situação</th><th scope="col">Criada</th><th scope="col">Último acesso</th><th scope="col"><span class="sr-only">Ações</span></th></tr></thead>
      <tbody>
        <?php if (!$res['linhas']): ?><tr><td colspan="6">Nenhuma conta encontrada.</td></tr><?php endif; ?>
        <?php foreach ($res['linhas'] as $c): ?>
          <tr>
            <td data-rotulo="Nome"><?= e($c['nome']) ?></td>
            <td data-rotulo="E-mail"><?= e($c['email']) ?></td>
            <td data-rotulo="Situação"><span class="selo selo-<?= e($selo_status[$c['status']] ?? 'inativa') ?>"><?= e(rotulo('status', $c['status'])) ?></span></td>
            <td data-rotulo="Criada" class="nowrap"><?= e(data_br(substr((string) $c['criado_em'], 0, 10))) ?></td>
            <td data-rotulo="Último acesso" class="nowrap"><?= $c['ultimo_acesso'] ? e(data_hora_br($c['ultimo_acesso'])) : '—' ?></td>
            <td><a href="admin.php?aba=contas&amp;conta=<?= (int) $c['id'] ?>">Gerenciar</a></td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table></div>
    <p class="botoes">
      <?php if ($pagina > 1): ?><a class="botao botao-secundario botao-pequeno" href="admin.php?<?= e(http_build_query(['aba' => 'contas', 'busca' => $busca, 'status' => $filtro, 'pagina' => $pagina - 1])) ?>">← Anteriores</a><?php endif; ?>
      <?php if ($res['tem_mais']): ?><a class="botao botao-secundario botao-pequeno" href="admin.php?<?= e(http_build_query(['aba' => 'contas', 'busca' => $busca, 'status' => $filtro, 'pagina' => $pagina + 1])) ?>">Próximas →</a><?php endif; ?>
    </p>
  <?php endif; ?>

<?php elseif ($aba === 'saude'): $sd = admin_saude(); ?>
  <section class="cartao pilha" aria-labelledby="saude-titulo">
    <h2 class="cartao-titulo" id="saude-titulo">Saúde do sistema</h2>
    <dl class="detalhes">
      <dt>PHP / banco</dt><dd><?= e($sd['php']) ?> / <?= e($sd['banco']) ?></dd>
      <dt>Envio de e-mail</dt><dd><?= e($sd['mail_modo']) ?>; falhas registradas neste mês: <strong class="<?= $sd['falhas_email_mes'] ? 'negativo' : '' ?>"><?= (int) $sd['falhas_email_mes'] ?></strong></dd>
      <dt>Tarefa diária</dt><dd><?= $sd['cron_web'] ? 'pelo primeiro acesso do dia' : 'pelo cron' ?>; última execução: <?= $sd['tarefa_diaria'] ? e(data_br($sd['tarefa_diaria'])) : 'nunca' ?><?= $sd['tarefa_diaria'] !== null && $sd['tarefa_diaria'] < hoje() ? ' <span class="selo selo-pendente">ainda não rodou hoje</span>' : '' ?></dd>
      <dt>Trava anti-exclusão no banco</dt><dd><?= (int) $sd['gatilhos'] ?> de 9 triggers<?= $sd['gatilhos'] < 9 ? ' (hospedagem sem permissão; o código não apaga registros)' : '' ?></dd>
      <dt>Pasta de registros</dt><dd><?= $sd['storage_gravavel'] ? 'gravável' : '<strong class="negativo">sem permissão de escrita</strong>' ?></dd>
    </dl>
  </section>
  <section class="cartao pilha" aria-labelledby="log-titulo">
    <h2 class="cartao-titulo" id="log-titulo">Registro da aplicação (últimas linhas)</h2>
    <pre class="log"><?= e(implode("\n", $sd['app_log']) ?: '(vazio)') ?></pre>
    <h2 class="cartao-titulo">Erros do PHP (últimas linhas)</h2>
    <pre class="log"><?= e(implode("\n", $sd['php_erros']) ?: '(vazio)') ?></pre>
  </section>

<?php else: $reg = admin_registro((int) $admin['id']); ?>
  <section class="cartao" aria-labelledby="reg-titulo">
    <h2 class="cartao-titulo" id="reg-titulo">Registro do admin (últimas 100 ações)</h2>
    <div class="tabela-wrap"><table class="tabela">
      <thead><tr><th scope="col">Quando</th><th scope="col">Ação</th><th scope="col">Conta</th><th scope="col">Motivo / detalhe</th><th scope="col">IP</th></tr></thead>
      <tbody>
        <?php if (!$reg): ?><tr><td colspan="5">Nenhuma ação registrada.</td></tr><?php endif; ?>
        <?php foreach ($reg as $r): $d = json_decode((string) $r['detalhes'], true) ?: []; ?>
          <tr>
            <td data-rotulo="Quando" class="nowrap"><?= e(data_hora_br($r['criado_em'])) ?></td>
            <td data-rotulo="Ação"><?= e($rotulos_admin[$r['acao']] ?? $r['acao']) ?></td>
            <td data-rotulo="Conta"><?= isset($d['conta']) ? '<a href="admin.php?aba=contas&amp;conta=' . (int) $d['conta'] . '">#' . (int) $d['conta'] . '</a>' : '—' ?></td>
            <td data-rotulo="Motivo"><?= e((string) ($d['motivo'] ?? (isset($d['para']) ? $d['de'] . ' → ' . $d['para'] : '—'))) ?></td>
            <td data-rotulo="IP"><?= e((string) ($r['ip'] ?? '—')) ?></td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table></div>
  </section>
<?php endif; ?>
<?php require __DIR__ . '/../templates/rodape.php'; ?>
