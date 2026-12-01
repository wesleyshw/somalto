<?php
/**
 * Configuração do Somalto.
 *
 * Ordem de prioridade: variável de ambiente > config/config.local.php > padrão abaixo.
 * Os padrões de banco servem ao XAMPP local (root sem senha), mas o ambiente padrão é
 * "producao" (sem mensagens de erro detalhadas) e o bootstrap se recusa a rodar na web em
 * produção com root sem senha. Em desenvolvimento, copie config.local.dev.php.example.
 * Em produção, crie config/config.local.php (veja config.local.php.example) ou use
 * variáveis de ambiente no PHP-FPM. Nunca versione senhas.
 */

function config_padroes(): array
{
    return [
        'APP_NOME'          => 'Somalto',
        'APP_URL'           => 'http://127.0.0.1:8090', // usado nos links dos e-mails
        'APP_AMBIENTE'      => 'producao',              // producao | dev (dev só via config.local.php ou variável de ambiente)
        'APP_FUSO'          => 'America/Cuiaba',
        'DB_HOST'           => '127.0.0.1',
        'DB_PORTA'          => '3306',
        'DB_NOME'           => 'somalto',
        'DB_USUARIO'        => 'root',
        'DB_SENHA'          => '',
        'SESSAO_INATIVIDADE'=> '1800',  // 30 min
        'SESSAO_MAXIMA'     => '43200', // 12 h
        'REAUTENTICACAO'    => '300',   // 5 min de "senha recente"
        'PROXY_CONFIAVEL'   => '',      // IP do proxy reverso que envia X-Forwarded-For (vazio = não confiar)
        'MAIL_MODO'         => 'arquivo', // arquivo | smtp
        'MAIL_DE'           => 'nao-responda@somalto.local',
        'MAIL_DE_NOME'      => 'Somalto',
        // LGPD (Art. 9º, III e IV; Res. ANPD 2/2022, Art. 11): quem é o controlador e o canal de privacidade.
        // Preencha em config.local.php antes de publicar; os valores abaixo são marcadores.
        // Pessoa física (ex.: projeto acadêmico): só o nome; CNPJ e endereço vazios ('') somem das páginas.
        'CONTROLADOR_NOME'     => '[razão social do controlador]',
        'CONTROLADOR_CNPJ'     => '[CNPJ]',
        'CONTROLADOR_ENDERECO' => '[endereço completo]',
        'CONTATO_PRIVACIDADE'  => '[e-mail do canal de privacidade]',
        'TERMOS_VERSAO'        => '2026-11-30', // muda quando os Termos ou a Política mudarem de forma relevante
        // Hospedagem compartilhada sem cron/SSH/triggers (ex.: InfinityFree). Ver docs/HOSPEDAGEM-GRATUITA.md.
        'CRON_WEB'          => '0',     // 1 = a tarefa diária roda no primeiro acesso de cada dia
        'INFRA_COMPARTILHADA' => '0',   // 1 = sem triggers anti-DELETE, sem usuário de banco separado, sem backup próprio
        'HOSPEDAGEM_NOME'   => '',      // nome do provedor, mostrado na Política de Privacidade
        'HOSPEDAGEM_NO_BRASIL' => '1',  // 0 = servidores fora do Brasil (Política §5)
        'INSTALAR_TOKEN'    => '',      // só durante a instalação pela web (public/_instalar.php); depois deixe vazio
        'ADMIN_EMAILS'      => '',      // e-mails das contas de administrador, separados por vírgula (public/admin.php)
        'SMTP_PROVEDOR'     => '',      // '' (servidor próprio, campos abaixo) | gmail (smtp.gmail.com:587 + senha de app)
        'SMTP_HOST'         => '',
        'SMTP_PORTA'        => '587',
        'SMTP_SEGURANCA'    => 'tls',   // tls (STARTTLS) | ssl | nenhuma
        'SMTP_USUARIO'      => '',
        'SMTP_SENHA'        => '',
    ];
}

function config(string $chave): string
{
    static $valores = null;
    if ($valores === null) {
        $valores = config_padroes();
        $local = __DIR__ . '/config.local.php';
        if (is_file($local)) {
            if (!is_readable($local)) {
                // Falha fechada e com mensagem clara (ex.: permissões trocadas numa atualização).
                error_log('Somalto: config/config.local.php existe mas não pode ser lido pelo PHP (verifique dono/grupo e permissões).');
                http_response_code(500);
                exit("Erro de configuração do servidor.\n");
            }
            $extra = require $local;
            if (is_array($extra)) {
                foreach ($extra as $k => $v) {
                    $valores[$k] = (string) $v;
                }
            }
        }
        foreach (array_keys($valores) as $k) {
            $env = getenv('SOMALTO_' . $k);
            if ($env !== false) {
                $valores[$k] = $env;
            }
        }
    }
    return array_key_exists($chave, $valores) ? (string) $valores[$chave] : '';
}

function em_producao(): bool
{
    return ambiente_e_producao((string) config('APP_AMBIENTE'));
}

/** Falha fechada: só o valor exato "dev" liga o modo de desenvolvimento (erro de digitação = produção). */
function ambiente_e_producao(string $valor): bool
{
    return $valor !== 'dev';
}
