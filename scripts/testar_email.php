<?php
/**
 * Envia um e-mail de teste com a configuração atual (MAIL_MODO, SMTP_*), para conferir o SMTP
 * (ex.: Gmail com senha de app) sem precisar cadastrar usuário.
 * Uso: php scripts/testar_email.php destinatario@exemplo.com
 * Em caso de falha, o motivo (sem a senha) aparece na tela e em storage/logs/app-AAAA-MM.log.
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require __DIR__ . '/../includes/bootstrap.php';

$para = $argv[1] ?? '';
if (!filter_var($para, FILTER_VALIDATE_EMAIL)) {
    fwrite(STDERR, "Uso: php scripts/testar_email.php destinatario@exemplo.com\n");
    exit(2);
}
$modo = config('MAIL_MODO');
if ($modo === 'smtp') {
    try {
        $p = smtp_parametros();
    } catch (RuntimeException $e) {
        fwrite(STDERR, $e->getMessage() . "\n");
        exit(1);
    }
    printf("Modo smtp: %s:%d (%s), usuário %s, remetente %s\n", $p['host'], $p['porta'], $p['seguranca'],
        $p['usuario'] !== '' ? $p['usuario'] : '(sem autenticação)', $p['de']);
} else {
    echo "Modo $modo: a mensagem será gravada em storage/emails/ (não é enviada).\n";
}

$ok = enviar_email(
    $para,
    'Teste de e-mail do Somalto',
    '<p>Se você recebeu esta mensagem, o envio de e-mails do Somalto está funcionando.</p>',
    "Se você recebeu esta mensagem, o envio de e-mails do Somalto está funcionando.\n"
);
if ($ok) {
    echo "OK: mensagem aceita. Confira a caixa de entrada (e o spam) de $para.\n";
    exit(0);
}
// O motivo foi para o log; mostra a última linha dele.
$log = __DIR__ . '/../storage/logs/app-' . date('Y-m') . '.log';
$linhas = is_readable($log) ? file($log, FILE_IGNORE_NEW_LINES) : [];
fwrite(STDERR, "FALHOU: " . (end($linhas) ?: 'veja storage/logs/') . "\n");
exit(1);
