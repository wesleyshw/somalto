<?php
/**
 * Instala/atualiza o banco do Somalto (idempotente). Uso (linha de comando):
 *   php database/instalar.php            -> usa DB_* da configuração
 *   php database/instalar.php --banco=x  -> instala em outro banco (ex.: testes)
 * Em produção rode com um usuário administrador do MariaDB (cria triggers);
 * a aplicação usa outro usuário, com privilégios mínimos (veja docs/DEPLOY.md).
 * Variáveis opcionais: SOMALTO_ADMIN_USUARIO (a senha é pedida sem eco) e SOMALTO_ADMIN_SENHA
 * (evite: fica visível no ps/histórico; use só em automação com ambiente protegido).
 * Hospedagem sem terminal: public/_instalar.php inclui este arquivo (INSTALAR_WEB). Erros viram exceção.
 */

if (PHP_SAPI !== 'cli' && !defined('INSTALAR_WEB')) {
    http_response_code(404);
    exit;
}
require_once __DIR__ . '/../config/config.php';
if (PHP_SAPI === 'cli') {
    set_exception_handler(function (Throwable $e) {
        fwrite(STDERR, $e->getMessage() . "\n");
        exit(1);
    });
}

$banco = config('DB_NOME');
foreach ($argv ?? [] as $arg) {
    if (str_starts_with($arg, '--banco=')) {
        $banco = substr($arg, 8);
    }
}
if (!preg_match('/^[A-Za-z0-9_]{1,64}$/', $banco)) {
    throw new RuntimeException('Nome de banco inválido.');
}

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
$usuario = getenv('SOMALTO_ADMIN_USUARIO') ?: config('DB_USUARIO');
$senha = getenv('SOMALTO_ADMIN_SENHA') !== false ? getenv('SOMALTO_ADMIN_SENHA') : config('DB_SENHA');
if (getenv('SOMALTO_ADMIN_USUARIO') !== false && getenv('SOMALTO_ADMIN_SENHA') === false) {
    // Pede a senha sem eco (não fica no histórico do shell nem visível no ps).
    fwrite(STDOUT, "Senha do usuário administrador do MariaDB (" . $usuario . "): ");
    if (function_exists('posix_isatty') ? posix_isatty(STDIN) : true) {
        shell_exec('stty -echo 2>/dev/null');
    }
    $senha = rtrim((string) fgets(STDIN), "\r\n");
    shell_exec('stty echo 2>/dev/null');
    fwrite(STDOUT, "\n");
}
$c = mysqli_connect(config('DB_HOST'), $usuario, $senha, '', (int) config('DB_PORTA'));
mysqli_set_charset($c, 'utf8mb4');

try {
    mysqli_query($c, "CREATE DATABASE IF NOT EXISTS `$banco` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
} catch (mysqli_sql_exception $e) {
    // Hospedagem compartilhada: o banco é criado pelo painel e o usuário não pode criar bancos.
}
mysqli_select_db($c, $banco);

$sql = file_get_contents(__DIR__ . '/schema.sql');
$sql = preg_replace('/^\s*--.*$/m', '', $sql);
foreach (array_filter(array_map('trim', explode(';', $sql))) as $comando) {
    mysqli_query($c, $comando);
}

// Atualizações de esquema idempotentes para instalações antigas
mysqli_query($c, "ALTER TABLE usuarios MODIFY email VARCHAR(190) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL");

/** true se a coluna/índice já existe (portável entre MySQL 8 e MariaDB). */
$existe = function (string $sql) use ($c, $banco): bool {
    $st = mysqli_prepare($c, $sql);
    mysqli_stmt_bind_param($st, 's', $banco);
    mysqli_stmt_execute($st);
    return (int) mysqli_fetch_row(mysqli_stmt_get_result($st))[0] > 0;
};
// Importação de extrato (2026-11): colunas em movimentacoes para quem instalou antes
if (!$existe("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = ? AND TABLE_NAME = 'movimentacoes' AND COLUMN_NAME = 'importacao_id'")) {
    mysqli_query($c, 'ALTER TABLE movimentacoes
        ADD COLUMN importacao_id INT UNSIGNED NULL AFTER referencia,
        ADD COLUMN import_chave CHAR(64) NULL AFTER importacao_id,
        ADD UNIQUE KEY uq_mov_import (usuario_id, import_chave),
        ADD CONSTRAINT fk_mov_importacao FOREIGN KEY (importacao_id) REFERENCES importacoes (id) ON DELETE RESTRICT');
}
// Aceite dos Termos/Política com versão (2026-11)
if (!$existe("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = ? AND TABLE_NAME = 'usuarios' AND COLUMN_NAME = 'termos_versao'")) {
    mysqli_query($c, 'ALTER TABLE usuarios ADD COLUMN termos_versao VARCHAR(20) NULL AFTER lembrete_email, ADD COLUMN termos_aceitos_em DATETIME NULL AFTER termos_versao');
}

// Troca de e-mail pelo admin com carência e cancelamento pelo endereço antigo (2026-11, auditoria run-4)
if (!$existe("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = ? AND TABLE_NAME = 'usuarios' AND COLUMN_NAME = 'email_pendente'")) {
    mysqli_query($c, 'ALTER TABLE usuarios ADD COLUMN email_pendente VARCHAR(190) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NULL AFTER lembrete_email, ADD COLUMN email_pendente_ate DATETIME NULL AFTER email_pendente');
}
mysqli_query($c, "ALTER TABLE tokens_email MODIFY tipo ENUM('confirmacao','redefinicao','cancelar_email') NOT NULL");

// Conta de demonstração e orçamento por categoria (2026-11)
if (!$existe("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = ? AND TABLE_NAME = 'usuarios' AND COLUMN_NAME = 'demo'")) {
    mysqli_query($c, 'ALTER TABLE usuarios ADD COLUMN demo TINYINT(1) NOT NULL DEFAULT 0 AFTER lembrete_email, ADD KEY ix_usuarios_demo (demo, status, criado_em)');
}
if (!$existe("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = ? AND TABLE_NAME = 'categorias' AND COLUMN_NAME = 'orcamento'")) {
    mysqli_query($c, 'ALTER TABLE categorias ADD COLUMN orcamento DECIMAL(14,2) NULL AFTER nome');
}

// Suspensão de conta pelo administrador (2026-11)
mysqli_query($c, "ALTER TABLE usuarios MODIFY status ENUM('ativo','suspenso','encerrado') NOT NULL DEFAULT 'ativo'");

// Importação de extrato em PDF (2026-11)
mysqli_query($c, "ALTER TABLE importacoes MODIFY formato ENUM('ofx','csv','pdf') NOT NULL");

// Chaves estrangeiras compostas (2026-11): (coluna, usuario_id) -> (id, usuario_id). O banco passa a
// garantir que um registro só aponta para categoria/fonte/dívida/movimentação/importação do MESMO usuário.
$pais = ['categorias' => 'uq_categorias_id_dono', 'fontes_renda' => 'uq_fontes_id_dono', 'dividas' => 'uq_dividas_id_dono',
         'importacoes' => 'uq_importacoes_id_dono', 'movimentacoes' => 'uq_mov_id_dono'];
foreach ($pais as $tabela => $indice) {
    if (!$existe("SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = ? AND TABLE_NAME = '$tabela' AND INDEX_NAME = '$indice'")) {
        mysqli_query($c, "ALTER TABLE `$tabela` ADD UNIQUE KEY `$indice` (id, usuario_id)");
    }
}
$compostas = [ // [tabela, coluna, tabela referenciada, FK antiga, FK nova]
    ['dividas', 'categoria_id', 'categorias', 'fk_dividas_categoria', 'fk_dividas_categoria_dono'],
    ['dividas', 'recorrencia_id', 'dividas', 'fk_dividas_recorrencia', 'fk_dividas_recorrencia_dono'],
    ['movimentacoes', 'fonte_id', 'fontes_renda', 'fk_mov_fonte', 'fk_mov_fonte_dono'],
    ['movimentacoes', 'divida_id', 'dividas', 'fk_mov_divida', 'fk_mov_divida_dono'],
    ['movimentacoes', 'categoria_id', 'categorias', 'fk_mov_categoria', 'fk_mov_categoria_dono'],
    ['movimentacoes', 'estorno_de_id', 'movimentacoes', 'fk_mov_estorno', 'fk_mov_estorno_dono'],
    ['movimentacoes', 'importacao_id', 'importacoes', 'fk_mov_importacao', 'fk_mov_importacao_dono'],
];
$fk_existe = fn(string $tabela, string $nome): bool => $existe("SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS
    WHERE CONSTRAINT_SCHEMA = ? AND TABLE_NAME = '$tabela' AND CONSTRAINT_NAME = '$nome' AND CONSTRAINT_TYPE = 'FOREIGN KEY'");
foreach ($compostas as [$tabela, $coluna, $ref, $antiga, $nova]) {
    if ($fk_existe($tabela, $nova)) {
        continue;
    }
    // Antes de trocar, confere se já existe alguma ligação entre usuários diferentes (não deveria).
    $cruzadas = (int) mysqli_fetch_row(mysqli_query($c, "SELECT COUNT(*) FROM `$tabela` f JOIN `$ref` p ON p.id = f.`$coluna` WHERE p.usuario_id <> f.usuario_id"))[0];
    if ($cruzadas > 0) {
        throw new RuntimeException("ATENÇÃO: $cruzadas registro(s) em $tabela.$coluna apontam para $ref de OUTRO usuário. Corrija antes de migrar; nada foi alterado nesta chave.");
    }
    $drop = $fk_existe($tabela, $antiga) ? "DROP FOREIGN KEY `$antiga`, " : '';
    mysqli_query($c, "ALTER TABLE `$tabela` {$drop}ADD CONSTRAINT `$nova` FOREIGN KEY (`$coluna`, usuario_id) REFERENCES `$ref` (id, usuario_id) ON DELETE RESTRICT");
}

// RNF02: impede DELETE físico em todas as tabelas, mesmo por acesso direto ao banco.
$tabelas = ['usuarios', 'categorias', 'fontes_renda', 'dividas', 'importacoes', 'movimentacoes', 'tokens_email', 'auditoria', 'limites', 'metas', 'metas_movimentos'];
$gatilhos = 0;
$erro_gatilho = '';
foreach ($tabelas as $t) {
    try {
        mysqli_query($c, "DROP TRIGGER IF EXISTS `trg_{$t}_sem_delete`");
        mysqli_query($c, "CREATE TRIGGER `trg_{$t}_sem_delete` BEFORE DELETE ON `$t` FOR EACH ROW
            SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Exclusao proibida (RNF02): use mudanca de status.'");
        $gatilhos++;
    } catch (mysqli_sql_exception $e) {
        // Hospedagem compartilhada sem o privilégio TRIGGER: o código continua sem nenhum DELETE,
        // mas o banco deixa de bloquear exclusões feitas por fora (ex.: phpMyAdmin).
        $erro_gatilho = $e->getMessage();
    }
}

echo "Banco '$banco' pronto: " . count($tabelas) . " tabelas e $gatilhos trigger(s) anti-DELETE.\n";
if ($gatilhos < count($tabelas)) {
    echo "AVISO: o servidor não permitiu criar todos os triggers ($erro_gatilho). Use INFRA_COMPARTILHADA=1.\n";
}
