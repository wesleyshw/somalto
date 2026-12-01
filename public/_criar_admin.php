<?php
/**
 * Versão web TEMPORÁRIA de scripts/criar_admin.php, para hospedagem sem terminal (ex.: InfinityFree).
 * Só responde a POST com "token" igual a INSTALAR_TOKEN (32+ caracteres); senão 404.
 * Campos: token, email, nome. Depois de usar, APAGUE este arquivo do servidor e esvazie INSTALAR_TOKEN.
 */
require_once __DIR__ . '/../config/config.php';
$token = (string) config('INSTALAR_TOKEN');
if ($_SERVER['REQUEST_METHOD'] !== 'POST' || strlen($token) < 32 || !hash_equals($token, (string) ($_POST['token'] ?? ''))) {
    http_response_code(404);
    exit;
}
define('CSRF_DEPOIS', true); // sem sessão de usuário: a proteção aqui é o token
require __DIR__ . '/../includes/bootstrap.php';
header('Content-Type: text/plain; charset=utf-8');
try {
    $id = admin_criar_conta((string) ($_POST['nome'] ?? ''), (string) ($_POST['email'] ?? ''));
    echo "Conta #$id criada com e-mail confirmado; link para criar a senha enviado.\n";
} catch (DomainException $e) {
    http_response_code(409);
    echo 'ERRO: ', $e->getMessage(), "\n";
}
