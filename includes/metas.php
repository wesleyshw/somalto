<?php
/**
 * Metas de economia (evolução do projeto). Ex.: "juntar R$ 2.000 até março".
 *
 * Regras:
 * - O dinheiro guardado numa meta fica RESERVADO dentro do saldo: não sai do saldo, mas deixa de estar livre.
 *   Só dá para guardar até o saldo livre (saldo − total reservado nas metas ativas).
 * - Retirar devolve à parte livre (até o que a meta tem). Concluir ou cancelar libera toda a reserva da meta.
 * - Nada é apagado (RNF02): guardar e retirar viram linhas de metas_movimentos; a meta muda de status.
 * Valores em centavos (int) na interface das funções.
 */

const META_NOME_MAX = 80;

function validar_nome_meta(string $nome): string
{
    $nome = trim(preg_replace('/\s+/u', ' ', $nome));
    if (mb_strlen($nome) < 2 || mb_strlen($nome) > META_NOME_MAX) {
        throw new DomainException('O nome da meta deve ter de 2 a ' . META_NOME_MAX . ' caracteres.');
    }
    return $nome;
}

/** Data-alvo opcional (AAAA-MM-DD); vazia = sem prazo. Não pode estar no passado. */
function validar_data_meta(string $texto): ?string
{
    if (trim($texto) === '') {
        return null;
    }
    $d = validar_data($texto);
    if ($d === null) {
        throw new DomainException('Informe uma data válida para a meta (ou deixe em branco).');
    }
    if ($d < hoje()) {
        throw new DomainException('A data da meta não pode estar no passado.');
    }
    return $d;
}

/** Total guardado (centavos) nas metas ATIVAS do usuário: a parte reservada do saldo. */
function metas_reservado(?int $usuario_id = null): int
{
    return db_para_centavos(db_valor(
        "SELECT COALESCE(SUM(CASE mm.tipo WHEN 'guardar' THEN mm.valor ELSE -mm.valor END), 0)
           FROM metas_movimentos mm JOIN metas m ON m.id = mm.meta_id AND m.usuario_id = mm.usuario_id
          WHERE mm.usuario_id = ? AND m.status = 'ativa'",
        [$usuario_id ?? uid()]
    ));
}

/** Meses para guardar até a data-alvo, contando o mês atual (nov/2026 → mar/2027 = 5). Mínimo 1. */
function meta_meses_restantes(string $data_alvo, ?string $hoje = null): int
{
    $hoje = $hoje ?? hoje();
    $meses = ((int) substr($data_alvo, 0, 4) - (int) substr($hoje, 0, 4)) * 12
        + (int) substr($data_alvo, 5, 2) - (int) substr($hoje, 5, 2) + 1;
    return max(1, $meses);
}

/** Completa uma linha de metas com guardado, falta, pct e a sugestão por mês (centavos). */
function meta_enriquecer(array $m): array
{
    $alvo = db_para_centavos($m['valor_alvo']);
    $guardado = db_para_centavos($m['guardado']);
    $falta = max(0, $alvo - $guardado);
    $prazo_passou = $m['data_alvo'] !== null && $m['data_alvo'] < hoje();
    $m['id'] = (int) $m['id'];
    $m['alvo'] = $alvo;
    $m['guardado'] = $guardado;
    $m['falta'] = $falta;
    $m['pct'] = $alvo > 0 ? (int) min(100, floor($guardado * 100 / $alvo)) : 0;
    $m['alcancada'] = $falta === 0;
    $m['prazo_passou'] = $prazo_passou && $falta > 0;
    $m['meses'] = $m['data_alvo'] !== null && !$prazo_passou ? meta_meses_restantes($m['data_alvo']) : null;
    $m['por_mes'] = $m['meses'] !== null && $falta > 0 ? (int) ceil($falta / $m['meses']) : null;
    return $m;
}

const META_SELECT = "SELECT m.id, m.nome, m.valor_alvo, m.data_alvo, m.status, m.encerrada_em, m.criado_em,
        COALESCE((SELECT SUM(CASE mm.tipo WHEN 'guardar' THEN mm.valor ELSE -mm.valor END)
                    FROM metas_movimentos mm WHERE mm.meta_id = m.id AND mm.usuario_id = m.usuario_id), 0) AS guardado
   FROM metas m";

/** Metas do usuário logado. $status: 'ativa' ou null (todas). Ativas primeiro, pela data-alvo. */
function metas_listar(?string $status = 'ativa', ?int $usuario_id = null): array
{
    $sql = META_SELECT . ' WHERE m.usuario_id = ?' . ($status ? ' AND m.status = ?' : '')
        . " ORDER BY m.status = 'ativa' DESC, m.data_alvo IS NULL, m.data_alvo, m.id";
    $p = [$usuario_id ?? uid()];
    if ($status) {
        $p[] = $status;
    }
    return array_map('meta_enriquecer', db_linhas($sql, $p));
}

function meta_obter(int $id): ?array
{
    $m = db_linha(META_SELECT . ' WHERE m.id = ? AND m.usuario_id = ?', [$id, uid()]);
    return $m ? meta_enriquecer($m) : null;
}

/** Meta ativa do usuário, travada para a transação; senão erro. */
function meta_ativa_travada(int $id): array
{
    $m = db_linha('SELECT id, nome, status FROM metas WHERE id = ? AND usuario_id = ? FOR UPDATE', [$id, uid()]);
    if (!$m) {
        throw new DomainException('Meta não encontrada.');
    }
    if ($m['status'] !== 'ativa') {
        throw new DomainException('Esta meta já foi encerrada.');
    }
    return $m;
}

function meta_criar(string $nome, string $alvo_txt, string $data_txt): int
{
    $nome = validar_nome_meta($nome);
    $alvo = validar_valor($alvo_txt, 'quanto quer juntar');
    $data = validar_data_meta($data_txt);
    if ((int) db_valor("SELECT COUNT(*) FROM metas WHERE usuario_id = ? AND status = 'ativa'", [uid()]) >= 20) {
        throw new DomainException('Você já tem 20 metas ativas. Conclua ou cancele alguma antes de criar outra.');
    }
    $id = db_inserir('INSERT INTO metas (usuario_id, nome, valor_alvo, data_alvo) VALUES (?, ?, ?, ?)',
        [uid(), $nome, centavos_para_db($alvo), $data]);
    auditar('meta_criada', ['meta_id' => $id, 'alvo' => centavos_para_db($alvo)]);
    return $id;
}

function meta_editar(int $id, string $nome, string $alvo_txt, string $data_txt): void
{
    $nome = validar_nome_meta($nome);
    $alvo = validar_valor($alvo_txt, 'quanto quer juntar');
    $data = validar_data_meta($data_txt);
    db_transacao(function () use ($id, $nome, $alvo, $data) {
        meta_ativa_travada($id);
        db_alterar('UPDATE metas SET nome = ?, valor_alvo = ?, data_alvo = ? WHERE id = ? AND usuario_id = ?',
            [$nome, centavos_para_db($alvo), $data, $id, uid()]);
    });
    auditar('meta_editada', ['meta_id' => $id]);
}

/** Guarda dinheiro na meta (reserva parte do saldo livre). */
function meta_guardar(int $id, string $valor_txt): int
{
    $valor = validar_valor($valor_txt, 'o valor a guardar');
    db_transacao(function () use ($id, $valor) {
        // Trava o usuário: dois "guardar" ao mesmo tempo não reservam o mesmo dinheiro livre duas vezes.
        $saldo = db_para_centavos(db_valor('SELECT saldo FROM usuarios WHERE id = ? FOR UPDATE', [uid()]));
        meta_ativa_travada($id);
        $livre = $saldo - metas_reservado();
        if ($valor > $livre) {
            throw new DomainException('Saldo livre insuficiente: você tem ' . moeda(max(0, $livre))
                . ' fora das metas. Registre o dinheiro que entrou antes de guardar.');
        }
        db_inserir("INSERT INTO metas_movimentos (usuario_id, meta_id, tipo, valor, data) VALUES (?, ?, 'guardar', ?, ?)",
            [uid(), $id, centavos_para_db($valor), hoje()]);
    });
    auditar('meta_guardar', ['meta_id' => $id, 'valor' => centavos_para_db($valor)]);
    return $valor;
}

/** Retira dinheiro da meta (volta a ficar livre no saldo). */
function meta_retirar(int $id, string $valor_txt): int
{
    $valor = validar_valor($valor_txt, 'o valor a retirar');
    db_transacao(function () use ($id, $valor) {
        meta_ativa_travada($id);
        $guardado = db_para_centavos(db_valor(
            "SELECT COALESCE(SUM(CASE tipo WHEN 'guardar' THEN valor ELSE -valor END), 0) FROM metas_movimentos WHERE meta_id = ? AND usuario_id = ?",
            [$id, uid()]
        ));
        if ($valor > $guardado) {
            throw new DomainException('A meta só tem ' . moeda($guardado) . ' guardados.');
        }
        db_inserir("INSERT INTO metas_movimentos (usuario_id, meta_id, tipo, valor, data) VALUES (?, ?, 'retirar', ?, ?)",
            [uid(), $id, centavos_para_db($valor), hoje()]);
    });
    auditar('meta_retirar', ['meta_id' => $id, 'valor' => centavos_para_db($valor)]);
    return $valor;
}

/** Conclui (alcançou e vai usar o dinheiro) ou cancela a meta. Nos dois casos a reserva é liberada. */
function meta_encerrar(int $id, bool $concluir): void
{
    db_transacao(function () use ($id, $concluir) {
        meta_ativa_travada($id);
        db_alterar('UPDATE metas SET status = ?, encerrada_em = NOW() WHERE id = ? AND usuario_id = ?',
            [$concluir ? 'concluida' : 'cancelada', $id, uid()]);
    });
    auditar($concluir ? 'meta_concluida' : 'meta_cancelada', ['meta_id' => $id]);
}

/** Histórico de guardar/retirar de uma meta do usuário (mais recentes primeiro). */
function meta_historico(int $id, int $limite = 50): array
{
    return db_linhas('SELECT tipo, valor, data FROM metas_movimentos WHERE meta_id = ? AND usuario_id = ? ORDER BY data DESC, id DESC LIMIT ' . max(1, min(200, $limite)),
        [$id, uid()]);
}
