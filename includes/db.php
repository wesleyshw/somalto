<?php
/**
 * Acesso ao banco (mysqli em estilo procedural, sempre com prepared statements).
 *
 * Tipos dos parâmetros: int => i, float => d, demais (string, null) => s.
 * Valores monetários trafegam como string "1234.56" (veja centavos_para_db()).
 */

function db(): mysqli
{
    static $conexao = null;
    if ($conexao === null) {
        mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
        $conexao = mysqli_init();
        mysqli_real_connect(
            $conexao,
            config('DB_HOST'),
            config('DB_USUARIO'),
            config('DB_SENHA'),
            config('DB_NOME'),
            (int) config('DB_PORTA')
        );
        mysqli_set_charset($conexao, 'utf8mb4');
        $offset = (new DateTime('now', new DateTimeZone(config('APP_FUSO'))))->format('P');
        db_executar("SET time_zone = ?, sql_mode = 'STRICT_TRANS_TABLES,NO_ZERO_DATE,NO_ZERO_IN_DATE,ERROR_FOR_DIVISION_BY_ZERO'", [$offset]);
    }
    return $conexao;
}

function db_tipos(array $params): string
{
    $tipos = '';
    foreach ($params as $p) {
        if (is_int($p) || is_bool($p)) {
            $tipos .= 'i';
        } elseif (is_float($p)) {
            $tipos .= 'd';
        } else {
            $tipos .= 's';
        }
    }
    return $tipos;
}

/** Prepara e executa. Retorna o statement (já executado). */
function db_executar(string $sql, array $params = []): mysqli_stmt
{
    $stmt = mysqli_prepare(db(), $sql);
    if ($params) {
        $valores = [];
        foreach ($params as $p) {
            $valores[] = is_bool($p) ? (int) $p : $p;
        }
        mysqli_stmt_bind_param($stmt, db_tipos($valores), ...$valores);
    }
    mysqli_stmt_execute($stmt);
    return $stmt;
}

/** Todas as linhas como arrays associativos. */
function db_linhas(string $sql, array $params = []): array
{
    $stmt = db_executar($sql, $params);
    $res = mysqli_stmt_get_result($stmt);
    $linhas = $res ? mysqli_fetch_all($res, MYSQLI_ASSOC) : [];
    mysqli_stmt_close($stmt);
    return $linhas;
}

/** Primeira linha ou null. */
function db_linha(string $sql, array $params = []): ?array
{
    $linhas = db_linhas($sql, $params);
    return $linhas[0] ?? null;
}

/** Primeiro campo da primeira linha ou null. */
function db_valor(string $sql, array $params = [])
{
    $linha = db_linha($sql, $params);
    return $linha === null ? null : reset($linha);
}

/** INSERT: retorna o id gerado. */
function db_inserir(string $sql, array $params = []): int
{
    $stmt = db_executar($sql, $params);
    $id = (int) mysqli_stmt_insert_id($stmt);
    mysqli_stmt_close($stmt);
    return $id;
}

/** UPDATE: retorna as linhas afetadas. */
function db_alterar(string $sql, array $params = []): int
{
    $stmt = db_executar($sql, $params);
    $n = (int) mysqli_stmt_affected_rows($stmt);
    mysqli_stmt_close($stmt);
    return $n;
}

/**
 * Executa $funcao dentro de uma transação. Commit se terminar, rollback se lançar exceção.
 * Retorna o valor de $funcao.
 */
function db_transacao(callable $funcao)
{
    // Transações aninhadas participam da externa (o MySQL não aninha BEGIN).
    static $nivel = 0;
    if ($nivel > 0) {
        $nivel++;
        try {
            return $funcao();
        } finally {
            $nivel--;
        }
    }
    $c = db();
    for ($tentativa = 1; ; $tentativa++) {
        $nivel = 1;
        mysqli_begin_transaction($c);
        try {
            $resultado = $funcao();
            mysqli_commit($c);
            return $resultado;
        } catch (mysqli_sql_exception $erro) {
            mysqli_rollback($c);
            // 1213 = deadlock, 1205 = espera de trava esgotada: o InnoDB desfez tudo; tenta de novo.
            if (in_array($erro->getCode(), [1213, 1205], true) && $tentativa < 3) {
                usleep(random_int(20000, 120000));
                continue;
            }
            throw $erro;
        } catch (Throwable $erro) {
            mysqli_rollback($c);
            throw $erro;
        } finally {
            $nivel = 0;
        }
    }
}

/**
 * Percorre o resultado linha a linha SEM carregar tudo na memória (consulta sem buffer:
 * bind_result + fetch). Chama $fn(array $linha) para cada linha e devolve a quantidade.
 * Enquanto percorre, não faça outras consultas na mesma conexão.
 */
function db_percorrer(string $sql, array $params, callable $fn): int
{
    $stmt = db_executar($sql, $params);
    $meta = mysqli_stmt_result_metadata($stmt);
    $linha = [];
    $refs = [];
    foreach (mysqli_fetch_fields($meta) as $campo) {
        $linha[$campo->name] = null;
        $refs[] = &$linha[$campo->name];
    }
    mysqli_free_result($meta);
    mysqli_stmt_bind_result($stmt, ...$refs);
    $n = 0;
    try {
        while (mysqli_stmt_fetch($stmt)) {
            $copia = [];
            foreach ($linha as $k => $v) {
                $copia[$k] = $v; // copia valores (as referências seriam sobrescritas na próxima linha)
            }
            $fn($copia);
            $n++;
        }
    } finally {
        mysqli_stmt_close($stmt);
    }
    return $n;
}
