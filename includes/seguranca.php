<?php
/**
 * Sessão, cabeçalhos HTTP, CSRF e limite de tentativas.
 */

// ---------------------------------------------------------------- cabeçalhos

function enviar_cabecalhos_seguranca(): void
{
    if (headers_sent()) {
        return;
    }
    header_remove('X-Powered-By');
    header("Content-Security-Policy: default-src 'self'; script-src 'self'; style-src 'self'; img-src 'self' data:; font-src 'self'; connect-src 'self'; form-action 'self'; frame-ancestors 'none'; base-uri 'self'; object-src 'none'");
    header('X-Frame-Options: DENY');
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: same-origin');
    header('Permissions-Policy: camera=(), microphone=(), geolocation=(), payment=()');
    header('Cross-Origin-Opener-Policy: same-origin');
    header('Cache-Control: no-store, private');
    if (conexao_https()) {
        header('Strict-Transport-Security: max-age=31536000; includeSubDomains');
    }
}

function conexao_https(): bool
{
    if (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') {
        return true;
    }
    return ip_e_proxy_confiavel((string) ($_SERVER['REMOTE_ADDR'] ?? ''))
        && strtolower((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https';
}

// ---------------------------------------------------------------- sessão

function iniciar_sessao(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    ini_set('session.use_trans_sid', '0');
    ini_set('session.sid_length', '48');
    ini_set('session.sid_bits_per_character', '6');
    ini_set('session.gc_maxlifetime', config('SESSAO_MAXIMA'));
    session_name(conexao_https() ? '__Host-somalto' : 'somalto');
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'secure'   => conexao_https(),
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();

    $agora = time();
    if (isset($_SESSION['usuario_id'])) {
        $inativo = $agora - (int) ($_SESSION['ultimo_acesso'] ?? 0) > (int) config('SESSAO_INATIVIDADE');
        $vencida = $agora - (int) ($_SESSION['inicio'] ?? 0) > (int) config('SESSAO_MAXIMA');
        if ($inativo || $vencida) {
            encerrar_sessao();
            session_start();
            flash('aviso', 'Sua sessão expirou. Entre novamente.');
            return;
        }
    }
    $_SESSION['ultimo_acesso'] = $agora;
}

/** Destrói a sessão atual e o cookie. */
function encerrar_sessao(): void
{
    $_SESSION = [];
    if (session_status() === PHP_SESSION_ACTIVE) {
        $p = session_get_cookie_params();
        setcookie(session_name(), '', [
            'expires' => time() - 42000, 'path' => $p['path'], 'secure' => $p['secure'],
            'httponly' => $p['httponly'], 'samesite' => $p['samesite'] ?? 'Lax',
        ]);
        session_destroy();
    }
}

// ---------------------------------------------------------------- CSRF

function csrf_token(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

/** Campo oculto para colocar em TODO <form method="post">. */
function csrf_campo(): string
{
    return '<input type="hidden" name="csrf" value="' . e(csrf_token()) . '">';
}

/** Chamado pelo bootstrap em toda requisição POST. */
function csrf_verificar(): void
{
    $enviado = $_POST['csrf'] ?? '';
    $esperado = $_SESSION['csrf'] ?? '';
    if (!is_string($enviado) || $esperado === '' || !hash_equals($esperado, $enviado)) {
        http_response_code(400);
        auditar('csrf_recusado', ['pagina' => basename((string) ($_SERVER['SCRIPT_NAME'] ?? ''))]);
        exit('Requisição inválida ou expirada. Volte, recarregue a página e tente novamente.');
    }
}

// ---------------------------------------------------------------- limite de tentativas

function limite_chave(string $texto): string
{
    return hash('sha256', $texto);
}

/** true se a chave estiver bloqueada agora. */
function limite_bloqueado(string $texto): bool
{
    $ate = db_valor('SELECT bloqueado_ate FROM limites WHERE chave = ?', [limite_chave($texto)]);
    return $ate !== null && strtotime($ate) > time();
}

/**
 * Conta uma ocorrência de forma atômica (um único comando SQL: sem corrida nem deadlock) e
 * devolve a contagem na janela atual. Ao atingir $max dentro de $janela segundos, bloqueia
 * por $bloqueio segundos.
 */
function limite_incrementar(string $texto, int $max, int $janela, int $bloqueio): int
{
    $agora = date('Y-m-d H:i:s');
    $inicio_valido = date('Y-m-d H:i:s', time() - $janela);
    $ate = date('Y-m-d H:i:s', time() + $bloqueio);
    // As atribuições do ON DUPLICATE KEY UPDATE são avaliadas da esquerda para a direita.
    $stmt = db_executar(
        'INSERT INTO limites (chave, contagem, janela_inicio, bloqueado_ate) VALUES (?, 1, ?, IF(1 >= ?, ?, NULL))
         ON DUPLICATE KEY UPDATE
            contagem      = LAST_INSERT_ID(IF(janela_inicio < ?, 1, contagem + 1)),
            janela_inicio = IF(janela_inicio < ?, ?, janela_inicio),
            bloqueado_ate = IF(contagem >= ?, ?, bloqueado_ate)',
        [limite_chave($texto), $agora, $max, $ate, $inicio_valido, $inicio_valido, $agora, $max, $ate]
    );
    $n = (int) mysqli_stmt_insert_id($stmt);
    mysqli_stmt_close($stmt);
    return max(1, $n);
}

/** Conta uma ocorrência; true se a chave ficou (ou já estava) bloqueada. */
function limite_registrar(string $texto, int $max, int $janela, int $bloqueio): bool
{
    return limite_incrementar($texto, $max, $janela, $bloqueio) >= $max || limite_bloqueado($texto);
}

/** IP para limites: IPv4 inteiro; IPv6 agrupado pelo prefixo /64 (um cliente costuma controlar o /64 inteiro). */
function ip_para_limite(string $ip): string
{
    $bin = @inet_pton($ip);
    if ($bin !== false && strlen($bin) === 16) {
        return bin2hex(substr($bin, 0, 8)) . '::/64';
    }
    return $ip;
}

/** Zera o contador (ex.: após login bem-sucedido). */
function limite_zerar(string $texto): void
{
    db_alterar('UPDATE limites SET contagem = 0, bloqueado_ate = NULL WHERE chave = ?', [limite_chave($texto)]);
}
