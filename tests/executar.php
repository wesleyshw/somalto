<?php
/**
 * Testes automatizados do Somalto (PHP CLI puro, sem dependências).
 * Uso: php tests/executar.php [filtro]
 * Cria do zero o banco descartável "somalto_teste" (nunca toca no banco principal).
 */

if (PHP_SAPI !== 'cli') {
    exit;
}
putenv('SOMALTO_DB_NOME=somalto_teste');
putenv('SOMALTO_MAIL_MODO=arquivo');
putenv('SOMALTO_ADMIN_EMAILS=admin-teste@teste.local, outro-admin@teste.local');
putenv('SOMALTO_PROXY_CONFIAVEL=10.0.0.0/8, 192.0.2.10, 2400:cb00::/32');
require __DIR__ . '/../includes/bootstrap.php';
$_SESSION = [];

// Banco de teste limpo
$adm = mysqli_connect(config('DB_HOST'), getenv('SOMALTO_ADMIN_USUARIO') ?: config('DB_USUARIO'),
    getenv('SOMALTO_ADMIN_SENHA') !== false ? getenv('SOMALTO_ADMIN_SENHA') : config('DB_SENHA'), '', (int) config('DB_PORTA'));
mysqli_query($adm, 'DROP DATABASE IF EXISTS somalto_teste');
passthru(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/../database/instalar.php') . ' --banco=somalto_teste > /dev/null', $rc);
if ($rc !== 0) {
    fwrite(STDERR, "Falha ao instalar o banco de teste.\n");
    exit(1);
}

$GLOBALS['resultados'] = ['ok' => 0, 'falhas' => []];

function verificar(bool $condicao, string $descricao): void
{
    if ($condicao) {
        $GLOBALS['resultados']['ok']++;
    } else {
        $GLOBALS['resultados']['falhas'][] = $GLOBALS['teste_atual'] . ' :: ' . $descricao;
    }
}

function igual($esperado, $obtido, string $descricao): void
{
    verificar($esperado === $obtido, $descricao . ' (esperado ' . var_export($esperado, true) . ', obtido ' . var_export($obtido, true) . ')');
}

/** Espera DomainException contendo $trecho. */
function espera_erro(callable $f, string $trecho, string $descricao): void
{
    try {
        $f();
        verificar(false, $descricao . ' (não lançou erro)');
    } catch (DomainException $e) {
        verificar(str_contains($e->getMessage(), $trecho), $descricao . ' (mensagem: ' . $e->getMessage() . ')');
    }
}

/** Cria usuário fictício e "loga" (sessão simulada). Retorna o id. */
function novo_usuario(string $apelido, int $saldo_inicial = 0): int
{
    static $n = 0;
    $n++;
    $id = cadastrar_usuario('Teste ' . $apelido, "teste-$apelido-$n@teste.local", 'Cofre2026segura');
    logar_como($id);
    if ($saldo_inicial > 0) {
        onboarding_concluir($saldo_inicial, null);
    }
    return $id;
}

function logar_como(int $id): void
{
    $v = (int) db_valor('SELECT versao_sessao FROM usuarios WHERE id = ?', [$id]);
    $_SESSION = ['usuario_id' => $id, 'versao_sessao' => $v];
    usuario_atual(true);
}

$filtro = $argv[1] ?? '';
foreach (glob(__DIR__ . '/teste_*.php') as $arquivo) {
    if ($filtro !== '' && !str_contains(basename($arquivo), $filtro)) {
        continue;
    }
    $GLOBALS['teste_atual'] = basename($arquivo, '.php');
    try {
        require $arquivo;
    } catch (Throwable $e) {
        $GLOBALS['resultados']['falhas'][] = $GLOBALS['teste_atual'] . ' :: exceção ' . get_class($e) . ': ' . $e->getMessage() . ' @' . basename($e->getFile()) . ':' . $e->getLine();
    }
}

$r = $GLOBALS['resultados'];
echo "Verificações OK: {$r['ok']}\n";
if ($r['falhas']) {
    echo 'FALHAS (' . count($r['falhas']) . "):\n - " . implode("\n - ", $r['falhas']) . "\n";
    exit(1);
}
echo "Todos os testes passaram.\n";
