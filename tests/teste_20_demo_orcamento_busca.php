<?php
// Demonstração, categorização aprendida, orçamento por categoria, gráfico do saldo e busca nas movimentações.

// --- Chaves de aprendizado da categoria
igual(['ifood ifd', 'ifood'], importacao_chaves_aprendizado('IFOOD *IFD SAO PAULO 12/11'), 'aprendizado: tira números e símbolos');
igual(['maria souza', 'maria'], importacao_chaves_aprendizado('Pix enviado - Maria Souza'), 'aprendizado: ignora palavras genéricas de extrato');
igual(['maria souza', 'maria'], importacao_chaves_aprendizado('PIX ENVIADO MARIA SOUZA 0001'), 'aprendizado: mesma chave com outra grafia');
igual(['', ''], importacao_chaves_aprendizado('Pix 123'), 'aprendizado: nada útil vira chave vazia');

// --- Categoria aprendida na importação
$id = novo_usuario('aprende', 100000);
$lazer = (int) db_valor("SELECT id FROM categorias WHERE usuario_id = ? AND nome = 'Lazer'", [$id]);
$saude = (int) db_valor("SELECT id FROM categorias WHERE usuario_id = ? AND nome = 'Saúde'", [$id]);
db_inserir("INSERT INTO movimentacoes (usuario_id, tipo, natureza, valor, valor_principal, descricao, data_movimento, status, categoria_id)
            VALUES (?, 'pagamento', 'saida', 25.00, 25.00, 'Pix enviado - Maria Souza', ?, 'efetivada', ?)", [$id, hoje(), $lazer]);
$previa = importacao_preparar(['formato' => 'csv', 'ignoradas' => 0, 'linhas' => [
    ['data' => hoje(), 'descricao' => 'PIX ENVIADO MARIA SOUZA 0001', 'valor' => -1234, 'id_banco' => '', 'conta' => ''],
    ['data' => hoje(), 'descricao' => 'DROGASIL 0412', 'valor' => -4321, 'id_banco' => '', 'conta' => ''],
    ['data' => hoje(), 'descricao' => 'XPTO QUALQUER', 'valor' => -1111, 'id_banco' => '', 'conta' => ''],
]]);
verificar($previa['linhas'][0]['categoria_id'] === $lazer && $previa['linhas'][0]['categoria_origem'] === 'historico', 'importação: categoria lembrada do histórico (lançamento manual)');
verificar($previa['linhas'][1]['categoria_id'] === $saude && $previa['linhas'][1]['categoria_origem'] === 'palavra', 'importação: primeira vez usa a palavra-chave');
verificar($previa['linhas'][2]['categoria_id'] === null && $previa['linhas'][2]['categoria_origem'] === null, 'importação: sem pista fica sem categoria');

// --- Orçamento por categoria
espera_erro(fn() => categoria_definir_orcamento($lazer, '-10'), 'limite mensal', 'orçamento: valor negativo recusado');
espera_erro(fn() => categoria_definir_orcamento(999999, '10'), 'não encontrada', 'orçamento: categoria de outro usuário/inexistente');
categoria_definir_orcamento($lazer, '30,00');
$o = orcamento_mes();
verificar(count($o) === 1 && $o[0]['id'] === $lazer && $o[0]['limite'] === 3000 && $o[0]['gasto'] === 2500 && $o[0]['pct'] === 83, 'orçamento: gasto e percentual do mês');
$alerta = array_values(array_filter(alertas_usuario($id), fn($a) => str_contains($a['mensagem'], 'Orçamento de Lazer')));
verificar(count($alerta) === 1 && $alerta[0]['tipo'] === 'aviso', 'orçamento: aviso a partir de 80%');
categoria_definir_orcamento($lazer, '20');
$alerta = array_values(array_filter(alertas_usuario($id), fn($a) => str_contains($a['mensagem'], 'Orçamento de Lazer')));
verificar(count($alerta) === 1 && $alerta[0]['tipo'] === 'erro' && str_contains($alerta[0]['mensagem'], 'estourado'), 'orçamento: erro quando passa do limite');
categoria_definir_orcamento($lazer, '');
igual([], orcamento_mes(), 'orçamento: limite vazio remove');

// Despesa lançada e ainda não paga já conta no orçamento do mês (antes ficava zerado até pagar)
categoria_definir_orcamento($saude, '100');
$fora = divida_salvar(null, ['descricao' => 'Consulta do mês que vem', 'credor' => 'Clínica', 'valor_total' => '500,00', 'num_parcelas' => '1',
    'vencimento' => date('Y-m-d', strtotime(date('Y-m-01') . ' +1 month')), 'categoria_id' => (string) $saude]);
$farm = divida_salvar(null, ['descricao' => 'Farmácia', 'credor' => 'Drogaria', 'valor_total' => '120,00', 'num_parcelas' => '2',
    'vencimento' => hoje(), 'categoria_id' => (string) $saude]);
$o = orcamento_mes();
verificar(count($o) === 1 && $o[0]['gasto'] === 0 && $o[0]['a_pagar'] === 6000 && $o[0]['comprometido'] === 6000 && $o[0]['pct'] === 60,
    'orçamento: parcela pendente do mês conta como a pagar (a do mês que vem não)');
pagar_divida($farm, 'parcela');
$o = orcamento_mes();
verificar($o[0]['gasto'] === 6000 && $o[0]['a_pagar'] === 0 && $o[0]['comprometido'] === 6000,
    'orçamento: ao pagar, sai de a pagar e entra em gasto (sem contar duas vezes)');
categoria_definir_orcamento($saude, '');

// --- Busca nas movimentações
igual(1, count(movimentacoes_listar(['q' => 'maria'])), 'busca: encontra pela descrição (sem diferença de maiúsculas)');
igual(0, count(movimentacoes_listar(['q' => '100%'])), 'busca: % é texto, não curinga');
igual(0, count(movimentacoes_listar(['q' => 'inexistente'])), 'busca: sem resultado');

// --- Gráfico do saldo
$pontos = saldo_mensal(6);
verificar(count($pontos) === 2 && end($pontos)['saldo'] === saldo_pelo_historico(uid()) && end($pontos)['mes'] === date('Y-m'), 'gráfico: sem meses vazios antes do 1º lançamento (mínimo 2); o último é o saldo de hoje');
$svg = grafico_saldo_svg($pontos);
verificar(str_starts_with($svg, '<svg') && substr_count($svg, '<circle') === count($pontos) && str_contains($svg, '<title') && !str_contains($svg, 'style='),
    'gráfico: SVG acessível, um ponto por mês, sem style inline (CSP)');
igual('', grafico_saldo_svg([['mes' => '2026-11', 'saldo' => 0]]), 'gráfico: um ponto só não desenha');

// --- Conta de demonstração
$_SESSION = [];
$demo = demo_criar();
$u = usuario_atual(true);
verificar($u && (int) $u['id'] === $demo && demo_ativa($u) && str_ends_with($u['email'], '@demo.invalid') && (int) $u['onboarding_concluido'] === 1,
    'demo: conta criada, logada e pronta');
verificar(!e_admin($u), 'demo: nunca é admin');
verificar(preg_match('/^Demo\d{4}$/', (string) $_SESSION['demo_senha']) && password_verify($_SESSION['demo_senha'], (string) db_valor('SELECT senha_hash FROM usuarios WHERE id = ?', [$demo])),
    'demo: senha curta mostrada na faixa funciona');
igual(saldo_pelo_historico($demo), saldo_atual(), 'demo: saldo bate com o histórico');
verificar(saldo_atual() > 0, 'demo: saldo positivo para dar para pagar');
igual(5, count(dividas_listar('pendente')), 'demo: 5 dívidas em aberto');
$al = alertas_usuario($demo);
verificar((bool) array_filter($al, fn($a) => str_starts_with($a['mensagem'], 'Atrasada')), 'demo: tem conta atrasada');
verificar((bool) array_filter($al, fn($a) => str_starts_with($a['mensagem'], 'Orçamento de Lazer')), 'demo: tem alerta de orçamento');
verificar(count(saldo_mensal(6)) === 4 && count(orcamento_mes()) === 3, 'demo: gráfico (3 meses + o atual) e orçamento populados');
verificar(!enviar_email($u['email'], 'teste', '<p>x</p>', 'x'), 'demo: nunca envia e-mail para @demo.invalid');
$csv = importacao_ler(demo_extrato_csv());
igual(18, count($csv['linhas']), 'demo: extrato de exemplo é lido pela importação');
$prev = importacao_preparar($csv);
verificar(count(array_filter($prev['linhas'], fn($l) => $l['categoria_origem'] === 'historico')) >= 5, 'demo: extrato de exemplo aproveita a categorização aprendida');
verificar(count(array_filter($prev['linhas'], fn($l) => $l['situacao'] === 'nova')) === 18, 'demo: linhas do exemplo entram como novas');
$st = admin_estatisticas();
verificar($st['demos_24h'] >= 1, 'demo: admin conta demonstrações à parte');
igual([], array_filter(admin_buscar_contas('demo.invalid')['linhas']), 'demo: não aparece na lista de contas do admin');

db_alterar('UPDATE usuarios SET criado_em = NOW() - INTERVAL 25 HOUR WHERE id = ?', [$demo]);
verificar(demo_limpar() >= 1, 'demo: limpeza encontra a demonstração vencida');
$u = db_linha('SELECT status, nome FROM usuarios WHERE id = ?', [$demo]);
verificar($u['status'] === 'encerrado' && $u['nome'] === 'Conta encerrada', 'demo: depois de 24 h é encerrada e anonimizada');
verificar(usuario_atual(true) === null, 'demo: sessão cai depois da limpeza');
