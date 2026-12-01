<?php
// Regressões da auditoria de segurança run-4.

// --- Confirmado: troca de e-mail pelo admin + redefinição de senha davam ao admin acesso aos dados financeiros
$senha = 'Cofre2026segura';
$adm = (int) db_valor("SELECT id FROM usuarios WHERE email = 'admin-teste@teste.local'"); // criado no teste_19
if (!$adm) {
    $adm = cadastrar_usuario('Admin Run Quatro', 'futuro-adm-r4@teste.local', $senha);
    db_alterar("UPDATE usuarios SET email = 'admin-teste@teste.local' WHERE id = ?", [$adm]);
}
db_alterar("UPDATE usuarios SET email_confirmado_em = NOW(), status = 'ativo' WHERE id = ?", [$adm]);
logar_como($adm);
$admin = usuario_atual(true);
$vitima = cadastrar_usuario('Vitima Run Quatro', 'vitima-r4@teste.local', $senha);
db_alterar('UPDATE usuarios SET email_confirmado_em = NOW() WHERE id = ?', [$vitima]);
db_alterar('UPDATE limites SET contagem = 0, bloqueado_ate = NULL'); // limites de redefinição de outros testes

admin_trocar_email($admin, $vitima, 'caixa-do-admin-r4@teste.local');
igual('vitima-r4@teste.local', db_valor('SELECT email FROM usuarios WHERE id = ?', [$vitima]), 'run4 e-mail da conta não muda na hora');
$_SESSION = [];
solicitar_redefinicao('caixa-do-admin-r4@teste.local');
igual(0, (int) db_valor("SELECT COUNT(*) FROM tokens_email WHERE usuario_id = ? AND tipo = 'redefinicao' AND usado_em IS NULL", [$vitima]),
    'run4 redefinição pedida para o endereço novo NÃO gera token (o admin não toma a conta)');
solicitar_redefinicao('vitima-r4@teste.local');
igual(1, (int) db_valor("SELECT COUNT(*) FROM tokens_email WHERE usuario_id = ? AND tipo = 'redefinicao' AND usado_em IS NULL", [$vitima]),
    'run4 redefinição continua indo para o endereço atual durante a carência');
verificar((bool) db_valor("SELECT id FROM tokens_email WHERE usuario_id = ? AND tipo = 'cancelar_email' AND usado_em IS NULL", [$vitima]),
    'run4 endereço atual recebe link para cancelar');

// Cancelamento pelo link
$link = token_criar($vitima, 'cancelar_email');
verificar(email_pendente_cancelar_por_token($link), 'run4 link cancela a troca');
igual(null, db_valor('SELECT email_pendente FROM usuarios WHERE id = ?', [$vitima]), 'run4 troca cancelada some');
verificar(!email_pendente_cancelar_por_token($link), 'run4 link de cancelamento é de uso único');
verificar(!email_pendente_cancelar_por_token('x'), 'run4 token inválido não cancela');

// Sem cancelamento: aplica depois da carência
logar_como($adm);
admin_trocar_email($admin, $vitima, 'novo-legitimo-r4@teste.local');
igual(0, email_pendente_aplicar(), 'run4 antes da carência nada é aplicado');
$versao = (int) db_valor('SELECT versao_sessao FROM usuarios WHERE id = ?', [$vitima]);
db_alterar('UPDATE usuarios SET email_pendente_ate = NOW() - INTERVAL 1 MINUTE WHERE id = ?', [$vitima]);
igual(1, email_pendente_aplicar(), 'run4 depois da carência a troca é aplicada');
$u = db_linha('SELECT email, email_confirmado_em, email_pendente, versao_sessao FROM usuarios WHERE id = ?', [$vitima]);
verificar($u['email'] === 'novo-legitimo-r4@teste.local' && $u['email_confirmado_em'] === null && $u['email_pendente'] === null && (int) $u['versao_sessao'] === $versao + 1,
    'run4 troca aplicada: novo e-mail sem confirmação e sessões derrubadas');

// Endereço ocupado durante a carência: a troca é descartada
admin_trocar_email($admin, $vitima, 'disputado-r4@teste.local');
cadastrar_usuario('Ocupante Run Quatro', 'disputado-r4@teste.local', $senha);
db_alterar('UPDATE usuarios SET email_pendente_ate = NOW() - INTERVAL 1 MINUTE WHERE id = ?', [$vitima]);
email_pendente_aplicar();
igual('novo-legitimo-r4@teste.local', db_valor('SELECT email FROM usuarios WHERE id = ?', [$vitima]), 'run4 endereço ocupado: troca descartada');

// Encerramento limpa a troca pendente
admin_trocar_email($admin, $vitima, 'qualquer-r4@teste.local');
conta_anonimizar($vitima);
$u = db_linha('SELECT email_pendente, senha_hash FROM usuarios WHERE id = ?', [$vitima]);
verificar($u['email_pendente'] === null, 'run4 encerramento apaga a troca pendente');

// --- needs_validation: anonimização em lote usava bcrypt por conta e estourava o tempo da tarefa diária
igual(SENHA_INUTILIZAVEL, $u['senha_hash'], 'run4 anonimização usa marcador constante (sem bcrypt)');
verificar(!password_verify('', SENHA_INUTILIZAVEL) && !password_verify('!encerrada', SENHA_INUTILIZAVEL), 'run4 marcador nunca confere com senha');
$_SESSION = [];
db_alterar('UPDATE limites SET contagem = 0, bloqueado_ate = NULL');
$demo = demo_criar();
db_alterar('UPDATE usuarios SET criado_em = NOW() - INTERVAL 30 HOUR WHERE id = ?', [$demo]);
igual(0, demo_limpar(0.0), 'run4 limpeza respeita o orçamento de tempo');
$t = microtime(true);
verificar(demo_limpar(5.0) >= 1 && microtime(true) - $t < 5, 'run4 limpeza encerra a demonstração dentro do orçamento');
$fonte = file_get_contents(__DIR__ . '/../includes/tarefa_diaria.php');
verificar(strpos($fonte, 'demo_limpar(') > strpos($fonte, 'lembrete_enviado'), 'run4 limpeza das demonstrações roda depois dos lembretes');

// --- needs_validation: lista de operandos [ ... ] sem limite no leitor de PDF
$conteudo = '[' . str_repeat('0 ', 200000) . '] TJ';
$dados = gzcompress($conteudo);
$pdf = "%PDF-1.4\n1 0 obj\n<</Type /Catalog /Pages 2 0 R>>\nendobj\n2 0 obj\n<</Type /Pages /Kids [3 0 R]>>\nendobj\n"
    . "3 0 obj\n<</Type /Page /Contents 4 0 R>>\nendobj\n4 0 obj\n<</Length " . strlen($dados) . " /Filter /FlateDecode>>\nstream\n" . $dados . "\nendstream\nendobj\ntrailer\n<</Root 1 0 R>>\n";
$antes = memory_get_usage();
$t = microtime(true);
espera_erro(fn() => importacao_ler($pdf), 'Não consegui ler este PDF', 'run4 PDF com lista enorme é recusado');
verificar(microtime(true) - $t < 2 && memory_get_peak_usage() - $antes < 64 * 1024 * 1024, 'run4 recusa rápida e sem estourar memória');

// --- Reforços: limites efetivos e temporários da exportação
$dir = pasta_temporaria();
$velho = $dir . '/somalto-exp-teste-r4';
file_put_contents($velho, 'x');
touch($velho, time() - 7200);
$r = retencao_aplicar();
verificar(!file_exists($velho) && $r['temporarios'] >= 1, 'run4 retenção apaga temporários esquecidos da exportação');
$exportar = file_get_contents(__DIR__ . '/../public/exportar_dados.php');
verificar(str_contains($exportar, 'orcamento') && str_contains($exportar, 'email_pendente'), 'run4 exportação inclui as colunas novas');
