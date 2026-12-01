<?php
/**
 * Conta de demonstração ("Experimentar sem cadastro").
 *
 * Cada clique cria uma conta nova com ~3 meses de dados FICTÍCIOS (salário, gastos do dia a dia, dívidas
 * parceladas, uma conta atrasada, limites de orçamento) e entra nela. A senha é curta, aleatória e aparece
 * numa faixa no topo, para dar para testar as ações que pedem senha (pagar, extrato, importar).
 * O e-mail é "@demo.invalid" (nenhum e-mail é enviado). A tarefa diária encerra e anonimiza as contas de
 * demonstração com mais de 24 horas (nada é apagado: RNF02).
 */

const DEMO_VALIDADE_HORAS = 24;

/** Cria uma conta de demonstração, popula e abre a sessão. Devolve o id. */
function demo_criar(): int
{
    $ip = ip_para_limite(ip_cliente());
    // limite_registrar bloqueia ao atingir o máximo: 6 e 301 permitem 5 por hora por IP e 300 por dia
    if (limite_registrar('demo:ip:' . $ip, 6, 3600, 3600) || limite_registrar('demo:global', 301, 86400, 3600)) {
        throw new DomainException('Muitas demonstrações criadas agora. Tente de novo em uma hora ou crie uma conta.');
    }
    $senha = 'Demo' . random_int(1000, 9999);
    $email = 'demo-' . bin2hex(random_bytes(6)) . '@demo.invalid';
    $id = db_transacao(function () use ($email, $senha) {
        $id = db_inserir(
            "INSERT INTO usuarios (nome, email, senha_hash, demo, onboarding_concluido, termos_versao, termos_aceitos_em)
             VALUES ('Visitante (demonstração)', ?, ?, 1, 1, ?, NOW())",
            [$email, hash_senha($senha), (string) config('TERMOS_VERSAO')]
        );
        foreach (CATEGORIAS_PADRAO as $cat) {
            db_inserir('INSERT INTO categorias (usuario_id, nome) VALUES (?, ?)', [$id, $cat]);
        }
        demo_popular($id);
        gravar_saldo($id, saldo_pelo_historico($id));
        return $id;
    });
    abrir_sessao_usuario(['id' => $id, 'versao_sessao' => 1]);
    $_SESSION['demo_senha'] = $senha;
    auditar('demo_criada', [], $id);
    return $id;
}

/** Dados fictícios: 3 meses de histórico relativos a hoje. */
function demo_popular(int $uid): void
{
    $cat = [];
    foreach (db_linhas('SELECT id, nome FROM categorias WHERE usuario_id = ?', [$uid]) as $c) {
        $cat[$c['nome']] = (int) $c['id'];
    }
    $hoje = hoje();
    $mov = function (string $tipo, string $natureza, int $centavos, string $descricao, string $data, array $extra = []) use ($uid) {
        $campos = array_merge([
            'usuario_id' => $uid, 'tipo' => $tipo, 'natureza' => $natureza, 'valor' => centavos_para_db($centavos),
            'valor_principal' => centavos_para_db($centavos), 'descricao' => $descricao, 'data_movimento' => $data,
            'status' => 'efetivada', 'efetivada_em' => $data . ' 12:00:00',
        ], $extra);
        db_inserir('INSERT INTO movimentacoes (' . implode(', ', array_keys($campos)) . ') VALUES ('
            . implode(', ', array_fill(0, count($campos), '?')) . ')', array_values($campos));
    };
    $dia = fn(string $mes, int $d): string => $mes . '-' . str_pad((string) min($d, (int) date('t', strtotime($mes . '-01'))), 2, '0', STR_PAD_LEFT);

    $inicio = date('Y-m-01', strtotime('-3 months', strtotime(date('Y-m-01'))));
    $mov('saldo_inicial', 'entrada', 185000, 'Saldo inicial', $inicio);

    // Renda: salário todo dia 5 (recorrente) e um freelance
    $fonte = db_inserir(
        "INSERT INTO fontes_renda (usuario_id, nome, tipo, valor_previsto, dia_recebimento, recorrente) VALUES (?, 'Salário — Empresa Exemplo', 'salario', 3200.00, 5, 1)",
        [$uid]
    );
    for ($k = 3; $k >= 0; $k--) {
        $mes = date('Y-m', strtotime("-$k months", strtotime(date('Y-m-01'))));
        $data = $dia($mes, 5);
        $extra = ['fonte_id' => $fonte, 'referencia' => $mes];
        if ($data > $hoje) {
            $extra += ['status' => 'prevista', 'efetivada_em' => null];
        }
        $mov('recebimento', 'entrada', 320000, 'Salário — Empresa Exemplo', $data, $extra);
    }
    $mov('recebimento', 'entrada', 65000, 'Freelance — site de uma padaria', $dia(date('Y-m', strtotime('-2 months', strtotime(date('Y-m-01')))), 18));

    // Gastos do dia a dia (como se viessem do extrato), com categoria
    $gastos = [
        [2, 'Aluguel', 120000, 'Moradia'], [7, 'Supermercado Bom Preço', 41235, 'Alimentação'], [12, 'iFood', 5890, 'Alimentação'],
        [15, 'Conta de luz — Energia Exemplo', 17240, 'Contas e serviços'], [16, 'Internet fibra', 9990, 'Contas e serviços'],
        [19, 'Uber', 2350, 'Transporte'], [21, 'Posto Ipiranga', 18000, 'Transporte'], [24, 'Supermercado Bom Preço', 26810, 'Alimentação'],
        [26, 'Cinema', 6400, 'Lazer'], [27, 'Farmácia São João', 4780, 'Saúde'],
    ];
    for ($k = 3; $k >= 1; $k--) {
        $mes = date('Y-m', strtotime("-$k months", strtotime(date('Y-m-01'))));
        foreach ($gastos as $j => [$d, $desc, $valor, $c]) {
            $variacao = (int) round($valor * (($k * 7 + $j * 3) % 11 - 5) / 100); // ±5% para não ficar tudo igual
            $mov('pagamento', 'saida', $valor + ($desc === 'Aluguel' ? 0 : $variacao), $desc, $dia($mes, $d), ['categoria_id' => $cat[$c] ?? null]);
        }
    }
    // Mês atual: só o que já passou (o aluguel e alguns gastos)
    $mes = date('Y-m');
    foreach ([[1, 'Streaming de filmes', 3990, 'Lazer'], [1, 'Padaria do Bairro', 3200, 'Alimentação'], [2, 'Aluguel', 120000, 'Moradia'],
              [7, 'Supermercado Bom Preço', 43870, 'Alimentação'], [12, 'iFood', 7290, 'Alimentação'], [19, 'Uber', 2810, 'Transporte'],
              [21, 'Posto Ipiranga', 19500, 'Transporte'], [24, 'Supermercado Bom Preço', 31240, 'Alimentação']] as [$d, $desc, $valor, $c]) {
        if ($dia($mes, $d) <= $hoje) {
            $mov('pagamento', 'saida', $valor, $desc, $dia($mes, $d), ['categoria_id' => $cat[$c] ?? null]);
        }
    }

    // Dívidas em aberto (uma atrasada com multa e juros, uma vencendo, parceladas com parcelas pagas)
    $divida = function (string $desc, string $credor, int $total, int $parcelas, int $pagas, string $vencimento, ?string $c,
                        float $multa = 0, float $juros = 0) use ($uid, $cat, $mov) {
        $parcela = intdiv($total, $parcelas);
        $id = db_inserir(
            'INSERT INTO dividas (usuario_id, categoria_id, descricao, credor, valor_total, num_parcelas, valor_parcela, parcelas_pagas,
                                  dia_vencimento, vencimento, multa_pct, juros_mes_pct) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
            [$uid, $c !== null ? ($cat[$c] ?? null) : null, $desc, $credor, centavos_para_db($total), $parcelas, centavos_para_db($parcela),
             $pagas, (int) date('j', strtotime($vencimento)), $vencimento, $multa, $juros]
        );
        for ($p = 0; $p < $pagas; $p++) { // parcelas já pagas, uma por mês antes do próximo vencimento
            $data = date('Y-m-d', strtotime('-' . ($pagas - $p) . ' months', strtotime($vencimento)));
            $mov('pagamento', 'saida', $parcela, 'Pagamento: ' . $desc . ' (parcela ' . ($p + 1) . '/' . $parcelas . ')', $data, [
                'divida_id' => $id, 'categoria_id' => $c !== null ? ($cat[$c] ?? null) : null,
                'divida_antes_parcelas_pagas' => $p, 'divida_antes_pago_parcela_atual' => '0.00', 'divida_antes_vencimento' => $data,
                'divida_antes_status' => 'pendente',
            ]);
        }
    };
    $dias = fn(int $n): string => date('Y-m-d', strtotime(($n >= 0 ? '+' : '') . $n . ' days', strtotime($hoje)));
    $divida('Fatura do cartão', 'Banco Exemplo', 94000, 1, 0, $dias(-4), 'Contas e serviços', 2.0, 1.0);
    $divida('Conta de luz', 'Energia Exemplo', 18540, 1, 0, $dias(2), 'Contas e serviços');
    $divida('Celular parcelado', 'Loja Exemplo', 180000, 6, 3, $dias(8), 'Outros');
    $divida('Empréstimo pessoal', 'Financeira Exemplo', 330000, 10, 2, $dias(12), 'Outros', 2.0, 3.5);
    $divida('Curso de inglês', 'Escola Exemplo', 120000, 4, 1, $dias(20), 'Educação');

    // Meta de economia: R$ 3.000 em 6 meses, com R$ 800 já guardados (o saldo da demo cobre a reserva)
    $meta = db_inserir('INSERT INTO metas (usuario_id, nome, valor_alvo, data_alvo) VALUES (?, ?, ?, ?)',
        [$uid, 'Reserva de emergência', '3000.00', date('Y-m-t', strtotime(date('Y-m-01') . ' +5 month'))]);
    foreach ([[50000, $dias(-40)], [30000, $dias(-10)]] as [$v, $d]) {
        db_inserir("INSERT INTO metas_movimentos (usuario_id, meta_id, tipo, valor, data) VALUES (?, ?, 'guardar', ?, ?)",
            [$uid, $meta, centavos_para_db($v), $d]);
    }

    // Orçamento: Alimentação folgada, Transporte perto do limite e Lazer estourado (o painel mostra os três estados)
    foreach (['Alimentação' => '1400.00', 'Transporte' => '250.00', 'Lazer' => '35.00'] as $c => $limite) {
        if (isset($cat[$c])) {
            db_alterar('UPDATE categorias SET orcamento = ? WHERE id = ?', [$limite, $cat[$c]]);
        }
    }
}

/** true se a conta logada é de demonstração. */
function demo_ativa(?array $u = null): bool
{
    $u = $u ?? usuario_atual();
    return $u !== null && (int) ($u['demo'] ?? 0) === 1;
}

/**
 * Encerra e anonimiza as demonstrações com mais de DEMO_VALIDADE_HORAS (chamado pela tarefa diária, por último).
 * Para depois de $segundos (o que sobrar fica para a próxima execução), para nunca estourar o tempo da tarefa.
 */
function demo_limpar(float $segundos = 10.0): int
{
    $ate = microtime(true) + $segundos;
    $ids = db_linhas(
        "SELECT id FROM usuarios WHERE demo = 1 AND status = 'ativo' AND criado_em < NOW() - INTERVAL " . DEMO_VALIDADE_HORAS . ' HOUR ORDER BY id LIMIT 500'
    );
    $n = 0;
    foreach ($ids as $l) {
        if (microtime(true) > $ate) {
            break;
        }
        conta_anonimizar((int) $l['id']);
        $n++;
    }
    return $n;
}

/**
 * Extrato de exemplo em CSV (para testar a importação): ~20 lançamentos dos últimos dias, com nomes que
 * a categorização automática reconhece. Valores com centavos "quebrados" para não colidir com a demonstração.
 */
function demo_extrato_csv(): string
{
    $linhas = [
        [1, 'IFOOD *IFD SAO PAULO', -6413], [1, 'Pix recebido - Joao Pereira', 12000], [2, 'UBER *TRIP HELP.UBER.COM', -1937],
        [3, 'SUPERMERCADO BOM PRECO LTDA', -18761], [4, 'Pix enviado - Maria Souza', -5000], [5, 'POSTO IPIRANGA 2231', -15003],
        [6, 'DROGASIL 0412', -3289], [7, 'NETFLIX.COM', -3990], [8, 'PADARIA DO BAIRRO', -1452], [9, 'UBER *TRIP', -2711],
        [10, 'IFOOD *IFD', -4876], [11, 'Compra no débito - Livraria Cultura', -8990], [12, 'SUPERMERCADO BOM PRECO', -9734],
        [13, 'Pix recebido - Freelance logotipo', 30000], [14, 'ESTACIONAMENTO CENTRO', -1500], [15, 'CINEMARK', -5600],
        [16, 'Tarifa pacote de serviços', -1990], [17, 'Pix enviado - Maria Souza', -2500],
    ];
    $csv = "Data;Descrição;Valor\r\n";
    foreach ($linhas as [$dias, $desc, $valor]) {
        $data = date('d/m/Y', strtotime("-$dias days"));
        $csv .= $data . ';' . $desc . ';' . number_format($valor / 100, 2, ',', '') . "\r\n";
    }
    return $csv;
}
