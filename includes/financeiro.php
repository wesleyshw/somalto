<?php
/**
 * Regras de negócio financeiras do Somalto.
 *
 * Convenções:
 *  - Todas as funções agem sobre o usuário logado (uid()) — isolamento total (RNF05).
 *    Funções usadas pelo cron recebem $usuario_id explicitamente.
 *  - Valores em centavos (int). Percentuais em string do banco ("2.00").
 *  - Violação de regra => DomainException com mensagem para o usuário.
 *  - Nada é apagado (RNF02): só mudança de status.
 *  - Operações que mexem no saldo rodam em transação com o usuário travado (FOR UPDATE).
 */

// ======================================================================= saldo

/** Trava a linha do usuário e devolve o saldo em centavos (use dentro de db_transacao). */
function travar_saldo(int $usuario_id): int
{
    $s = db_valor("SELECT saldo FROM usuarios WHERE id = ? AND status = 'ativo' FOR UPDATE", [$usuario_id]);
    if ($s === null) {
        throw new DomainException('Conta indisponível.');
    }
    return db_para_centavos($s);
}

function gravar_saldo(int $usuario_id, int $centavos): void
{
    if (abs($centavos) > 99999999999999) {
        throw new DomainException('Operação recusada: o saldo passaria do limite suportado pelo sistema.');
    }
    db_alterar('UPDATE usuarios SET saldo = ? WHERE id = ?', [centavos_para_db($centavos), $usuario_id]);
}

/** Saldo atual (RF12) em centavos. */
function saldo_atual(): int
{
    return db_para_centavos(db_valor('SELECT saldo FROM usuarios WHERE id = ?', [uid()]));
}

/** Saldo reconstruído a partir das movimentações (auditoria do saldo gravado). */
function saldo_pelo_historico(int $usuario_id, ?string $ate = null): int
{
    $sql = "SELECT COALESCE(SUM(CASE WHEN natureza = 'entrada' THEN valor ELSE -valor END), 0)
              FROM movimentacoes
             WHERE usuario_id = ? AND status IN ('efetivada','estornada')";
    $params = [$usuario_id];
    if ($ate !== null) {
        $sql .= ' AND data_movimento <= ?';
        $params[] = $ate;
    }
    return db_para_centavos(db_valor($sql, $params));
}

/** Percentual "2.50" -> pontos-base (250). */
function pct_para_bp($pct): int
{
    return db_para_centavos((string) $pct);
}

/** Valida percentual digitado (0 a 100, até 2 casas). Retorna "2.50" ou lança erro. */
function validar_pct(string $texto, string $campo): string
{
    if ($texto === '') {
        return '0.00';
    }
    $bp = dinheiro_para_centavos($texto);
    if ($bp === null || $bp < 0 || $bp > 10000) {
        throw new DomainException("Informe $campo entre 0 e 100%.");
    }
    return centavos_para_db($bp);
}

/** Valida valor monetário digitado (> 0). */
function validar_valor(string $texto, string $campo = 'o valor', bool $permite_zero = false): int
{
    $c = dinheiro_para_centavos($texto);
    if ($c === null || $c < 0 || (!$permite_zero && $c === 0)) {
        throw new DomainException('Informe ' . $campo . ($permite_zero ? ' (zero ou mais).' : ' maior que zero.'));
    }
    if ($c > 99999999999) { // R$ 999.999.999,99
        throw new DomainException('Valor acima do permitido.');
    }
    return $c;
}

// ======================================================================= categorias (RF06)

function categorias_listar(bool $so_ativas = true): array
{
    $sql = 'SELECT id, nome, orcamento, status FROM categorias WHERE usuario_id = ?' . ($so_ativas ? " AND status = 'ativa'" : '') . ' ORDER BY nome';
    return db_linhas($sql, [uid()]);
}

function categoria_obter(int $id): ?array
{
    return db_linha('SELECT id, nome, orcamento, status FROM categorias WHERE id = ? AND usuario_id = ?', [$id, uid()]);
}

/** Define (ou remove, com texto vazio) o limite de gastos por mês da categoria. */
function categoria_definir_orcamento(int $id, string $texto): void
{
    if (!categoria_obter($id)) {
        throw new DomainException('Categoria não encontrada.');
    }
    $valor = trim($texto) === '' ? null : validar_valor($texto, 'o limite mensal');
    db_alterar('UPDATE categorias SET orcamento = ? WHERE id = ? AND usuario_id = ?',
        [$valor === null ? null : centavos_para_db($valor), $id, uid()]);
    auditar('orcamento_definido', ['categoria_id' => $id, 'limite' => $valor === null ? null : centavos_para_db($valor)]);
}

/**
 * Orçamento do mês: categorias ativas com limite, quanto já foi gasto (pagamentos efetivados) e o percentual.
 * Retorna lista de ['id','nome','limite','gasto','pct'] (centavos), da mais usada para a menos usada.
 */
function orcamento_mes(?int $usuario_id = null, ?string $mes = null): array
{
    $usuario_id = $usuario_id ?? uid();
    $de = ($mes ?? date('Y-m')) . '-01';
    $fim = date('Y-m-t', strtotime($de));
    // gasto = pago no mês; a_pagar = parcelas pendentes que vencem no mês (despesa cadastrada e ainda não paga).
    // O percentual usa o comprometido (gasto + a pagar), para o limite valer assim que a despesa é lançada.
    $linhas = db_linhas(
        "SELECT c.id, c.nome, c.orcamento,
                (SELECT COALESCE(SUM(m.valor), 0) FROM movimentacoes m
                  WHERE m.categoria_id = c.id AND m.usuario_id = c.usuario_id
                    AND m.tipo = 'pagamento' AND m.status = 'efetivada' AND m.data_movimento BETWEEN ? AND ?) AS gasto,
                (SELECT COALESCE(SUM(d.valor_parcela - d.pago_parcela_atual), 0) FROM dividas d
                  WHERE d.categoria_id = c.id AND d.usuario_id = c.usuario_id
                    AND d.status = 'pendente' AND d.vencimento BETWEEN ? AND ?) AS a_pagar
           FROM categorias c
          WHERE c.usuario_id = ? AND c.status = 'ativa' AND c.orcamento IS NOT NULL AND c.orcamento > 0",
        [$de, $fim, $de, $fim, $usuario_id]
    );
    $saida = [];
    foreach ($linhas as $l) {
        $limite = db_para_centavos($l['orcamento']);
        $gasto = db_para_centavos($l['gasto']);
        $a_pagar = max(0, db_para_centavos($l['a_pagar']));
        $comprometido = $gasto + $a_pagar;
        $saida[] = ['id' => (int) $l['id'], 'nome' => $l['nome'], 'limite' => $limite, 'gasto' => $gasto,
                    'a_pagar' => $a_pagar, 'comprometido' => $comprometido,
                    'pct' => $limite > 0 ? (int) floor($comprometido * 100 / $limite) : 0];
    }
    usort($saida, fn($a, $b) => $b['pct'] <=> $a['pct']);
    return $saida;
}

/** Saldo no fim de cada um dos últimos $meses meses (o mês atual até hoje). Lista de ['mes' => 'AAAA-MM', 'saldo' => centavos]. */
function saldo_mensal(int $meses = 6): array
{
    // Não mostra meses antes do primeiro lançamento (ficariam zerados no gráfico); no mínimo 2 pontos.
    $primeiro = db_valor("SELECT MIN(data_movimento) FROM movimentacoes WHERE usuario_id = ? AND status IN ('efetivada','estornada')", [uid()]);
    if ($primeiro !== null) {
        $desde = (int) ((date('Y') - (int) substr($primeiro, 0, 4)) * 12 + date('n') - (int) substr($primeiro, 5, 2)) + 1;
        $meses = max(2, min($meses, $desde));
    }
    $pontos = [];
    $base = strtotime(date('Y-m-01'));
    for ($i = $meses - 1; $i >= 0; $i--) {
        $ini = strtotime("-$i month", $base);
        $fim = $i === 0 ? hoje() : date('Y-m-t', $ini);
        $pontos[] = ['mes' => date('Y-m', $ini), 'saldo' => saldo_pelo_historico(uid(), $fim)];
    }
    return $pontos;
}

function validar_nome_categoria(string $nome): string
{
    $nome = trim(preg_replace('/\s+/', ' ', $nome));
    if (mb_strlen($nome) < 2 || mb_strlen($nome) > 60) {
        throw new DomainException('O nome da categoria deve ter de 2 a 60 caracteres.');
    }
    return $nome;
}

/** Cria categoria (ou reativa uma inativa de mesmo nome). Retorna o id. */
function categoria_criar(string $nome): int
{
    $nome = validar_nome_categoria($nome);
    $existente = db_linha('SELECT id, status FROM categorias WHERE usuario_id = ? AND nome = ?', [uid(), $nome]);
    if ($existente) {
        if ($existente['status'] === 'ativa') {
            throw new DomainException('Já existe uma categoria com esse nome.');
        }
        db_alterar("UPDATE categorias SET status = 'ativa' WHERE id = ?", [(int) $existente['id']]);
        return (int) $existente['id'];
    }
    if ((int) db_valor('SELECT COUNT(*) FROM categorias WHERE usuario_id = ?', [uid()]) >= 100) {
        throw new DomainException('Limite de 100 categorias atingido.');
    }
    return db_inserir('INSERT INTO categorias (usuario_id, nome) VALUES (?, ?)', [uid(), $nome]);
}

function categoria_renomear(int $id, string $nome): void
{
    $nome = validar_nome_categoria($nome);
    if (!categoria_obter($id)) {
        throw new DomainException('Categoria não encontrada.');
    }
    $dup = db_valor('SELECT id FROM categorias WHERE usuario_id = ? AND nome = ? AND id <> ?', [uid(), $nome, $id]);
    if ($dup) {
        throw new DomainException('Já existe uma categoria com esse nome.');
    }
    db_alterar('UPDATE categorias SET nome = ? WHERE id = ? AND usuario_id = ?', [$nome, $id, uid()]);
}

function categoria_alterar_status(int $id, bool $ativa): void
{
    if (!categoria_obter($id)) {
        throw new DomainException('Categoria não encontrada.');
    }
    db_alterar('UPDATE categorias SET status = ? WHERE id = ? AND usuario_id = ?', [$ativa ? 'ativa' : 'inativa', $id, uid()]);
}

/** Valida categoria informada em formulário: '' => null; senão precisa ser ativa e do usuário. */
function validar_categoria_id($valor): ?int
{
    if ($valor === '' || $valor === null || $valor === '0') {
        return null;
    }
    $id = (int) $valor;
    $c = $id > 0 ? categoria_obter($id) : null;
    if (!$c || $c['status'] !== 'ativa') {
        throw new DomainException('Categoria inválida.');
    }
    return $id;
}

// ======================================================================= fontes de renda (RF03-RF05)

const TIPOS_FONTE = ['salario', 'aluguel', 'autonomo', 'investimento', 'beneficio', 'outro'];

function fontes_listar(?string $status = null): array
{
    $sql = 'SELECT * FROM fontes_renda WHERE usuario_id = ?';
    $p = [uid()];
    if ($status !== null) {
        $sql .= ' AND status = ?';
        $p[] = $status;
    }
    return db_linhas($sql . ' ORDER BY status, nome', $p);
}

function fonte_obter(int $id): ?array
{
    return db_linha('SELECT * FROM fontes_renda WHERE id = ? AND usuario_id = ?', [$id, uid()]);
}

/**
 * Cria (id null) ou edita uma fonte ativa.
 * $dados: nome, tipo, valor_previsto (texto), dia_recebimento (texto, ''=sem dia), recorrente (bool)
 */
function fonte_salvar(?int $id, array $dados): int
{
    $nome = trim(preg_replace('/\s+/', ' ', (string) ($dados['nome'] ?? '')));
    if (mb_strlen($nome) < 2 || mb_strlen($nome) > 120) {
        throw new DomainException('Informe o nome da fonte (2 a 120 caracteres).');
    }
    $tipo = (string) ($dados['tipo'] ?? 'outro');
    if (!in_array($tipo, TIPOS_FONTE, true)) {
        throw new DomainException('Tipo de fonte inválido.');
    }
    $valor = validar_valor((string) ($dados['valor_previsto'] ?? ''), 'o valor previsto', true);
    $dia_txt = (string) ($dados['dia_recebimento'] ?? '');
    $dia = null;
    if ($dia_txt !== '') {
        if (!preg_match('/^\d{1,2}$/', $dia_txt) || (int) $dia_txt < 1 || (int) $dia_txt > 31) {
            throw new DomainException('Dia de recebimento deve ser de 1 a 31.');
        }
        $dia = (int) $dia_txt;
    }
    $recorrente = !empty($dados['recorrente']);
    if ($recorrente && ($dia === null || $valor === 0)) {
        throw new DomainException('Para gerar recebimentos mensais, informe o valor previsto e o dia de recebimento.');
    }

    if ($id === null) {
        if ((int) db_valor('SELECT COUNT(*) FROM fontes_renda WHERE usuario_id = ?', [uid()]) >= 200) {
            throw new DomainException('Limite de fontes atingido.');
        }
        $novo = db_inserir(
            'INSERT INTO fontes_renda (usuario_id, nome, tipo, valor_previsto, dia_recebimento, recorrente) VALUES (?, ?, ?, ?, ?, ?)',
            [uid(), $nome, $tipo, centavos_para_db($valor), $dia, $recorrente ? 1 : 0]
        );
        auditar('fonte_criada', ['fonte_id' => $novo]);
        return $novo;
    }
    $f = fonte_obter($id);
    if (!$f) {
        throw new DomainException('Fonte de renda não encontrada.');
    }
    if ($f['status'] !== 'ativa') {
        throw new DomainException('Só é possível editar fontes ativas.');
    }
    db_alterar(
        'UPDATE fontes_renda SET nome = ?, tipo = ?, valor_previsto = ?, dia_recebimento = ?, recorrente = ? WHERE id = ? AND usuario_id = ?',
        [$nome, $tipo, centavos_para_db($valor), $dia, $recorrente ? 1 : 0, $id, uid()]
    );
    auditar('fonte_editada', ['fonte_id' => $id]);
    return $id;
}

/** Recebimentos com status 'prevista' (ainda não confirmados, inclusive vencidos) vinculados à fonte. */
function fonte_previstos(int $fonte_id): array
{
    return db_linhas(
        "SELECT id, valor, data_movimento, descricao FROM movimentacoes
          WHERE usuario_id = ? AND fonte_id = ? AND status = 'prevista' ORDER BY data_movimento",
        [uid(), $fonte_id]
    );
}

/**
 * Inativa a fonte (RF05 / Figura 4). Se houver recebimentos previstos e $confirmar for false,
 * lança DomainException pedindo confirmação. Com $confirmar, os previstos viram 'cancelada'.
 * Retorna quantos previstos foram cancelados.
 */
function fonte_inativar(int $id, bool $confirmar): int
{
    return db_transacao(function () use ($id, $confirmar) {
        travar_saldo(uid()); // ordem de travas usuário -> fonte -> movimentações
        $f = db_linha('SELECT * FROM fontes_renda WHERE id = ? AND usuario_id = ? FOR UPDATE', [$id, uid()]);
        if (!$f) {
            throw new DomainException('Fonte de renda não encontrada.');
        }
        if ($f['status'] === 'inativa') {
            throw new DomainException('Esta fonte já está inativa.');
        }
        $previstos = count(fonte_previstos($id));
        if ($previstos > 0 && !$confirmar) {
            throw new DomainException("Há $previstos recebimento(s) previsto(s) vinculado(s) a esta fonte. Confirme para cancelá-los e inativar.");
        }
        $cancelados = db_alterar(
            "UPDATE movimentacoes SET status = 'cancelada' WHERE usuario_id = ? AND fonte_id = ? AND status = 'prevista'",
            [uid(), $id]
        );
        db_alterar(
            "UPDATE fontes_renda SET status = 'inativa', recorrente = 0, inativada_em = NOW() WHERE id = ? AND usuario_id = ?",
            [$id, uid()]
        );
        auditar('fonte_inativada', ['fonte_id' => $id, 'previstos_cancelados' => $cancelados]);
        return $cancelados;
    });
}

/** Reativa uma fonte inativa. A geração mensal (recorrente) fica desligada: o usuário religa ao editar a fonte. */
function fonte_reativar(int $id): void
{
    $f = fonte_obter($id);
    if (!$f || $f['status'] !== 'inativa') {
        throw new DomainException('Fonte não encontrada ou já ativa.');
    }
    db_alterar("UPDATE fontes_renda SET status = 'ativa', inativada_em = NULL WHERE id = ? AND usuario_id = ?", [$id, uid()]);
    auditar('fonte_reativada', ['fonte_id' => $id]);
}

// ======================================================================= recebimentos (RF09)

/** Limite de 500 lançamentos por dia por usuário (chame com o usuário travado, dentro da transação). */
function lancamentos_limite_diario(int $uid, int $novos): void
{
    $ja = (int) db_valor('SELECT COUNT(*) FROM movimentacoes WHERE usuario_id = ? AND criado_em >= NOW() - INTERVAL 1 DAY', [$uid]);
    if ($ja + $novos > 500) {
        throw new DomainException($novos > 1
            ? 'Esta importação passaria do limite de 500 lançamentos por dia (' . $ja . ' já feitos). Importe menos linhas ou tente amanhã.'
            : 'Limite diário de lançamentos atingido. Tente novamente amanhã.');
    }
}

function validar_descricao(string $texto, string $padrao = ''): string
{
    $t = trim(preg_replace('/\s+/', ' ', $texto));
    if ($t === '') {
        $t = $padrao;
    }
    if (mb_strlen($t) < 2 || mb_strlen($t) > 160) {
        throw new DomainException('A descrição deve ter de 2 a 160 caracteres.');
    }
    return $t;
}

/**
 * Registra recebimento. Data futura => 'prevista' (não altera o saldo);
 * hoje ou passada => 'efetivada' e soma ao saldo. Retorna o id da movimentação.
 */
function registrar_recebimento(int $valor, string $data, string $descricao, ?int $fonte_id): int
{
    if ($valor <= 0) {
        throw new DomainException('Informe um valor maior que zero.');
    }
    $fonte = null;
    if ($fonte_id !== null) {
        $fonte = fonte_obter($fonte_id);
        if (!$fonte || $fonte['status'] !== 'ativa') {
            throw new DomainException('Fonte de renda inválida ou inativa.');
        }
    }
    $descricao = validar_descricao($descricao, $fonte ? $fonte['nome'] : '');
    $futura = $data > hoje();
    $uid = uid();

    return db_transacao(function () use ($uid, $valor, $data, $descricao, $fonte_id, $futura) {
        $saldo = travar_saldo($uid);
        // Conferidos com o usuário travado: sem corrida com outra aba (limite diário e fonte inativada).
        lancamentos_limite_diario($uid, 1);
        if ($fonte_id !== null && db_valor("SELECT status FROM fontes_renda WHERE id = ? AND usuario_id = ? FOR UPDATE", [$fonte_id, $uid]) !== 'ativa') {
            throw new DomainException('Fonte de renda inválida ou inativa.');
        }
        $id = db_inserir(
            'INSERT INTO movimentacoes (usuario_id, tipo, natureza, valor, valor_principal, descricao, data_movimento, status, fonte_id, efetivada_em)
             VALUES (?, \'recebimento\', \'entrada\', ?, ?, ?, ?, ?, ?, ' . ($futura ? 'NULL' : 'NOW()') . ')',
            [$uid, centavos_para_db($valor), centavos_para_db($valor), $descricao, $data, $futura ? 'prevista' : 'efetivada', $fonte_id]
        );
        if (!$futura) {
            gravar_saldo($uid, $saldo + $valor);
        }
        auditar($futura ? 'recebimento_previsto' : 'recebimento', ['mov_id' => $id, 'valor' => centavos_para_db($valor)], $uid);
        return $id;
    });
}

/** Confirma um recebimento previsto (opcionalmente ajustando valor/data). */
function confirmar_recebimento(int $mov_id, ?int $valor = null, ?string $data = null): void
{
    $uid = uid();
    db_transacao(function () use ($uid, $mov_id, $valor, $data) {
        $saldo = travar_saldo($uid);
        $m = db_linha("SELECT * FROM movimentacoes WHERE id = ? AND usuario_id = ? FOR UPDATE", [$mov_id, $uid]);
        if (!$m || $m['status'] !== 'prevista') {
            throw new DomainException('Recebimento previsto não encontrado.');
        }
        $v = $valor ?? db_para_centavos($m['valor']);
        if ($v <= 0) {
            throw new DomainException('Informe um valor maior que zero.');
        }
        $d = $data ?? min(hoje(), $m['data_movimento']);
        if ($d > hoje()) {
            throw new DomainException('A data de confirmação não pode ser futura.');
        }
        db_alterar(
            "UPDATE movimentacoes SET status = 'efetivada', valor = ?, valor_principal = ?, data_movimento = ?, efetivada_em = NOW() WHERE id = ?",
            [centavos_para_db($v), centavos_para_db($v), $d, $mov_id]
        );
        gravar_saldo($uid, $saldo + $v);
        auditar('recebimento_confirmado', ['mov_id' => $mov_id, 'valor' => centavos_para_db($v)], $uid);
    });
}

/** Cancela um recebimento previsto (não mexe no saldo). */
function cancelar_previsto(int $mov_id): void
{
    $n = db_transacao(function () use ($mov_id) {
        travar_saldo(uid());
        return db_alterar(
            "UPDATE movimentacoes SET status = 'cancelada' WHERE id = ? AND usuario_id = ? AND status = 'prevista'",
            [$mov_id, uid()]
        );
    });
    if ($n === 0) {
        throw new DomainException('Recebimento previsto não encontrado.');
    }
    auditar('previsto_cancelado', ['mov_id' => $mov_id]);
}

// ======================================================================= onboarding

/**
 * Conclui a configuração inicial: exige saldo inicial > 0 OU fonte de renda primária.
 * $saldo_inicial em centavos (0 = não informado). $fonte: dados para fonte_salvar() ou null.
 */
/**
 * Conclui a configuração inicial. $saldo_inicial pode ser negativo (conta no cheque especial ou devedora):
 * vira uma movimentação "Saldo inicial" de saída.
 */
function onboarding_concluir(int $saldo_inicial, ?array $fonte): void
{
    $uid = uid();
    if ($saldo_inicial === 0 && $fonte === null) {
        throw new DomainException('Informe um saldo inicial ou cadastre sua fonte de renda principal para começar.');
    }
    db_transacao(function () use ($uid, $saldo_inicial, $fonte) {
        $saldo = travar_saldo($uid);
        $ja = (int) db_valor('SELECT onboarding_concluido FROM usuarios WHERE id = ?', [$uid]);
        if ($ja) {
            throw new DomainException('A configuração inicial já foi concluída.');
        }
        if ($fonte !== null) {
            fonte_salvar(null, $fonte);
        }
        if ($saldo_inicial !== 0) {
            $abs = abs($saldo_inicial);
            db_inserir(
                "INSERT INTO movimentacoes (usuario_id, tipo, natureza, valor, valor_principal, descricao, data_movimento, status, efetivada_em)
                 VALUES (?, 'saldo_inicial', ?, ?, ?, 'Saldo inicial', ?, 'efetivada', NOW())",
                [$uid, $saldo_inicial < 0 ? 'saida' : 'entrada', centavos_para_db($abs), centavos_para_db($abs), hoje()]
            );
            gravar_saldo($uid, $saldo + $saldo_inicial);
        }
        db_alterar('UPDATE usuarios SET onboarding_concluido = 1 WHERE id = ?', [$uid]);
        auditar('onboarding_concluido', ['saldo_inicial' => centavos_para_db($saldo_inicial), 'fonte' => $fonte !== null], $uid);
    });
    usuario_atual(true);
    gerar_recorrencias($uid);
}

// ======================================================================= dívidas (RF07, RF08, RF10)

function dividas_listar(?string $status = 'pendente'): array
{
    $sql = 'SELECT d.*, c.nome AS categoria_nome FROM dividas d LEFT JOIN categorias c ON c.id = d.categoria_id AND c.usuario_id = d.usuario_id WHERE d.usuario_id = ?';
    $p = [uid()];
    if ($status !== null) {
        $sql .= ' AND d.status = ?';
        $p[] = $status;
    }
    $ordem = $status === 'pendente' ? ' ORDER BY d.vencimento, d.id' : ' ORDER BY d.atualizado_em DESC, d.id DESC';
    return db_linhas($sql . $ordem, $p);
}

function divida_obter(int $id): ?array
{
    return db_linha(
        'SELECT d.*, c.nome AS categoria_nome FROM dividas d LEFT JOIN categorias c ON c.id = d.categoria_id AND c.usuario_id = d.usuario_id WHERE d.id = ? AND d.usuario_id = ?',
        [$id, uid()]
    );
}

/** Valor (centavos) da parcela número $k (1..n). A última absorve o arredondamento. */
function divida_valor_parcela(array $d, int $k): int
{
    $n = (int) $d['num_parcelas'];
    $parcela = db_para_centavos($d['valor_parcela']);
    if ($k < $n) {
        return $parcela;
    }
    return db_para_centavos($d['valor_total']) - $parcela * ($n - 1);
}

/**
 * Situação calculada da dívida:
 * parcela_atual, parcelas_restantes, valor_parcela_atual, restante_parcela, saldo_devedor (centavos),
 * atrasada (bool), dias_atraso, vence_em (dias até o vencimento; negativo se atrasada).
 */
function divida_resumo(array $d, ?string $data = null): array
{
    $data = $data ?? hoje();
    $n = (int) $d['num_parcelas'];
    $pagas = (int) $d['parcelas_pagas'];
    $pago_atual = db_para_centavos($d['pago_parcela_atual']);
    $pendente = $d['status'] === 'pendente';
    $k = min($pagas + 1, $n);
    $valor_k = divida_valor_parcela($d, $k);
    $saldo = 0;
    if ($pendente) {
        for ($i = $pagas + 1; $i <= $n; $i++) {
            $saldo += divida_valor_parcela($d, $i);
        }
        $saldo -= $pago_atual;
    }
    $vence_em = dias_entre($data, $d['vencimento']);
    return [
        'parcela_atual'       => $pendente ? $pagas + 1 : $n,
        'parcelas_restantes'  => $pendente ? $n - $pagas : 0,
        'valor_parcela_atual' => $valor_k,
        'restante_parcela'    => $pendente ? $valor_k - $pago_atual : 0,
        'saldo_devedor'       => $saldo,
        'atrasada'            => $pendente && $vence_em < 0,
        'dias_atraso'         => $pendente && $vence_em < 0 ? -$vence_em : 0,
        'vence_em'            => $vence_em,
    ];
}

/**
 * Impressão digital do estado da dívida (tudo que muda o valor de um pagamento).
 * A página de pagamento envia a impressão da prévia e pagar_divida() confere dentro da transação.
 */
function divida_impressao(array $d): string
{
    return hash('sha256', implode('|', [
        $d['id'], $d['status'], $d['parcelas_pagas'], $d['pago_parcela_atual'], $d['vencimento'],
        $d['valor_total'], $d['num_parcelas'], $d['valor_parcela'], $d['multa_pct'], $d['juros_mes_pct'],
        hoje(), // a prévia vale só no dia: juros e multa mudam à meia-noite
    ]));
}

/** Multa + juros pró-rata dia sobre $base se pago após o vencimento (extend do caso de uso). */
function calcular_encargos(array $d, int $base, string $data_pagamento): array
{
    $dias = dias_entre($d['vencimento'], $data_pagamento);
    if ($dias <= 0 || $base <= 0) {
        return ['multa' => 0, 'juros' => 0, 'total' => 0, 'dias' => 0];
    }
    $multa = intdiv($base * pct_para_bp($d['multa_pct']) + 5000, 10000);
    // juros = base * bp * dias / 300000, calculado em partes para não estourar o inteiro de 64 bits
    $x = $base * pct_para_bp($d['juros_mes_pct']);
    $juros = intdiv($x, 300000) * $dias + intdiv(($x % 300000) * $dias + 150000, 300000);
    return ['multa' => $multa, 'juros' => $juros, 'total' => $multa + $juros, 'dias' => $dias];
}

/**
 * Cria (id null) ou edita (só pendente e sem nenhum pagamento) uma dívida/despesa.
 * $dados: descricao, credor, categoria_id, valor_total (texto), num_parcelas, vencimento (Y-m-d),
 *         multa_pct, juros_mes_pct (texto), recorrente (bool; só para 1 parcela)
 */
function divida_salvar(?int $id, array $dados): int
{
    $descricao = validar_descricao((string) ($dados['descricao'] ?? ''));
    $credor = trim(preg_replace('/\s+/', ' ', (string) ($dados['credor'] ?? '')));
    if (mb_strlen($credor) < 2 || mb_strlen($credor) > 120) {
        throw new DomainException('Informe o credor (2 a 120 caracteres).');
    }
    $categoria_id = validar_categoria_id($dados['categoria_id'] ?? '');
    $total = validar_valor((string) ($dados['valor_total'] ?? ''), 'o valor');
    $n_txt = (string) ($dados['num_parcelas'] ?? '1');
    if (!preg_match('/^\d{1,3}$/', $n_txt) || (int) $n_txt < 1 || (int) $n_txt > 360) {
        throw new DomainException('Número de parcelas deve ser de 1 a 360.');
    }
    $n = (int) $n_txt;
    if ($total < $n) {
        throw new DomainException('Valor muito baixo para o número de parcelas.');
    }
    $venc = validar_data($dados['vencimento'] ?? '');
    if ($venc === null) {
        throw new DomainException('Informe uma data de vencimento válida.');
    }
    $multa = validar_pct((string) ($dados['multa_pct'] ?? ''), 'a multa');
    $juros = validar_pct((string) ($dados['juros_mes_pct'] ?? ''), 'os juros ao mês');
    $recorrente = !empty($dados['recorrente']);
    if ($recorrente && $n !== 1) {
        throw new DomainException('Conta recorrente (mensal) deve ter 1 parcela.');
    }
    $parcela = intdiv($total, $n);
    $dia = (int) substr($venc, 8, 2);
    $ref = substr($venc, 0, 7);

    if ($id === null) {
        if ((int) db_valor("SELECT COUNT(*) FROM dividas WHERE usuario_id = ? AND status = 'pendente'", [uid()]) >= 1000) {
            throw new DomainException('Limite de dívidas pendentes atingido.');
        }
        return db_transacao(function () use ($descricao, $credor, $categoria_id, $total, $n, $parcela, $dia, $venc, $multa, $juros, $recorrente, $ref) {
            $novo = db_inserir(
                'INSERT INTO dividas (usuario_id, categoria_id, descricao, credor, valor_total, num_parcelas, valor_parcela,
                                      dia_vencimento, vencimento, multa_pct, juros_mes_pct, recorrente, recorrencia_ativa, referencia)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                [uid(), $categoria_id, $descricao, $credor, centavos_para_db($total), $n, centavos_para_db($parcela),
                 $dia, $venc, $multa, $juros, $recorrente ? 1 : 0, $recorrente ? 1 : 0, $recorrente ? $ref : null]
            );
            if ($recorrente) {
                db_alterar('UPDATE dividas SET recorrencia_id = id WHERE id = ?', [$novo]);
            }
            auditar('divida_criada', ['divida_id' => $novo, 'valor' => centavos_para_db($total)]);
            return $novo;
        });
    }

    return db_transacao(function () use ($id, $descricao, $credor, $categoria_id, $total, $n, $parcela, $dia, $venc, $multa, $juros, $ref) {
        travar_saldo(uid()); // ordem de travas usuário -> dívida
        $d = db_linha('SELECT * FROM dividas WHERE id = ? AND usuario_id = ? FOR UPDATE', [$id, uid()]);
        if (!$d) {
            throw new DomainException('Dívida não encontrada.');
        }
        if ($d['status'] !== 'pendente' || (int) $d['parcelas_pagas'] > 0 || db_para_centavos($d['pago_parcela_atual']) > 0) {
            throw new DomainException('Só é possível editar dívidas pendentes que ainda não receberam pagamento.');
        }
        if ((int) $d['recorrente'] && $n !== 1) {
            throw new DomainException('Conta recorrente (mensal) deve ter 1 parcela.');
        }
        db_alterar(
            'UPDATE dividas SET categoria_id = ?, descricao = ?, credor = ?, valor_total = ?, num_parcelas = ?, valor_parcela = ?,
                    dia_vencimento = ?, vencimento = ?, multa_pct = ?, juros_mes_pct = ?
              WHERE id = ? AND usuario_id = ?',
            [$categoria_id, $descricao, $credor, centavos_para_db($total), $n, centavos_para_db($parcela),
             $dia, $venc, $multa, $juros, $id, uid()]
        );
        if ((int) $d['recorrente'] && (int) $d['recorrencia_id'] === (int) $d['id']) {
            // Conta recorrente (raiz): o mês de referência acompanha o vencimento, senão a
            // geração mensal criaria contas para meses anteriores ao novo vencimento.
            $existe = db_valor('SELECT id FROM dividas WHERE recorrencia_id = ? AND referencia = ? AND id <> ?', [$id, $ref, $id]);
            if ($existe) {
                throw new DomainException('Já existe a conta deste mês para esta recorrência; escolha outro vencimento.');
            }
            db_alterar('UPDATE dividas SET referencia = ? WHERE id = ?', [$ref, $id]);
        }
        auditar('divida_editada', ['divida_id' => $id]);
        return $id;
    });
}

/** Cancela dívida lançada por engano (sem pagamentos). Não apaga: status 'cancelada'. */
function divida_cancelar(int $id): void
{
    db_transacao(function () use ($id) {
        travar_saldo(uid()); // mesma ordem de travas do pagamento (usuário -> dívida): evita deadlock
        $d = db_linha('SELECT * FROM dividas WHERE id = ? AND usuario_id = ? FOR UPDATE', [$id, uid()]);
        if (!$d || $d['status'] !== 'pendente') {
            throw new DomainException('Dívida não encontrada ou não está pendente.');
        }
        $pagamentos = (int) db_valor("SELECT COUNT(*) FROM movimentacoes WHERE divida_id = ? AND usuario_id = ? AND tipo = 'pagamento' AND status = 'efetivada'", [$id, uid()]);
        if ($pagamentos > 0 || (int) $d['parcelas_pagas'] > 0) {
            throw new DomainException('Esta dívida já tem pagamentos. Estorne-os antes de cancelar.');
        }
        db_alterar("UPDATE dividas SET status = 'cancelada', cancelada_em = NOW(), recorrencia_ativa = 0 WHERE id = ?", [$id]);
        auditar('divida_cancelada', ['divida_id' => $id]);
    });
}

/** Encerra a recorrência mensal (a partir do próximo mês). */
function divida_parar_recorrencia(int $id): void
{
    $d = divida_obter($id);
    if (!$d || !(int) $d['recorrente']) {
        throw new DomainException('Conta recorrente não encontrada.');
    }
    $raiz = (int) ($d['recorrencia_id'] ?: $d['id']);
    db_alterar('UPDATE dividas SET recorrencia_ativa = 0 WHERE id = ? AND usuario_id = ?', [$raiz, uid()]);
    auditar('recorrencia_encerrada', ['divida_id' => $raiz]);
}

/**
 * Calcula um pagamento sem gravar.
 * $modo: 'parcela' (quita a parcela atual), 'parcial' (abate $valor_parcial da parcela atual),
 *        'antecipar' (quita a atual + as próximas, total de $qtd parcelas).
 * Retorna: principal, encargos (array), total, parcelas_quitadas, novo (estado da dívida).
 */
function divida_calcular_pagamento(array $d, string $modo, int $valor_parcial = 0, int $qtd = 1, ?string $data = null): array
{
    $data = $data ?? hoje();
    if ($d['status'] !== 'pendente') {
        throw new DomainException('Esta dívida não está pendente.');
    }
    $r = divida_resumo($d, $data);
    $n = (int) $d['num_parcelas'];
    $pagas = (int) $d['parcelas_pagas'];
    $restante = $r['restante_parcela'];

    if ($modo === 'parcial') {
        if ($valor_parcial <= 0) {
            throw new DomainException('Informe o valor do pagamento parcial.');
        }
        if ($valor_parcial >= $restante) {
            $modo = 'parcela';
        }
    }
    if ($modo === 'parcela') {
        $qtd = 1;
    } elseif ($modo === 'antecipar') {
        if ($qtd < 1 || $qtd > $r['parcelas_restantes']) {
            throw new DomainException('Quantidade de parcelas inválida (1 a ' . $r['parcelas_restantes'] . ').');
        }
    } elseif ($modo !== 'parcial') {
        throw new DomainException('Forma de pagamento inválida.');
    }

    if ($modo === 'parcial') {
        $base_atual = $valor_parcial;
        $principal = $valor_parcial;
        $quitadas = 0;
    } else {
        $base_atual = $restante;
        $principal = $restante;
        for ($i = $pagas + 2; $i <= $pagas + $qtd; $i++) {
            $principal += divida_valor_parcela($d, $i);
        }
        $quitadas = $qtd;
    }
    $enc = calcular_encargos($d, $base_atual, $data);

    $novo_pagas = $pagas + $quitadas;
    $novo = [
        'parcelas_pagas'     => $novo_pagas,
        'pago_parcela_atual' => $quitadas ? 0 : db_para_centavos($d['pago_parcela_atual']) + $valor_parcial,
        'vencimento'         => $quitadas && $novo_pagas < $n ? somar_meses($d['vencimento'], $quitadas, (int) $d['dia_vencimento']) : $d['vencimento'],
        'status'             => $novo_pagas >= $n ? 'liquidada' : 'pendente',
    ];
    return [
        'modo'              => $modo,
        'principal'         => $principal,
        'encargos'          => $enc,
        'total'             => $principal + $enc['total'],
        'parcelas_quitadas' => $quitadas,
        'novo'              => $novo,
    ];
}

/**
 * Registra pagamento de dívida (RF10 / Figura 3): valida saldo, subtrai, grava a movimentação
 * e atualiza a dívida (liquidada na última parcela). Retorna o id da movimentação.
 * A senha (RNF01) deve ser conferida pela página antes de chamar.
 */
function pagar_divida(int $divida_id, string $modo, int $valor_parcial = 0, int $qtd = 1, ?string $impressao_esperada = null): int
{
    $uid = uid();
    return db_transacao(function () use ($uid, $divida_id, $modo, $valor_parcial, $qtd, $impressao_esperada) {
        $saldo = travar_saldo($uid);
        $d = db_linha('SELECT * FROM dividas WHERE id = ? AND usuario_id = ? FOR UPDATE', [$divida_id, $uid]);
        if (!$d) {
            throw new DomainException('Dívida não encontrada.');
        }
        // Confere, já com a dívida travada, se ela é a mesma da prévia que o usuário confirmou
        // (evita pagar duas vezes a partir de duas abas, ou um valor diferente do mostrado).
        if ($impressao_esperada !== null && !hash_equals(divida_impressao($d), $impressao_esperada)) {
            throw new DomainException('A dívida foi alterada; revise o pagamento.');
        }
        $calc = divida_calcular_pagamento($d, $modo, $valor_parcial, $qtd, hoje());
        if ($calc['total'] > $saldo) {
            throw new DomainException('Saldo insuficiente: o pagamento é de ' . moeda($calc['total']) . ' e seu saldo é ' . moeda($saldo) . '.');
        }
        $novo = $calc['novo'];
        $r = divida_resumo($d);
        if ($calc['modo'] === 'parcial') {
            $rotulo = 'parcial da parcela ' . $r['parcela_atual'] . '/' . $d['num_parcelas'];
        } elseif ($calc['parcelas_quitadas'] > 1) {
            $rotulo = 'parcelas ' . $r['parcela_atual'] . ' a ' . ($r['parcela_atual'] + $calc['parcelas_quitadas'] - 1) . '/' . $d['num_parcelas'];
        } else {
            $rotulo = 'parcela ' . $r['parcela_atual'] . '/' . $d['num_parcelas'];
        }
        $mov = db_inserir(
            "INSERT INTO movimentacoes (usuario_id, tipo, natureza, valor, valor_principal, valor_encargos, descricao, data_movimento,
                                        status, divida_id, categoria_id, efetivada_em,
                                        divida_antes_parcelas_pagas, divida_antes_pago_parcela_atual, divida_antes_vencimento, divida_antes_status)
             VALUES (?, 'pagamento', 'saida', ?, ?, ?, ?, ?, 'efetivada', ?, ?, NOW(), ?, ?, ?, ?)",
            [$uid, centavos_para_db($calc['total']), centavos_para_db($calc['principal']), centavos_para_db($calc['encargos']['total']),
             mb_substr('Pagamento ' . $rotulo . ' — ' . $d['descricao'], 0, 200), hoje(), $divida_id, $d['categoria_id'],
             (int) $d['parcelas_pagas'], $d['pago_parcela_atual'], $d['vencimento'], $d['status']]
        );
        gravar_saldo($uid, $saldo - $calc['total']);
        db_alterar(
            'UPDATE dividas SET parcelas_pagas = ?, pago_parcela_atual = ?, vencimento = ?, status = ?, liquidada_em = ' .
            ($novo['status'] === 'liquidada' ? 'NOW()' : 'NULL') . ' WHERE id = ?',
            [$novo['parcelas_pagas'], centavos_para_db($novo['pago_parcela_atual']), $novo['vencimento'], $novo['status'], $divida_id]
        );
        auditar('pagamento', ['divida_id' => $divida_id, 'mov_id' => $mov, 'valor' => centavos_para_db($calc['total'])], $uid);
        return $mov;
    });
}

// ======================================================================= estorno (RF11)

/**
 * Estorna uma movimentação efetivada (recebimento, saldo inicial ou pagamento):
 * marca a original como 'estornada', cria a movimentação compensatória e recalcula o saldo.
 * Pagamento: só o último pagamento efetivado da dívida pode ser estornado (restaura a dívida).
 */
function estornar_movimentacao(int $mov_id, string $motivo): int
{
    $motivo = trim(preg_replace('/\s+/', ' ', $motivo));
    if (mb_strlen($motivo) < 3 || mb_strlen($motivo) > 120) {
        throw new DomainException('Informe o motivo do estorno (3 a 120 caracteres).');
    }
    $uid = uid();
    return db_transacao(function () use ($uid, $mov_id, $motivo) {
        $saldo = travar_saldo($uid);
        $m = db_linha('SELECT * FROM movimentacoes WHERE id = ? AND usuario_id = ? FOR UPDATE', [$mov_id, $uid]);
        if (!$m || $m['status'] !== 'efetivada' || $m['tipo'] === 'estorno') {
            throw new DomainException('Só é possível estornar movimentações efetivadas (exceto estornos).');
        }
        $valor = db_para_centavos($m['valor']);

        if ($m['tipo'] === 'pagamento' && $m['divida_id'] === null) {
            // Gasto avulso (ex.: importado do extrato do banco): só devolve o valor ao saldo.
            $novo_saldo = $saldo + $valor;
            $natureza = 'entrada';
        } elseif ($m['tipo'] === 'pagamento') {
            $d = db_linha('SELECT * FROM dividas WHERE id = ? AND usuario_id = ? FOR UPDATE', [(int) $m['divida_id'], $uid]);
            $ultimo = (int) db_valor(
                "SELECT MAX(id) FROM movimentacoes WHERE divida_id = ? AND usuario_id = ? AND tipo = 'pagamento' AND status = 'efetivada'",
                [(int) $m['divida_id'], $uid]
            );
            if (!$d || $ultimo !== $mov_id) {
                throw new DomainException('Estorne primeiro o pagamento mais recente desta dívida.');
            }
            db_alterar(
                'UPDATE dividas SET parcelas_pagas = ?, pago_parcela_atual = ?, vencimento = ?, status = ?, liquidada_em = NULL WHERE id = ?',
                [(int) $m['divida_antes_parcelas_pagas'], $m['divida_antes_pago_parcela_atual'], $m['divida_antes_vencimento'],
                 $m['divida_antes_status'] ?: 'pendente', (int) $m['divida_id']]
            );
            $novo_saldo = $saldo + $valor;
            $natureza = 'entrada';
        } elseif ($m['natureza'] === 'saida') {
            // Saldo inicial negativo: o estorno devolve o valor ao saldo.
            $novo_saldo = $saldo + $valor;
            $natureza = 'entrada';
        } else {
            if ($valor > $saldo) {
                throw new DomainException('Estorno não permitido: o saldo ficaria negativo (' . moeda($saldo - $valor) . ').');
            }
            $novo_saldo = $saldo - $valor;
            $natureza = 'saida';
        }

        db_alterar("UPDATE movimentacoes SET status = 'estornada' WHERE id = ?", [$mov_id]);
        $estorno = db_inserir(
            "INSERT INTO movimentacoes (usuario_id, tipo, natureza, valor, valor_principal, valor_encargos, descricao, data_movimento,
                                        status, fonte_id, divida_id, categoria_id, estorno_de_id, efetivada_em)
             VALUES (?, 'estorno', ?, ?, ?, ?, ?, ?, 'efetivada', ?, ?, ?, ?, NOW())",
            [$uid, $natureza, $m['valor'], $m['valor_principal'], $m['valor_encargos'],
             mb_substr('Estorno: ' . $m['descricao'] . ' (' . $motivo . ')', 0, 200), hoje(),
             $m['fonte_id'], $m['divida_id'], $m['categoria_id'], $mov_id]
        );
        gravar_saldo($uid, $novo_saldo);
        auditar('estorno', ['mov_id' => $mov_id, 'estorno_id' => $estorno, 'motivo' => $motivo], $uid);
        return $estorno;
    });
}

// ======================================================================= consultas e extrato (RF12, RF13)

function movimentacao_obter(int $id): ?array
{
    return db_linha('SELECT * FROM movimentacoes WHERE id = ? AND usuario_id = ?', [$id, uid()]);
}

/**
 * Lista movimentações com filtros opcionais: tipo, status, de, ate, limite (padrão 50), pagina.
 */
function movimentacoes_listar(array $f = []): array
{
    $sql = 'SELECT m.*, f.nome AS fonte_nome, d.descricao AS divida_descricao, c.nome AS categoria_nome
              FROM movimentacoes m
              LEFT JOIN fontes_renda f ON f.id = m.fonte_id AND f.usuario_id = m.usuario_id
              LEFT JOIN dividas d ON d.id = m.divida_id AND d.usuario_id = m.usuario_id
              LEFT JOIN categorias c ON c.id = m.categoria_id AND c.usuario_id = m.usuario_id
             WHERE m.usuario_id = ?';
    $p = [uid()];
    if (!empty($f['tipo']) && in_array($f['tipo'], ['saldo_inicial', 'recebimento', 'pagamento', 'estorno'], true)) {
        $sql .= ' AND m.tipo = ?';
        $p[] = $f['tipo'];
    }
    if (!empty($f['status']) && in_array($f['status'], ['efetivada', 'prevista', 'cancelada', 'estornada'], true)) {
        $sql .= ' AND m.status = ?';
        $p[] = $f['status'];
    }
    if (!empty($f['de'])) {
        $sql .= ' AND m.data_movimento >= ?';
        $p[] = $f['de'];
    }
    if (!empty($f['ate'])) {
        $sql .= ' AND m.data_movimento <= ?';
        $p[] = $f['ate'];
    }
    if (isset($f['q']) && trim((string) $f['q']) !== '') {
        // Busca por texto na descrição (% e _ digitados valem como texto, não como curinga)
        $sql .= ' AND m.descricao LIKE ?';
        $p[] = '%' . addcslashes(mb_substr(trim((string) $f['q']), 0, 60), '%_\\') . '%';
    }
    $limite = max(1, min(200, (int) ($f['limite'] ?? 50)));
    $pagina = max(1, (int) ($f['pagina'] ?? 1));
    $sql .= ' ORDER BY m.data_movimento DESC, m.id DESC LIMIT ? OFFSET ?';
    $p[] = $limite;
    $p[] = ($pagina - 1) * $limite;
    return db_linhas($sql, $p);
}

/**
 * Extrato do período (RF13 / Figura 2). Considera movimentações efetivadas e estornadas
 * (o estorno aparece como lançamento compensatório). Máximo de 366 dias.
 * Retorna: de, ate, saldo_anterior, linhas (cada uma com 'saldo_apos'), entradas, saidas, saldo_final.
 */
function extrato(string $de, string $ate): array
{
    if ($de > $ate) {
        throw new DomainException('A data inicial deve ser anterior à final.');
    }
    if (dias_entre($de, $ate) > 366) {
        throw new DomainException('O período máximo do extrato é de 1 ano.');
    }
    $uid = uid();
    $qtd = (int) db_valor(
        "SELECT COUNT(*) FROM movimentacoes WHERE usuario_id = ? AND status IN ('efetivada','estornada') AND data_movimento BETWEEN ? AND ?",
        [$uid, $de, $ate]
    );
    if ($qtd > 5000) {
        throw new DomainException("O período tem $qtd movimentações; escolha um período menor (até 5.000 por extrato).");
    }
    $anterior = saldo_pelo_historico($uid, date('Y-m-d', strtotime($de . ' -1 day')));
    $linhas = db_linhas(
        "SELECT m.*, c.nome AS categoria_nome, f.nome AS fonte_nome
           FROM movimentacoes m
           LEFT JOIN categorias c ON c.id = m.categoria_id AND c.usuario_id = m.usuario_id
           LEFT JOIN fontes_renda f ON f.id = m.fonte_id AND f.usuario_id = m.usuario_id
          WHERE m.usuario_id = ? AND m.status IN ('efetivada','estornada') AND m.data_movimento BETWEEN ? AND ?
          ORDER BY m.data_movimento, m.id",
        [$uid, $de, $ate]
    );
    $saldo = $anterior;
    $entradas = 0;
    $saidas = 0;
    foreach ($linhas as &$l) {
        $v = db_para_centavos($l['valor']);
        if ($l['natureza'] === 'entrada') {
            $saldo += $v;
            $entradas += $v;
        } else {
            $saldo -= $v;
            $saidas += $v;
        }
        $l['saldo_apos'] = $saldo;
    }
    unset($l);
    return [
        'de' => $de, 'ate' => $ate, 'saldo_anterior' => $anterior, 'linhas' => $linhas,
        'entradas' => $entradas, 'saidas' => $saidas, 'saldo_final' => $saldo,
    ];
}

/** Totais do mês corrente para o painel (centavos). */
function resumo_mes(?string $mes = null): array
{
    $mes = $mes ?? date('Y-m');
    $de = $mes . '-01';
    $ate = date('Y-m-t', strtotime($de));
    $l = db_linha(
        "SELECT
            COALESCE(SUM(CASE WHEN natureza = 'entrada' AND tipo IN ('recebimento','saldo_inicial') THEN valor END), 0) AS entradas,
            COALESCE(SUM(CASE WHEN natureza = 'saida' AND tipo = 'pagamento' THEN valor END), 0) AS saidas
           FROM movimentacoes
          WHERE usuario_id = ? AND status = 'efetivada' AND data_movimento BETWEEN ? AND ?",
        [uid(), $de, $ate]
    );
    $a_pagar = db_valor(
        "SELECT COALESCE(SUM(CASE WHEN parcelas_pagas + 1 >= num_parcelas THEN valor_total - valor_parcela * (num_parcelas - 1) ELSE valor_parcela END - pago_parcela_atual), 0) FROM dividas
          WHERE usuario_id = ? AND status = 'pendente' AND vencimento <= ?",
        [uid(), $ate]
    );
    $a_receber = db_valor(
        "SELECT COALESCE(SUM(valor), 0) FROM movimentacoes WHERE usuario_id = ? AND status = 'prevista' AND data_movimento <= ?",
        [uid(), $ate]
    );
    return [
        'entradas' => db_para_centavos($l['entradas']),
        'saidas' => db_para_centavos($l['saidas']),
        'a_pagar' => db_para_centavos($a_pagar),
        'a_receber' => db_para_centavos($a_receber),
    ];
}

/** Gastos (pagamentos efetivados) por categoria no mês. */
function gastos_por_categoria(?string $mes = null): array
{
    $mes = $mes ?? date('Y-m');
    $de = $mes . '-01';
    return db_linhas(
        "SELECT COALESCE(c.nome, 'Sem categoria') AS categoria, SUM(m.valor) AS total
           FROM movimentacoes m LEFT JOIN categorias c ON c.id = m.categoria_id AND c.usuario_id = m.usuario_id
          WHERE m.usuario_id = ? AND m.tipo = 'pagamento' AND m.status = 'efetivada' AND m.data_movimento BETWEEN ? AND ?
          GROUP BY c.nome ORDER BY total DESC",
        [uid(), $de, date('Y-m-t', strtotime($de))]
    );
}

// ======================================================================= recorrência e lembretes

/**
 * Gera, de forma idempotente, os lançamentos do mês de $data:
 *  - contas recorrentes: nova dívida do mês para cada recorrência ativa;
 *  - fontes recorrentes ativas: recebimento 'prevista' no dia de recebimento.
 * $usuario_id null = todos os usuários ativos (cron). Retorna ['dividas' => n, 'recebimentos' => n].
 */
function gerar_recorrencias(?int $usuario_id = null, ?string $data = null): array
{
    $data = $data ?? hoje();
    $ano = (int) substr($data, 0, 4);
    $mes = (int) substr($data, 5, 2);
    $ref = sprintf('%04d-%02d', $ano, $mes);
    $filtro = $usuario_id === null ? '' : ' AND u.id = ?';
    $p = $usuario_id === null ? [] : [$usuario_id];
    $total_d = 0;
    $total_r = 0;

    $raizes = db_linhas(
        "SELECT d.* FROM dividas d JOIN usuarios u ON u.id = d.usuario_id
          WHERE u.status = 'ativo' AND d.recorrente = 1 AND d.recorrencia_ativa = 1 AND d.id = d.recorrencia_id
            AND d.referencia < ?" . $filtro,
        array_merge([$ref], $p)
    );
    foreach ($raizes as $r) {
        $stmt = db_executar(
            "INSERT IGNORE INTO dividas (usuario_id, categoria_id, descricao, credor, valor_total, num_parcelas, valor_parcela,
                                         dia_vencimento, vencimento, multa_pct, juros_mes_pct, recorrente, recorrencia_ativa,
                                         recorrencia_id, referencia)
             SELECT usuario_id, categoria_id, descricao, credor, valor_total, 1, valor_total,
                    dia_vencimento, ?, multa_pct, juros_mes_pct, 1, 0, id, ?
               FROM dividas
              WHERE id = ? AND recorrencia_ativa = 1 AND recorrente = 1 AND referencia < ?",
            [data_no_mes($ano, $mes, (int) $r['dia_vencimento']), $ref, (int) $r['id'], $ref]
        );
        $total_d += mysqli_stmt_affected_rows($stmt) > 0 ? 1 : 0;
        mysqli_stmt_close($stmt);
    }

    $fontes = db_linhas(
        "SELECT f.* FROM fontes_renda f JOIN usuarios u ON u.id = f.usuario_id
          WHERE u.status = 'ativo' AND u.onboarding_concluido = 1 AND f.status = 'ativa' AND f.recorrente = 1
            AND f.dia_recebimento IS NOT NULL AND f.valor_previsto > 0" . $filtro,
        $p
    );
    foreach ($fontes as $f) {
        $quando = data_no_mes($ano, $mes, (int) $f['dia_recebimento']);
        if ($quando < substr($f['criado_em'], 0, 10)) {
            continue; // não gera para antes do cadastro da fonte
        }
        $stmt = db_executar(
            "INSERT IGNORE INTO movimentacoes (usuario_id, tipo, natureza, valor, valor_principal, descricao, data_movimento, status, fonte_id, referencia)
             SELECT usuario_id, 'recebimento', 'entrada', valor_previsto, valor_previsto, ?, ?, 'prevista', id, ?
               FROM fontes_renda
              WHERE id = ? AND status = 'ativa' AND recorrente = 1 AND valor_previsto > 0",
            [mb_substr($f['nome'] . ' — ' . $ref, 0, 200), $quando, $ref, (int) $f['id']]
        );
        $total_r += mysqli_stmt_affected_rows($stmt) > 0 ? 1 : 0;
        mysqli_stmt_close($stmt);
    }
    return ['dividas' => $total_d, 'recebimentos' => $total_r];
}

/**
 * Alertas para o painel e para o e-mail de lembrete.
 * Cada item: tipo (erro|aviso|info), mensagem, link.
 */
function alertas_usuario(int $usuario_id, ?string $data = null): array
{
    $data = $data ?? hoje();
    $alertas = [];
    $dividas = db_linhas(
        "SELECT * FROM dividas
          WHERE usuario_id = ? AND status = 'pendente' AND vencimento <= ? ORDER BY vencimento LIMIT 20",
        [$usuario_id, date('Y-m-d', strtotime($data . ' +3 days'))]
    );
    foreach ($dividas as $d) {
        $dias = dias_entre($data, $d['vencimento']);
        $valor = moeda(divida_resumo($d, $data)['restante_parcela']);
        if ($dias < 0) {
            $alertas[] = ['tipo' => 'erro', 'mensagem' => "Atrasada há " . (-$dias) . " dia(s): {$d['descricao']} ($valor)", 'link' => 'divida_pagar.php?id=' . $d['id']];
        } elseif ($dias === 0) {
            $alertas[] = ['tipo' => 'aviso', 'mensagem' => "Vence hoje: {$d['descricao']} ($valor)", 'link' => 'divida_pagar.php?id=' . $d['id']];
        } else {
            $alertas[] = ['tipo' => 'info', 'mensagem' => "Vence em $dias dia(s): {$d['descricao']} ($valor)", 'link' => 'divida_pagar.php?id=' . $d['id']];
        }
    }
    $previstos = db_linhas(
        "SELECT id, descricao, valor, data_movimento FROM movimentacoes
          WHERE usuario_id = ? AND status = 'prevista' AND data_movimento <= ? ORDER BY data_movimento LIMIT 10",
        [$usuario_id, $data]
    );
    foreach ($previstos as $m) {
        $alertas[] = ['tipo' => 'info', 'mensagem' => 'Recebimento previsto aguardando confirmação: ' . $m['descricao'] . ' (' . moeda($m['valor']) . ')', 'link' => 'recebimentos.php?status=prevista'];
    }
    // Metas de economia: reserva maior que o saldo e metas alcançadas
    $reservado = metas_reservado($usuario_id);
    if ($reservado > 0) {
        $saldo_u = db_para_centavos(db_valor('SELECT saldo FROM usuarios WHERE id = ?', [$usuario_id]));
        if ($saldo_u < $reservado) {
            $alertas[] = ['tipo' => 'aviso', 'mensagem' => 'O saldo (' . moeda($saldo_u) . ') está abaixo do que você reservou nas metas (' . moeda($reservado) . ').', 'link' => 'metas.php'];
        }
    }
    foreach (metas_listar('ativa', $usuario_id) as $m) {
        if ($m['alcancada']) {
            $alertas[] = ['tipo' => 'info', 'mensagem' => "Meta alcançada: {$m['nome']} (" . moeda($m['alvo']) . '). Conclua quando for usar o dinheiro.', 'link' => 'metas.php#meta-' . $m['id']];
        }
    }
    // Orçamento por categoria: aviso a partir de 80% do limite, erro quando passa de 100%
    foreach (orcamento_mes($usuario_id, substr($data, 0, 7)) as $o) {
        if ($o['pct'] >= 100) {
            $alertas[] = ['tipo' => 'erro', 'mensagem' => "Orçamento de {$o['nome']} estourado: " . moeda($o['comprometido']) . ' de ' . moeda($o['limite']) . " ({$o['pct']}%)", 'link' => 'categorias.php'];
        } elseif ($o['pct'] >= 80) {
            $alertas[] = ['tipo' => 'aviso', 'mensagem' => "Orçamento de {$o['nome']} perto do limite: " . moeda($o['comprometido']) . ' de ' . moeda($o['limite']) . " ({$o['pct']}%)", 'link' => 'categorias.php'];
        }
    }
    return $alertas;
}

// ======================================================================= simulador de quitação

/**
 * Simula a quitação (não grava nada).
 * $dividas: lista de ['id','descricao','saldo' (centavos),'parcela' (centavos, pagamento mínimo/mês),'taxa_bp' (juros ao mês em pontos-base)]
 * $extra: valor extra mensal (centavos). $estrategia: 'bola_de_neve' (menor saldo primeiro) | 'avalanche' (maior juros primeiro).
 * Retorna: meses, juros_total, total_pago, ordem (lista de [id, descricao, mes_quitacao]), concluiu (bool; false se passar de 600 meses).
 */
function simular_quitacao(array $dividas, int $extra, string $estrategia): array
{
    $itens = [];
    foreach ($dividas as $d) {
        if ((int) $d['saldo'] > 0) {
            $itens[] = [
                'id' => $d['id'], 'descricao' => $d['descricao'], 'saldo' => (int) $d['saldo'],
                'parcela' => max(1, (int) $d['parcela']), 'taxa_bp' => max(0, (int) $d['taxa_bp']),
            ];
        }
    }
    usort($itens, function ($a, $b) use ($estrategia) {
        if ($estrategia === 'avalanche') {
            return [$b['taxa_bp'], $a['saldo']] <=> [$a['taxa_bp'], $b['saldo']];
        }
        return [$a['saldo'], $b['taxa_bp']] <=> [$b['saldo'], $a['taxa_bp']];
    });
    $orcamento = $extra;
    foreach ($itens as $i) {
        $orcamento += $i['parcela'];
    }
    $mes = 0;
    $juros_total = 0;
    $pago_total = 0;
    $ordem = [];
    $estourou = false;
    while ($itens && $mes < 600) {
        $mes++;
        foreach ($itens as &$i) {
            $j = intdiv($i['saldo'] * $i['taxa_bp'] + 5000, 10000);
            $i['saldo'] += $j;
            $juros_total += $j;
            if ($i['saldo'] > 100000000000000) { // juros maiores que o pagamento: nunca quita
                $estourou = true;
            }
        }
        unset($i);
        if ($estourou) {
            break;
        }
        $disponivel = $orcamento;
        foreach ($itens as &$i) { // mínimos
            $pg = min($i['parcela'], $i['saldo'], $disponivel);
            $i['saldo'] -= $pg;
            $disponivel -= $pg;
            $pago_total += $pg;
        }
        unset($i);
        foreach ($itens as &$i) { // sobra vai para a prioridade (ordem da estratégia)
            if ($disponivel <= 0) {
                break;
            }
            $pg = min($i['saldo'], $disponivel);
            $i['saldo'] -= $pg;
            $disponivel -= $pg;
            $pago_total += $pg;
        }
        unset($i);
        $restantes = [];
        foreach ($itens as $i) {
            if ($i['saldo'] <= 0) {
                $ordem[] = ['id' => $i['id'], 'descricao' => $i['descricao'], 'mes' => $mes];
            } else {
                $restantes[] = $i;
            }
        }
        $itens = $restantes;
    }
    return [
        'meses' => $mes, 'juros_total' => $juros_total, 'total_pago' => $pago_total,
        'ordem' => $ordem, 'concluiu' => !$itens,
    ];
}
