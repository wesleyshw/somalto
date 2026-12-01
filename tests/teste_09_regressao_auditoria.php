<?php
// Regressões dos achados da auditoria de segurança (run-1). Cada bloco cita o achado.

// C2: limitador atômico — contagem cresce de 1 em 1 e bloqueia ao atingir o máximo
$k = 'teste:limite:' . bin2hex(random_bytes(4));
igual(1, limite_incrementar($k, 3, 900, 900), 'C2 primeira ocorrência = 1');
igual(2, limite_incrementar($k, 3, 900, 900), 'C2 segunda ocorrência = 2');
verificar(!limite_bloqueado($k), 'C2 abaixo do máximo não bloqueia');
igual(3, limite_incrementar($k, 3, 900, 900), 'C2 terceira ocorrência = 3');
verificar(limite_bloqueado($k), 'C2 ao atingir o máximo bloqueia');
limite_zerar($k);
verificar(!limite_bloqueado($k), 'C2 zerar desbloqueia');

// C5: IPv6 agrupado por /64
igual(ip_para_limite('2001:db8:1:2:aaaa::1'), ip_para_limite('2001:db8:1:2:ffff::9'), 'C5 mesmo /64 = mesma chave');
verificar(ip_para_limite('2001:db8:1:2::1') !== ip_para_limite('2001:db8:1:3::1'), 'C5 /64 diferente = chave diferente');
igual('203.0.113.7', ip_para_limite('203.0.113.7'), 'C5 IPv4 intacto');

// C9 / IO6: proxies confiáveis em lista e CIDR
verificar(ip_e_proxy_confiavel('10.20.30.40'), 'C9 CIDR IPv4 aceito');
verificar(ip_e_proxy_confiavel('192.0.2.10'), 'C9 IP exato aceito');
verificar(ip_e_proxy_confiavel('2400:cb00:1::5'), 'C9 CIDR IPv6 aceito');
verificar(!ip_e_proxy_confiavel('198.51.100.1'), 'C9 IP fora da lista não é proxy');
$_SERVER['REMOTE_ADDR'] = '10.0.0.5';
$_SERVER['HTTP_X_FORWARDED_FOR'] = '1.2.3.4, 203.0.113.9, 10.0.0.9';
igual('203.0.113.9', ip_cliente(), 'C9 XFF: primeiro IP não-proxy da direita');
$_SERVER['REMOTE_ADDR'] = '198.51.100.1';
igual('198.51.100.1', ip_cliente(), 'C9 XFF ignorado sem proxy confiável');
unset($_SERVER['HTTP_X_FORWARDED_FOR']);

// C1: login bloqueado por conta (id), não por texto do e-mail
$id_v = cadastrar_usuario('Vitima Login', 'vitima-login@teste.local', 'Cofre2026segura');
$_SERVER['REMOTE_ADDR'] = '203.0.113.50';
for ($i = 0; $i < 5; $i++) {
    fazer_login('vitima-login@teste.local', 'errada' . $i . 'x');
}
verificar(str_contains((string) fazer_login('VITIMA-LOGIN@teste.local', 'Cofre2026segura'), 'Muitas tentativas'), 'C1 variação de caixa não contorna o bloqueio');
igual('E-mail ou senha incorretos.', fazer_login("vi\u{200B}tima-login@teste.local", 'Cofre2026segura'), 'C1 e-mail com caractere invisível não entra');
$_SERVER['REMOTE_ADDR'] = '198.51.100.77';
igual(null, fazer_login('vitima-login@teste.local', 'Cofre2026segura'), 'C4 vítima entra de outro IP apesar do bloqueio do atacante');

// C6: trocar a senha invalida links de redefinição pendentes
$tok = token_criar($id_v, 'redefinicao');
verificar(token_validar($tok, 'redefinicao') === $id_v, 'C6 token válido antes da troca');
trocar_senha($id_v, 'Outra2026senha');
igual(null, token_validar($tok, 'redefinicao'), 'C6 token inválido depois da troca de senha');

// I1: juros sem estouro de inteiro
$d_fake = ['vencimento' => '1990-01-01', 'multa_pct' => '2.00', 'juros_mes_pct' => '100.00'];
$enc = calcular_encargos($d_fake, 99999999999, '2100-12-31');
verificar(is_int($enc['juros']) && $enc['juros'] > 0, 'I1 juros enormes calculados sem erro');
$enc2 = calcular_encargos(['vencimento' => '2026-01-01', 'multa_pct' => '0.00', 'juros_mes_pct' => '1.00'], 10000, '2026-01-31');
igual(100, $enc2['juros'], 'I1 juros pequenos continuam exatos (1% em 30 dias)');

// I2: saldo acima do limite da coluna é recusado com mensagem
novo_usuario('teto', 1000);
espera_erro(fn() => db_transacao(fn() => gravar_saldo(uid(), 100000000000000)), 'limite suportado', 'I2 saldo acima do teto recusado');

// A1: pagamento confere a impressão da dívida dentro da transação
$d = divida_salvar(null, ['descricao' => 'Conta teste', 'credor' => 'Credor', 'valor_total' => '3,00', 'num_parcelas' => '3', 'vencimento' => hoje()]);
$imp = divida_impressao(divida_obter($d));
pagar_divida($d, 'parcela', 0, 1, $imp);
espera_erro(fn() => pagar_divida($d, 'parcela', 0, 1, $imp), 'foi alterada', 'A1 mesma prévia não paga duas vezes');
igual(1, (int) divida_obter($d)['parcelas_pagas'], 'A1 só uma parcela paga');

// A3: editar o vencimento da conta recorrente atualiza a referência
$r = divida_salvar(null, ['descricao' => 'Streaming', 'credor' => 'Serviço', 'valor_total' => '30', 'num_parcelas' => '1',
    'vencimento' => date('Y-m-10', strtotime('+3 months')), 'recorrente' => '1']);
gerar_recorrencias(uid());
igual(1, (int) db_valor('SELECT COUNT(*) FROM dividas WHERE recorrencia_id = ?', [$r]), 'A3 conta futura não gera meses anteriores');
divida_salvar($r, ['descricao' => 'Streaming', 'credor' => 'Serviço', 'valor_total' => '30', 'num_parcelas' => '1',
    'vencimento' => date('Y-m-10', strtotime('+5 months'))]);
igual(substr(date('Y-m-10', strtotime('+5 months')), 0, 7), divida_obter($r)['referencia'], 'A3 referência acompanha o vencimento editado');

// A2: recorrência não gera previsto em fonte inativada
$f = fonte_salvar(null, ['nome' => 'Bico', 'tipo' => 'autonomo', 'valor_previsto' => '100', 'dia_recebimento' => '28', 'recorrente' => '1']);
db_alterar("UPDATE fontes_renda SET status = 'inativa' WHERE id = ?", [$f]); // simula inativação concorrente já gravada
igual(0, gerar_recorrencias(uid())['recebimentos'], 'A2 fonte inativa não recebe previsto');

// IO1 / IO2: UTF-8 inválido não derruba a auditoria nem os formulários
$_SERVER['HTTP_USER_AGENT'] = "Invasor-\xff\xfe";
$antes = (int) db_valor('SELECT COUNT(*) FROM auditoria');
auditar('teste_ua', ['texto' => "ruim\xff"], uid());
igual($antes + 1, (int) db_valor('SELECT COUNT(*) FROM auditoria'), 'IO1 auditoria grava mesmo com UTF-8 inválido');
$_POST['campo_teste'] = "abc\xffdef\x00";
verificar(mb_check_encoding(post('campo_teste'), 'UTF-8') && !str_contains(post('campo_teste'), "\x00"), 'IO2 post() devolve UTF-8 válido sem NUL');
