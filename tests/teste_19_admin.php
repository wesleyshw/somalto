<?php
// Administração: quem é admin, segundo fator, nenhuma coluna financeira, ações e registros.

$senha = 'Cofre2026segura';
espera_erro(fn() => cadastrar_usuario('Posseiro', 'ADMIN-teste@teste.local', $senha), 'Não foi possível', 'admin: e-mail de admin não pode ser cadastrado pela web');
// Como na implantação: a conta é criada antes e só depois o e-mail entra em ADMIN_EMAILS.
$admin_id = cadastrar_usuario('Pessoa Administradora', 'futuro-admin@teste.local', $senha);
db_alterar('UPDATE usuarios SET email = ? WHERE id = ?', ['admin-teste@teste.local', $admin_id]);
$outro_admin = cadastrar_usuario('Outra Administradora', 'futuro-outro@teste.local', $senha);
db_alterar('UPDATE usuarios SET email = ? WHERE id = ?', ['outro-admin@teste.local', $outro_admin]);
$alvo = cadastrar_usuario('Pessoa Comum', 'comum-admin@teste.local', $senha);
db_alterar('UPDATE usuarios SET email_confirmado_em = NOW() WHERE id = ?', [$outro_admin]);

logar_como($admin_id);
verificar(!e_admin(usuario_atual()), 'admin: e-mail da lista mas NÃO confirmado não é admin');
db_alterar('UPDATE usuarios SET email_confirmado_em = NOW() WHERE id = ?', [$admin_id]);
usuario_atual(true);
$admin = usuario_atual();
verificar(e_admin($admin), 'admin: e-mail da lista e confirmado é admin (sem diferença de maiúsculas)');
logar_como($alvo);
db_alterar('UPDATE usuarios SET email_confirmado_em = NOW() WHERE id = ?', [$alvo]);
verificar(!e_admin(usuario_atual(true)), 'admin: conta comum confirmada não é admin');
verificar(!e_admin(null), 'admin: anônimo não é admin');

// Segundo fator
logar_como($admin_id);
verificar(!admin_verificado(), 'admin: sem código, não está verificado');
$_SESSION['admin_codigo'] = ['hash' => hash_hmac('sha256', '123456', csrf_token()), 'expira' => time() + 600, 'tentativas' => 0];
verificar(!admin_codigo_conferir('654321'), 'admin: código errado recusado');
verificar(admin_codigo_conferir('123 456'), 'admin: código certo (com espaço) aceito');
verificar(admin_verificado(), 'admin: verificado depois do código');
$_SESSION['admin_ate'] = time() - 1;
verificar(!admin_verificado(), 'admin: acesso expira');
$_SESSION['admin_codigo'] = ['hash' => hash_hmac('sha256', '111111', csrf_token()), 'expira' => time() + 600, 'tentativas' => 0];
for ($i = 0; $i < ADMIN_CODIGO_TENTATIVAS; $i++) {
    admin_codigo_conferir('000000');
}
espera_erro(fn() => admin_codigo_conferir('111111'), 'Peça um novo', 'admin: depois de 5 erros nem o código certo vale');
$_SESSION['admin_codigo'] = ['hash' => hash_hmac('sha256', '222222', csrf_token()), 'expira' => time() - 1, 'tentativas' => 0];
espera_erro(fn() => admin_codigo_conferir('222222'), 'expirou', 'admin: código vencido recusado');

// Nenhum dado financeiro nas consultas do admin
$permitidas = ['id', 'nome', 'email', 'status', 'criado_em', 'email_confirmado_em', 'onboarding_concluido', 'encerrado_em', 'email_pendente', 'email_pendente_ate', 'ultimo_acesso', 'bloqueado', 'e_admin'];
$lista = admin_buscar_contas('comum-admin');
igual(1, count($lista['linhas']), 'admin: busca por parte do e-mail');
verificar(array_diff(array_keys($lista['linhas'][0]), $permitidas) === [], 'admin: lista de contas sem colunas financeiras');
verificar(array_diff(array_keys(admin_conta($alvo)), $permitidas) === [], 'admin: detalhe da conta sem colunas financeiras');
verificar(!preg_match('/saldo|valor|descricao|movimenta|divida|fonte/i', ADMIN_COLUNAS_CONTA), 'admin: colunas permitidas não incluem nada financeiro');
igual(0, count(admin_buscar_contas('100%_')['linhas']), 'admin: % e _ na busca são texto literal');
igual([], admin_buscar_contas('', '', PHP_INT_MAX)['linhas'], 'admin: número de página enorme não quebra a consulta');
$st = admin_estatisticas();
verificar($st['por_status']['ativo'] >= 3 && isset($st['ativos_30d'], $st['importacoes_30d']), 'admin: estatísticas agregadas');

// Proteções de alvo
espera_erro(fn() => admin_suspender($admin, $admin_id, 'teste de motivo'), 'administrador', 'admin: não age sobre a própria conta');
espera_erro(fn() => admin_suspender($admin, $outro_admin, 'teste de motivo'), 'administrador', 'admin: não age sobre outro admin');
espera_erro(fn() => admin_suspender($admin, 999999, 'teste de motivo'), 'não encontrada', 'admin: conta inexistente');
espera_erro(fn() => admin_suspender($admin, $alvo, 'oi'), 'motivo', 'admin: motivo obrigatório');

// Suspender e reativar
$versao = (int) db_valor('SELECT versao_sessao FROM usuarios WHERE id = ?', [$alvo]);
admin_suspender($admin, $alvo, 'Violação dos Termos (teste)');
igual('suspenso', db_valor('SELECT status FROM usuarios WHERE id = ?', [$alvo]), 'admin: conta suspensa');
igual($versao + 1, (int) db_valor('SELECT versao_sessao FROM usuarios WHERE id = ?', [$alvo]), 'admin: suspensão derruba as sessões');
verificar(str_contains((string) fazer_login('comum-admin@teste.local', $senha), 'suspensa'), 'admin: conta suspensa não entra e recebe aviso');
logar_como($admin_id);
$_SESSION['admin_uid'] = $admin_id;
$_SESSION['admin_ate'] = time() + 600;
igual('E-mail ou senha incorretos.', fazer_login('comum-admin@teste.local', 'senhaErrada1'), 'admin: senha errada em conta suspensa não revela a suspensão');
logar_como($admin_id);
$reg = db_linha("SELECT ip, user_agent, detalhes FROM auditoria WHERE usuario_id = ? AND acao = 'admin_conta_suspensa'", [$alvo]);
verificar($reg && $reg['ip'] === null && str_contains((string) $reg['detalhes'], 'Violação'), 'admin: pessoa afetada vê a suspensão em Meus acessos, sem IP do admin');
verificar((bool) db_valor("SELECT id FROM auditoria WHERE usuario_id = ? AND acao = 'adm_suspendeu'", [$admin_id]), 'admin: ação no registro do admin');
$versao = (int) db_valor('SELECT versao_sessao FROM usuarios WHERE id = ?', [$alvo]);
admin_reativar($admin, $alvo);
igual($versao + 1, (int) db_valor('SELECT versao_sessao FROM usuarios WHERE id = ?', [$alvo]), 'admin: reativação também derruba sessões antigas');
espera_erro(fn() => admin_reativar($admin, $alvo), 'suspensas', 'admin: reativar conta já ativa é recusado');
igual('ativo', db_valor('SELECT status FROM usuarios WHERE id = ?', [$alvo]), 'admin: conta reativada');
verificar(fazer_login('comum-admin@teste.local', $senha) === null, 'admin: conta reativada volta a entrar');
logar_como($admin_id);

// Trocar e-mail
espera_erro(fn() => admin_trocar_email($admin, $alvo, 'outro-admin@teste.local'), 'reservado', 'admin: não troca para e-mail de admin');
espera_erro(fn() => admin_trocar_email($admin, $alvo, 'x@y.invalid'), 'válido', 'admin: recusa .invalid');
$ocupado = cadastrar_usuario('Ocupante', 'ocupado-admin@teste.local', $senha);
espera_erro(fn() => admin_trocar_email($admin, $alvo, 'OCUPADO-admin@teste.local'), 'outra conta', 'admin: recusa e-mail de outra conta');
admin_trocar_email($admin, $alvo, ' Novo-Comum@teste.local ');
$u = db_linha('SELECT email, email_pendente, email_pendente_ate FROM usuarios WHERE id = ?', [$alvo]);
verificar($u['email'] === 'comum-admin@teste.local' && $u['email_pendente'] === 'novo-comum@teste.local' && $u['email_pendente_ate'] > date('Y-m-d H:i:s', strtotime('+6 days')),
    'admin: troca de e-mail fica pendente por 7 dias (o e-mail da conta não muda)');
$det = json_decode((string) db_valor("SELECT detalhes FROM auditoria WHERE usuario_id = ? AND acao = 'adm_pediu_troca_email' ORDER BY id DESC LIMIT 1", [$admin_id]), true);
verificar($det['de'] === 'c***@teste.local' && $det['para'] === 'n***@teste.local' && $det['para_hash'] === substr(hash('sha256', 'novo-comum@teste.local'), 0, 16),
    'admin: registro guarda de/para mascarados e o hash do novo e-mail');
espera_erro(fn() => admin_trocar_email($admin, $ocupado, 'NOVO-COMUM@teste.local'), 'outra conta', 'admin: e-mail pendente de outra conta também é recusado');
admin_cancelar_troca_email($admin, $alvo);
igual(null, db_valor('SELECT email_pendente FROM usuarios WHERE id = ?', [$alvo]), 'admin: cancela a troca pendente');
espera_erro(fn() => admin_cancelar_troca_email($admin, $alvo), 'Não há troca', 'admin: nada a cancelar');

// Desbloquear
limite_incrementar('login:conta:id:' . $alvo, 1, 900, 900);
verificar(admin_conta($alvo)['bloqueado'], 'admin: detecta bloqueio de tentativas');
admin_desbloquear($admin, $alvo);
verificar(!admin_conta($alvo)['bloqueado'], 'admin: bloqueio removido');

// Encerrar
admin_encerrar($admin, $alvo, 'Pedido de eliminação (teste)');
$u = db_linha('SELECT status, nome, email FROM usuarios WHERE id = ?', [$alvo]);
verificar($u['status'] === 'encerrado' && $u['nome'] === 'Conta encerrada' && str_ends_with($u['email'], '@anonimo.invalid'), 'admin: encerramento anonimiza');
igual(0, (int) db_valor("SELECT COUNT(*) FROM auditoria WHERE usuario_id = ? AND detalhes LIKE '%eliminação%'", [$alvo]), 'admin: motivo removido dos registros da conta encerrada');
espera_erro(fn() => admin_encerrar($admin, $alvo, 'de novo, teste'), 'já está encerrada', 'admin: não encerra duas vezes');
espera_erro(fn() => admin_trocar_email($admin, $alvo, 'qualquer@teste.local'), 'encerrada', 'admin: conta encerrada não troca e-mail');

igual(6, count(array_filter(admin_registro($admin_id), fn($r) => in_array($r['acao'], ['adm_suspendeu', 'adm_reativou', 'adm_pediu_troca_email', 'adm_desbloqueou', 'adm_encerrou', 'adm_entrou'], true))),
    'admin: registro do admin tem as ações feitas (1 entrada + 5 ações)');
admin_sair();
verificar(!admin_verificado(), 'admin: sair da administração');

// Conta de admin criada fora do site (scripts/criar_admin.php)
$novo_admin = admin_criar_conta('  Dona   do Sistema ', 'Outra-Dona@teste.local');
$u = db_linha('SELECT nome, email, email_confirmado_em, termos_versao, status FROM usuarios WHERE id = ?', [$novo_admin]);
verificar($u['nome'] === 'Dona do Sistema' && $u['email'] === 'outra-dona@teste.local' && $u['email_confirmado_em'] !== null && $u['status'] === 'ativo',
    'criar admin: conta criada já com e-mail confirmado');
igual(count(CATEGORIAS_PADRAO), (int) db_valor('SELECT COUNT(*) FROM categorias WHERE usuario_id = ?', [$novo_admin]), 'criar admin: categorias padrão criadas');
verificar((bool) db_valor("SELECT id FROM tokens_email WHERE usuario_id = ? AND tipo = 'redefinicao' AND usado_em IS NULL", [$novo_admin]), 'criar admin: link para criar a senha enviado');
verificar(fazer_login('outra-dona@teste.local', 'Cofre2026segura') !== null, 'criar admin: ninguém conhece a senha inicial');
espera_erro(fn() => admin_criar_conta('Repetida', 'OUTRA-DONA@teste.local'), 'Já existe', 'criar admin: não sobrescreve conta existente');
espera_erro(fn() => admin_criar_conta('X', 'invalido'), 'nome', 'criar admin: valida nome');
