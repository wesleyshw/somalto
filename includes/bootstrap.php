<?php
/**
 * Inicialização comum: inclua no topo de toda página em public/.
 *   require __DIR__ . '/../includes/bootstrap.php';
 * Faz: configuração, fuso, tratamento de erros, cabeçalhos de segurança, sessão e
 * verificação CSRF automática em todo POST.
 */

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/seguranca.php';
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/financeiro.php';
require_once __DIR__ . '/metas.php';
require_once __DIR__ . '/importacao.php';
require_once __DIR__ . '/importacao_pdf.php';
require_once __DIR__ . '/exportacao.php';
require_once __DIR__ . '/privacidade.php';
require_once __DIR__ . '/email.php';
require_once __DIR__ . '/tarefa_diaria.php';
require_once __DIR__ . '/admin.php';
require_once __DIR__ . '/graficos.php';
require_once __DIR__ . '/demo.php';

date_default_timezone_set(config('APP_FUSO'));
mb_internal_encoding('UTF-8');
error_reporting(E_ALL);
ini_set('display_errors', em_producao() ? '0' : '1');
ini_set('log_errors', '1');
ini_set('error_log', __DIR__ . '/../storage/logs/php-erros.log');

if (PHP_SAPI !== 'cli' && em_producao() && config('DB_USUARIO') === 'root' && config('DB_SENHA') === '') {
    // Falha fechada: produção sem config.local.php (ou com root sem senha) não atende requisições.
    error_log('Somalto: configuração de produção ausente (crie config/config.local.php).');
    http_response_code(500);
    exit("Erro de configuração do servidor.\n");
}
if (PHP_SAPI !== 'cli' && em_producao()) {
    // Avisos de configuração que não impedem o site de funcionar, mas quebram e-mails e links.
    if (preg_match('#^https?://(127\.|localhost|\[::1\])#i', (string) config('APP_URL'))) {
        error_log('Somalto: APP_URL aponta para localhost em produção; links de e-mail não vão funcionar.');
    }
    foreach (['CONTROLADOR_NOME', 'CONTROLADOR_CNPJ', 'CONTROLADOR_ENDERECO', 'CONTATO_PRIVACIDADE'] as $chave) {
        if (str_starts_with((string) config($chave), '[')) {
            error_log('Somalto: ' . $chave . ' sem preencher em produção; as políticas (LGPD) mostram um marcador.');
        }
    }
    if (config('MAIL_MODO') === 'arquivo') {
        error_log('Somalto: MAIL_MODO=arquivo em produção; e-mails estão sendo gravados em storage/emails, não enviados.');
    } elseif (config('SMTP_PROVEDOR') === 'gmail' && (config('SMTP_USUARIO') === '' || config('SMTP_SENHA') === '')) {
        error_log('Somalto: SMTP_PROVEDOR=gmail sem SMTP_USUARIO/SMTP_SENHA (use uma senha de app do Google).');
    }
}

if (PHP_SAPI !== 'cli') {
    set_exception_handler(function (Throwable $erro) {
        registrar_log('ERRO ' . get_class($erro) . ': ' . $erro->getMessage() . ' em ' . $erro->getFile() . ':' . $erro->getLine());
        if (!headers_sent()) {
            http_response_code(500);
        }
        echo em_producao()
            ? 'Ocorreu um erro inesperado. Tente novamente em instantes.'
            : '<pre>' . e((string) $erro) . '</pre>';
    });
    enviar_cabecalhos_seguranca();
    iniciar_sessao();
    tarefa_diaria_pela_web(); // só com CRON_WEB=1 (hospedagem sem cron)
    if (metodo_post() && !defined('CSRF_DEPOIS')) { // CSRF_DEPOIS: a página verifica logo depois (admin.php)
        csrf_verificar();
    }
}
