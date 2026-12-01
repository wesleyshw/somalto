<?php
/**
 * Depois de restaurar um backup: reanonimiza contas que foram encerradas DEPOIS da data do backup
 * (o backup ainda tinha os dados pessoais). Usa o registro fora do banco storage/encerramentos.txt.
 * Uso: php scripts/reaplicar_encerramentos.php   (o banco vem da configuração ou de SOMALTO_DB_NOME)
 * Chamado automaticamente por scripts/restaurar_backup.sh.
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
// Não roda como root: este script escreve em storage/ (gravável pelo usuário do PHP), e como root
// seguiria links simbólicos plantados ali. scripts/restaurar_backup.sh o chama com o dono de storage/.
if (function_exists('posix_geteuid') && posix_geteuid() === 0) {
    fwrite(STDERR, "reaplicar_encerramentos: não rode como root; use o usuário do PHP (ex.: sudo -u www-data php ...)\n");
    exit(2);
}
require __DIR__ . '/../includes/bootstrap.php';

$registros = encerramentos_registrados();
$reaplicados = 0;
$falhas = 0;
foreach ($registros as $r) {
    try {
        $u = db_linha('SELECT status, email, criado_em FROM usuarios WHERE id = ?', [$r['id']]);
        if (encerramento_deve_reaplicar($r, $u)) {
            conta_anonimizar($r['id']);
            $reaplicados++;
        }
    } catch (Throwable $e) {
        // Uma conta com problema não impede as outras; o código de saída avisa quem chamou.
        $falhas++;
        fwrite(STDERR, 'reaplicar_encerramentos: falhou a conta ' . $r['id'] . ': ' . $e->getMessage() . "\n");
    }
}
$msg = 'reaplicar_encerramentos: ' . count($registros) . ' encerramento(s) registrados, ' . $reaplicados . ' reanonimizado(s), ' . $falhas . ' falha(s)';
echo $msg, "\n";
registrar_log($msg);
exit($falhas > 0 ? 1 : 0);
