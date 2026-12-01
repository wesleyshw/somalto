<?php
/**
 * Instalação do banco pela web, para hospedagem sem terminal (ex.: InfinityFree).
 * Só funciona com INSTALAR_TOKEN (32+ caracteres) na configuração e o mesmo valor enviado por POST
 * no campo "token". Sem isso responde 404. Depois de instalar, APAGUE este arquivo do servidor
 * e esvazie INSTALAR_TOKEN.
 */
require_once __DIR__ . '/../config/config.php';

$token = (string) config('INSTALAR_TOKEN');
if ($_SERVER['REQUEST_METHOD'] !== 'POST' || strlen($token) < 32 || !hash_equals($token, (string) ($_POST['token'] ?? ''))) {
    http_response_code(404);
    exit;
}
header('Content-Type: text/plain; charset=utf-8');
header('Cache-Control: no-store');
define('INSTALAR_WEB', true);
@set_time_limit(60);
try {
    require __DIR__ . '/../database/instalar.php';
} catch (Throwable $e) {
    http_response_code(500);
    echo 'ERRO: ', $e->getMessage(), "\n";
}
