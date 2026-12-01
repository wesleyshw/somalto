<?php
// Regressões da auditoria de segurança run-2.

// Achado: cadastro aceitava o e-mail reservado do encerramento de conta e bloqueava o encerramento alheio.
espera_erro(fn() => cadastrar_usuario('Posseiro', 'encerrada-5@anonimo.invalid', 'Cofre2026segura'), 'e-mail válido', 'run2 cadastro recusa @anonimo.invalid');
espera_erro(fn() => cadastrar_usuario('Posseiro', ' ENCERRADA-5@ANONIMO.INVALID ', 'Cofre2026segura'), 'e-mail válido', 'run2 cadastro recusa @anonimo.invalid em maiúsculas/espaços');
espera_erro(fn() => cadastrar_usuario('Posseiro', 'alguem@qualquer.invalid', 'Cofre2026segura'), 'e-mail válido', 'run2 cadastro recusa qualquer domínio .invalid');
verificar(str_contains(file_get_contents(__DIR__ . '/../includes/privacidade.php'), "CONCAT('encerrada-', id, '-', ?, '@anonimo.invalid')"), 'run2 encerramento usa sufixo aleatório no e-mail anonimizado');

// Reforço: APP_AMBIENTE falha fechada
verificar(ambiente_e_producao('producao') && ambiente_e_producao('production') && ambiente_e_producao('Dev') && ambiente_e_producao(''), 'run2 qualquer valor diferente de "dev" é produção');
verificar(!ambiente_e_producao('dev'), 'run2 só "dev" exato liga o modo de desenvolvimento');

// Reforço: prefixo inválido em PROXY_CONFIAVEL não vira /0
verificar(!ip_na_lista('8.8.8.8', '10.0.0.0/'), 'run2 prefixo vazio é ignorado');
verificar(!ip_na_lista('10.1.2.3', '10.0.0.0/x'), 'run2 prefixo não numérico é ignorado');
verificar(!ip_na_lista('10.1.2.3', '10.0.0.0/99'), 'run2 prefixo acima do tamanho é ignorado');
verificar(ip_na_lista('10.1.2.3', '10.0.0.0/x, 10.0.0.0/8'), 'run2 item válido continua valendo');

// Reforço: valor por linha importada tem o mesmo teto do lançamento manual
$hoje_br = date('d/m/Y');
espera_erro(fn() => importacao_ler("Data;Descrição;Valor\n$hoje_br;Enorme;-1.000.000.000,00\n"), 'acima de R$ 999.999.999,99', 'run2 importação recusa valor acima do teto');
igual(-99999999999, importacao_ler("Data;Descrição;Valor\n$hoje_br;No limite;-999.999.999,99\n")['linhas'][0]['valor'], 'run2 valor no teto é aceito');

// Reforço: o teto de linhas interrompe a leitura (não precisa ler o arquivo inteiro)
$muitas = "Data;Descrição;Valor\n" . str_repeat("$hoje_br;Item;-1,00\n", IMPORTACAO_MAX_LINHAS + 1) . str_repeat("linha que nunca é lida\n", 1000);
espera_erro(fn() => importacao_ler($muitas), 'mais de ' . IMPORTACAO_MAX_LINHAS, 'run2 teto de linhas na leitura');
igual(2, count(importacao_ler("Data;Descrição;Valor\r\n$hoje_br;A;-1,00\r$hoje_br;B;-2,00\r\n")['linhas']), 'run2 leitura linha a linha aceita \\r\\n e \\r');

// Reforço: limite diário conferido dentro da transação (função comum a recebimento e importação)
$uid_lim = novo_usuario('limite', 1000);
espera_erro(fn() => db_transacao(fn() => lancamentos_limite_diario($uid_lim, 501)), 'limite de 500', 'run2 importação acima do limite diário recusada');
espera_erro(fn() => db_transacao(fn() => lancamentos_limite_diario($uid_lim, 500)), 'limite de 500', 'run2 conta o saldo inicial já lançado hoje');
db_transacao(fn() => lancamentos_limite_diario($uid_lim, 499));
verificar(true, 'run2 dentro do limite passa');

// Reforço: a impressão da prévia de pagamento muda com a data
verificar(str_contains(file_get_contents(__DIR__ . '/../includes/financeiro.php'), "hoje(), // a prévia vale só no dia"), 'run2 impressão inclui a data do dia');
