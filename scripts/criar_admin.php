<?php
/**
 * Cria a conta de administrador fora do cadastro do site (e-mail já confirmado, senha aleatória).
 * O dono recebe por e-mail o link de "redefinir senha" para criar a própria senha.
 * Uso: php scripts/criar_admin.php --email=voce@exemplo.com --nome="Seu Nome"
 * Depois: coloque o e-mail em ADMIN_EMAILS no config/config.local.php.
 * Hospedagem sem terminal: public/_criar_admin.php (temporário, protegido por INSTALAR_TOKEN).
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require __DIR__ . '/../includes/bootstrap.php';

$op = getopt('', ['email:', 'nome:']);
if (empty($op['email']) || empty($op['nome'])) {
    fwrite(STDERR, "Uso: php scripts/criar_admin.php --email=voce@exemplo.com --nome=\"Seu Nome\"\n");
    exit(2);
}
try {
    $id = admin_criar_conta((string) $op['nome'], (string) $op['email']);
} catch (DomainException $e) {
    fwrite(STDERR, $e->getMessage() . "\n");
    exit(1);
}
echo "Conta #$id criada com e-mail confirmado. O link para criar a senha foi enviado para " . normalizar_email((string) $op['email']) . ".\n";
echo in_array(normalizar_email((string) $op['email']), admin_emails(), true)
    ? "O e-mail já está em ADMIN_EMAILS: depois de criar a senha, entre e abra Administração.\n"
    : "Agora coloque o e-mail em ADMIN_EMAILS no config/config.local.php.\n";
