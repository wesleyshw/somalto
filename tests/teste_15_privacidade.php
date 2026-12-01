<?php
// LGPD: aceite com versão, encerramento com anonimização completa, retenção e reaplicação após restore.

$id = novo_usuario('lgpd', 10000);
$u = db_linha('SELECT termos_versao, termos_aceitos_em FROM usuarios WHERE id = ?', [$id]);
igual((string) config('TERMOS_VERSAO'), $u['termos_versao'], 'aceite: versão dos termos gravada no cadastro');
verificar($u['termos_aceitos_em'] !== null, 'aceite: data do aceite gravada');

// Dados com textos livres que podem identificar o titular ou terceiros
registrar_recebimento(5000, hoje(), 'Pix de FULANO DA SILVA CPF 123', null);
$f = fonte_salvar(null, ['nome' => 'Salário Empresa X', 'tipo' => 'salario', 'valor_previsto' => '10', 'dia_recebimento' => '5']);
$d = divida_salvar(null, ['descricao' => 'Aluguel do Sr. Beltrano', 'credor' => 'Beltrano', 'valor_total' => '10,00', 'num_parcelas' => '1', 'vencimento' => hoje()]);
db_inserir("INSERT INTO importacoes (usuario_id, formato, arquivo_nome, arquivo_hash) VALUES (?, 'csv', 'extrato FULANO.csv', 'h')", [$id]);
$_SERVER['REMOTE_ADDR'] = '198.51.100.23';
$_SERVER['HTTP_USER_AGENT'] = 'Navegador Teste';
auditar('estorno', ['mov_id' => 1, 'motivo' => 'paguei ao Ciclano'], $id);

verificar(conta_anonimizar($id), 'encerramento: conta anonimizada');
$u = db_linha('SELECT * FROM usuarios WHERE id = ?', [$id]);
verificar($u['status'] === 'encerrado' && $u['nome'] === 'Conta encerrada' && preg_match('/^encerrada-\d+-[0-9a-f]{16}@anonimo\.invalid$/', $u['email']), 'encerramento: nome e e-mail anonimizados, e-mail com sufixo aleatório');
$textos = implode(' | ', array_merge(
    db_linhas('SELECT descricao AS t FROM movimentacoes WHERE usuario_id = ?', [$id]),
    db_linhas('SELECT CONCAT(descricao, " ", credor) AS t FROM dividas WHERE usuario_id = ?', [$id]),
    db_linhas('SELECT nome AS t FROM fontes_renda WHERE usuario_id = ?', [$id]),
    db_linhas('SELECT nome AS t FROM categorias WHERE usuario_id = ?', [$id]),
    db_linhas('SELECT arquivo_nome AS t FROM importacoes WHERE usuario_id = ?', [$id]),
) ? array_column(array_merge(
    db_linhas('SELECT descricao AS t FROM movimentacoes WHERE usuario_id = ?', [$id]),
    db_linhas('SELECT CONCAT(descricao, " ", credor) AS t FROM dividas WHERE usuario_id = ?', [$id]),
    db_linhas('SELECT nome AS t FROM fontes_renda WHERE usuario_id = ?', [$id]),
    db_linhas('SELECT nome AS t FROM categorias WHERE usuario_id = ?', [$id]),
    db_linhas('SELECT arquivo_nome AS t FROM importacoes WHERE usuario_id = ?', [$id]),
), 't') : []);
verificar(!preg_match('/FULANO|Beltrano|Empresa X|CPF/', $textos), 'encerramento: nenhum texto livre identificável sobra');
igual(0, (int) db_valor('SELECT COUNT(*) FROM auditoria WHERE usuario_id = ? AND (ip IS NOT NULL OR user_agent IS NOT NULL)', [$id]), 'encerramento: registros de acesso sem IP nem navegador');
igual(0, (int) db_valor("SELECT COUNT(*) FROM auditoria WHERE usuario_id = ? AND detalhes LIKE '%Ciclano%'", [$id]), 'encerramento: texto digitado (motivo) removido da auditoria');
verificar(db_para_centavos(db_valor("SELECT valor FROM movimentacoes WHERE usuario_id = ? AND tipo = 'recebimento'", [$id])) === 5000, 'encerramento: valores e datas preservados');

// Reaplicação após restaurar backup: simula a conta "voltando" com dados pessoais
db_alterar("UPDATE usuarios SET status = 'ativo', nome = 'Titular Restaurado', email = 'restaurado@teste.local' WHERE id = ?", [$id]);
db_alterar("UPDATE movimentacoes SET descricao = 'Pix de FULANO' WHERE usuario_id = ?", [$id]);
conta_anonimizar($id);
igual('Conta encerrada', db_valor('SELECT nome FROM usuarios WHERE id = ?', [$id]), 'restore: reaplicar anonimiza de novo');
igual(0, (int) db_valor("SELECT COUNT(*) FROM movimentacoes WHERE usuario_id = ? AND descricao LIKE '%FULANO%'", [$id]), 'restore: textos reanonimizados');

// Retenção: IP/navegador de acessos com mais de 12 meses
$outro = novo_usuario('retencao', 1000);
$_SERVER['REMOTE_ADDR'] = '203.0.113.99';
auditar('login', [], $outro);
$velho = (int) db_valor("SELECT MAX(id) FROM auditoria WHERE usuario_id = ?", [$outro]);
auditar('login', [], $outro);
$novo = (int) db_valor("SELECT MAX(id) FROM auditoria WHERE usuario_id = ?", [$outro]);
db_alterar("UPDATE auditoria SET criado_em = NOW() - INTERVAL 13 MONTH WHERE id = ?", [$velho]);
$r = retencao_aplicar();
verificar($r['auditoria'] >= 1, 'retenção: acessos antigos anonimizados');
igual(null, db_valor('SELECT ip FROM auditoria WHERE id = ?', [$velho]), 'retenção: IP de mais de 12 meses removido');
verificar(db_valor('SELECT ip FROM auditoria WHERE id = ?', [$novo]) !== null, 'retenção: acesso recente mantém o IP (Marco Civil, Art. 15)');
