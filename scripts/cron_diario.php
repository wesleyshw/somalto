<?php
/**
 * Tarefa diária do Somalto (somente linha de comando).
 *   1) gera as despesas e os recebimentos recorrentes do mês (idempotente);
 *   2) envia no máximo 1 e-mail de lembrete por dia a quem ativou lembretes e confirmou o e-mail.
 *
 * Uso:  php scripts/cron_diario.php [--data=AAAA-MM-DD]
 * Crontab (como www-data):  0 6 * * *  php /var/www/somalto/scripts/cron_diario.php >> /var/www/somalto/storage/logs/cron.log 2>&1
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require __DIR__ . '/../includes/bootstrap.php';

$data = hoje();
foreach (array_slice($argv, 1) as $arg) {
    if (str_starts_with($arg, '--data=')) {
        $data = validar_data(substr($arg, 7));
        if ($data === null) {
            fwrite(STDERR, "Data inválida. Use --data=AAAA-MM-DD.\n");
            exit(2);
        }
    } else {
        fwrite(STDERR, "Uso: php scripts/cron_diario.php [--data=AAAA-MM-DD]\n");
        exit(2);
    }
}

// Evita duas execuções simultâneas (ex.: cron atrasado + execução manual).
$trava = fopen(TAREFA_DIARIA_TRAVA, 'c');
if ($trava === false || !flock($trava, LOCK_EX | LOCK_NB)) {
    fwrite(STDERR, "Outra execução do cron_diario está em andamento.\n");
    exit(1);
}

$r = tarefa_diaria_executar($data);
$resumo = $r['resumo'];
$falhas = $r['falhas'];
file_put_contents(TAREFA_DIARIA_MARCA, $data, LOCK_EX);
echo $resumo, "\n";
registrar_log($resumo);
flock($trava, LOCK_UN);
fclose($trava);
exit($falhas > 0 ? 1 : 0);
