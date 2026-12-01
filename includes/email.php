<?php
/**
 * E-mail transacional (confirmação de e-mail, redefinição de senha, lembretes) e tokens de uso único.
 *
 * MAIL_MODO=arquivo: grava a mensagem completa (.eml) em storage/emails/ (desenvolvimento).
 * MAIL_MODO=smtp:    envia por um cliente SMTP próprio (STARTTLS ou SSL, com verificação de certificado),
 *                    para um servidor qualquer ou o Gmail (SMTP_PROVEDOR=gmail + senha de app).
 *
 * Tokens: o valor bruto só existe no link enviado; no banco fica apenas o hash SHA-256.
 */

const TOKEN_TIPOS = ['confirmacao' => 48, 'redefinicao' => 1, 'cancelar_email' => 168]; // validade em horas

// ======================================================================= envio

/** true se o texto pode ir num cabeçalho (sem CR, LF ou NUL: evita injeção de cabeçalho). */
function email_cabecalho_ok(string $valor): bool
{
    return strpbrk($valor, "\r\n\0") === false;
}

/** Codifica texto para cabeçalho (RFC 2047) se tiver caracteres fora do ASCII. */
function email_codificar_cabecalho(string $texto, int $prefixo = 0): string
{
    if (preg_match('/^[\x20-\x7E]*$/', $texto)) {
        return $texto;
    }
    return mb_encode_mimeheader($texto, 'UTF-8', 'B', "\r\n", $prefixo);
}

/** Servidores SMTP conhecidos (SMTP_PROVEDOR): preenchem host, porta e segurança. */
const SMTP_PROVEDORES = [
    'gmail' => ['host' => 'smtp.gmail.com', 'porta' => 587, 'seguranca' => 'tls'],
];

/**
 * Parâmetros efetivos de envio. Com SMTP_PROVEDOR=gmail:
 *  - host/porta/segurança vêm do preset (smtp.gmail.com:587, STARTTLS);
 *  - a senha é a "senha de app" do Google (16 letras; os espaços com que o Google a exibe são removidos);
 *  - o remetente é a própria conta do Gmail (o Gmail troca o From por ela; um MAIL_DE diferente
 *    só faria a mensagem falhar no DMARC). MAIL_DE_NOME continua valendo ("Somalto").
 */
function smtp_parametros(): array
{
    return smtp_parametros_de('config');
}

/** Igual a smtp_parametros(), lendo a configuração por $config (permite testar sem mudar a config real). */
function smtp_parametros_de(callable $config): array
{
    $provedor = strtolower(trim((string) $config('SMTP_PROVEDOR')));
    $p = [
        'provedor'  => $provedor,
        'host'      => (string) $config('SMTP_HOST'),
        'porta'     => (int) $config('SMTP_PORTA'),
        'seguranca' => (string) $config('SMTP_SEGURANCA'),
        'usuario'   => (string) $config('SMTP_USUARIO'),
        'senha'     => (string) $config('SMTP_SENHA'),
        'de'        => (string) $config('MAIL_DE'),
    ];
    if ($provedor !== '') {
        if (!isset(SMTP_PROVEDORES[$provedor])) {
            throw new RuntimeException('SMTP: SMTP_PROVEDOR desconhecido (use gmail ou deixe vazio)');
        }
        $p = array_merge($p, SMTP_PROVEDORES[$provedor]);
    }
    if ($provedor === 'gmail') {
        $p['senha'] = str_replace(' ', '', $p['senha']);
        if ($p['usuario'] !== '') {
            $p['de'] = $p['usuario'];
        }
    }
    return $p;
}

/** Endereço do remetente (From / MAIL FROM). */
function email_remetente(): string
{
    if (config('MAIL_MODO') === 'smtp') {
        try {
            return smtp_parametros()['de'];
        } catch (RuntimeException $e) {
            // configuração inválida: o envio falha depois com a mensagem certa
        }
    }
    return config('MAIL_DE');
}

/** Domínio usado no Message-ID e no EHLO. */
function email_dominio(): string
{
    $host = (string) parse_url(config('APP_URL'), PHP_URL_HOST);
    if ($host === '' || !preg_match('/^[A-Za-z0-9.-]+$/', $host)) {
        $host = substr((string) strrchr(email_remetente(), '@'), 1) ?: 'localhost';
    }
    return strtolower($host);
}

/**
 * Monta a mensagem MIME (multipart/alternative: texto + HTML, UTF-8, base64).
 * Retorna o texto completo com cabeçalhos, linhas terminadas em CRLF.
 */
function email_montar(string $para, string $assunto, string $html, string $texto): string
{
    $de = email_remetente();
    $de_nome = config('MAIL_DE_NOME');
    $fronteira = 'somalto-' . bin2hex(random_bytes(12));
    $nome_de = $de_nome !== ''
        ? (preg_match('/^[A-Za-z0-9 ]*$/', $de_nome) ? '"' . $de_nome . '"' : email_codificar_cabecalho($de_nome, 6)) . ' <' . $de . '>'
        : $de;

    $cab = [
        'Date: ' . date('r'),
        'From: ' . $nome_de,
        'To: <' . $para . '>',
        'Subject: ' . email_codificar_cabecalho($assunto, 9),
        // Message-ID no domínio do remetente (ex.: gmail.com): domínio diferente do From é um sinal de spam.
        'Message-ID: <' . bin2hex(random_bytes(16)) . '@' . (substr((string) strrchr($de, '@'), 1) ?: email_dominio()) . '>',
        'MIME-Version: 1.0',
        'Content-Type: multipart/alternative; boundary="' . $fronteira . '"',
        'Auto-Submitted: auto-generated',
        'X-Auto-Response-Suppress: All',
    ];
    $partes = '';
    foreach ([['text/plain', $texto], ['text/html', $html]] as [$tipo, $conteudo]) {
        $conteudo = str_replace(["\r\n", "\r"], "\n", $conteudo);
        $conteudo = str_replace("\n", "\r\n", $conteudo);
        $partes .= '--' . $fronteira . "\r\n"
            . 'Content-Type: ' . $tipo . "; charset=UTF-8\r\n"
            . "Content-Transfer-Encoding: base64\r\n\r\n"
            . chunk_split(base64_encode($conteudo), 76, "\r\n");
    }
    $partes .= '--' . $fronteira . "--\r\n";
    return implode("\r\n", $cab) . "\r\n\r\n" . $partes;
}

/**
 * Envia um e-mail. Retorna true se foi entregue ao servidor SMTP (ou gravado em arquivo).
 * Falhas são registradas em log (sem senha) e retornam false — nunca lançam exceção.
 */
function enviar_email(string $para, string $assunto, string $html, string $texto): bool
{
    $de = email_remetente();
    if (!email_cabecalho_ok($para) || !email_cabecalho_ok($assunto) || !email_cabecalho_ok($de)
        || !email_cabecalho_ok(config('MAIL_DE_NOME'))
        || !filter_var($para, FILTER_VALIDATE_EMAIL) || !filter_var($de, FILTER_VALIDATE_EMAIL)) {
        registrar_log('E-MAIL recusado: destinatário, remetente ou assunto inválido.');
        return false;
    }
    if (str_ends_with(normalizar_email($para), '.invalid')) {
        return false; // contas anonimizadas e de demonstração: nunca enviar
    }
    try {
        $mensagem = email_montar($para, $assunto, $html, $texto);
        if (config('MAIL_MODO') === 'smtp') {
            smtp_enviar($de, $para, $mensagem);
        } else {
            email_gravar_arquivo($mensagem);
        }
        return true;
    } catch (Throwable $erro) {
        // Sem o endereço completo no log (dado pessoal): só a inicial e o domínio.
        $mascara = preg_replace('/^(.).*(@.*)$/u', '$1***$2', $para);
        registrar_log('E-MAIL falhou para ' . $mascara . ': ' . $erro->getMessage());
        return false;
    }
}

/** MAIL_MODO=arquivo: grava storage/emails/AAAAMMDD-HHMMSS-<aleatório>.eml com permissão 0600. */
function email_gravar_arquivo(string $mensagem): void
{
    $dir = __DIR__ . '/../storage/emails';
    if (!is_dir($dir) && !mkdir($dir, 0700, true) && !is_dir($dir)) {
        throw new RuntimeException('não foi possível criar storage/emails');
    }
    $arquivo = $dir . '/' . date('Ymd-His') . '-' . bin2hex(random_bytes(6)) . '.eml';
    $mascara = umask(0077);
    try {
        $h = fopen($arquivo, 'xb');
        if ($h === false) {
            throw new RuntimeException('não foi possível gravar o arquivo de e-mail');
        }
        fwrite($h, $mensagem);
        fclose($h);
        chmod($arquivo, 0600);
    } finally {
        umask($mascara);
    }
}

// ======================================================================= cliente SMTP

/** Lê uma resposta SMTP (pode ter várias linhas "250-..."). Retorna [código, texto]. */
function smtp_ler($s): array
{
    $texto = '';
    while (true) {
        $linha = fgets($s, 2048);
        if ($linha === false) {
            $meta = stream_get_meta_data($s);
            throw new RuntimeException($meta['timed_out'] ? 'SMTP: tempo esgotado' : 'SMTP: conexão encerrada pelo servidor');
        }
        $texto .= $linha;
        if (strlen($texto) > 65536) {
            throw new RuntimeException('SMTP: resposta grande demais');
        }
        if (strlen($linha) < 4 || $linha[3] !== '-') {
            break;
        }
    }
    return [(int) substr($texto, 0, 3), $texto];
}

/**
 * Envia um comando e confere o código. $rotulo é o que aparece no log no lugar do comando
 * (para nunca registrar usuário/senha).
 */
function smtp_comando($s, ?string $comando, array $esperados, string $rotulo = ''): string
{
    if ($comando !== null && fwrite($s, $comando . "\r\n") === false) {
        throw new RuntimeException('SMTP: falha ao escrever (' . ($rotulo ?: 'comando') . ')');
    }
    [$codigo, $texto] = smtp_ler($s);
    if (!in_array($codigo, $esperados, true)) {
        $resumo = mb_substr(trim(preg_replace('/\s+/', ' ', $texto)), 0, 200);
        throw new RuntimeException('SMTP: resposta inesperada a ' . ($rotulo ?: strtok((string) $comando, ' ') ?: 'conexão') . ': ' . $resumo);
    }
    return $texto;
}

/** Envia $mensagem (já montada) pelo servidor configurado. Lança RuntimeException em falha. */
function smtp_enviar(string $de, string $para, string $mensagem): void
{
    ['host' => $host, 'porta' => $porta, 'seguranca' => $seguranca, 'usuario' => $usuario, 'senha' => $senha] = smtp_parametros();
    if ($host === '' || !preg_match('/^[A-Za-z0-9.-]+$/', $host) || $porta < 1 || $porta > 65535) {
        throw new RuntimeException('SMTP: SMTP_HOST/SMTP_PORTA inválidos');
    }
    if (!in_array($seguranca, ['tls', 'ssl', 'nenhuma'], true)) {
        throw new RuntimeException('SMTP: SMTP_SEGURANCA deve ser tls, ssl ou nenhuma');
    }
    $local = in_array($host, ['127.0.0.1', 'localhost', '::1'], true);
    if ($seguranca === 'nenhuma' && $usuario !== '' && !$local) {
        throw new RuntimeException('SMTP: autenticação sem criptografia só é permitida para servidor local');
    }

    $contexto = stream_context_create(['ssl' => [
        'verify_peer'       => true,
        'verify_peer_name'  => true,
        'allow_self_signed' => false,
        'peer_name'         => $host,
        'SNI_enabled'       => true,
    ]]);
    $alvo = ($seguranca === 'ssl' ? 'ssl://' : 'tcp://') . $host . ':' . $porta;
    $s = @stream_socket_client($alvo, $errno, $errstr, 15, STREAM_CLIENT_CONNECT, $contexto);
    if ($s === false) {
        throw new RuntimeException("SMTP: não conectou em $host:$porta ($errno $errstr)");
    }
    stream_set_timeout($s, 30);
    try {
        $ehlo = 'EHLO ' . email_dominio();
        smtp_comando($s, null, [220], 'saudação');
        $recursos = smtp_comando($s, $ehlo, [250], 'EHLO');
        if ($seguranca === 'tls') {
            if (!preg_match('/^250[ -]STARTTLS/mi', $recursos)) {
                throw new RuntimeException('SMTP: servidor não oferece STARTTLS');
            }
            smtp_comando($s, 'STARTTLS', [220], 'STARTTLS');
            $cripto = STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT | STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT;
            if (@stream_socket_enable_crypto($s, true, $cripto) !== true) {
                throw new RuntimeException('SMTP: falha no TLS (certificado inválido ou protocolo não suportado)');
            }
            $recursos = smtp_comando($s, $ehlo, [250], 'EHLO');
        }
        if ($usuario !== '') {
            if (!preg_match('/^250[ -]AUTH\b.*\bLOGIN\b/mi', $recursos)) {
                throw new RuntimeException('SMTP: servidor não oferece AUTH LOGIN');
            }
            smtp_comando($s, 'AUTH LOGIN', [334], 'AUTH LOGIN');
            smtp_comando($s, base64_encode($usuario), [334], 'AUTH (usuário)');
            smtp_comando($s, base64_encode($senha), [235], 'AUTH (senha)');
        }
        smtp_comando($s, 'MAIL FROM:<' . $de . '>', [250], 'MAIL FROM');
        smtp_comando($s, 'RCPT TO:<' . $para . '>', [250, 251], 'RCPT TO');
        smtp_comando($s, 'DATA', [354], 'DATA');
        // dot-stuffing: linha que começa com "." recebe outro "."
        $dados = preg_replace('/^\./m', '..', $mensagem);
        if (!str_ends_with($dados, "\r\n")) {
            $dados .= "\r\n";
        }
        if (fwrite($s, $dados . ".\r\n") === false) {
            throw new RuntimeException('SMTP: falha ao enviar o conteúdo');
        }
        smtp_comando($s, null, [250], 'fim do DATA');
        try {
            smtp_comando($s, 'QUIT', [221], 'QUIT');
        } catch (RuntimeException $ignorar) {
            // a mensagem já foi aceita
        }
    } finally {
        fclose($s);
    }
}

// ======================================================================= tokens

function token_tipo_ok(string $tipo): void
{
    if (!array_key_exists($tipo, TOKEN_TIPOS)) {
        throw new InvalidArgumentException('Tipo de token inválido.');
    }
}

/** Hash do token bruto, ou null se o formato não confere (43 caracteres base64url). */
function token_hash(string $token): ?string
{
    if (!preg_match('/^[A-Za-z0-9_-]{43}$/', $token)) {
        return null;
    }
    return hash('sha256', $token);
}

/**
 * Cria um token de uso único e retorna o valor bruto (para o link).
 * Tokens anteriores do mesmo tipo ainda não usados são invalidados (marcados como usados).
 */
function token_criar(int $usuario_id, string $tipo): string
{
    token_tipo_ok($tipo);
    $bruto = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
    db_transacao(function () use ($usuario_id, $tipo, $bruto) {
        db_alterar(
            'UPDATE tokens_email SET usado_em = NOW() WHERE usuario_id = ? AND tipo = ? AND usado_em IS NULL',
            [$usuario_id, $tipo]
        );
        db_inserir(
            'INSERT INTO tokens_email (usuario_id, tipo, token_hash, expira_em) VALUES (?, ?, ?, NOW() + INTERVAL ? HOUR)',
            [$usuario_id, $tipo, hash('sha256', $bruto), TOKEN_TIPOS[$tipo]]
        );
    });
    return $bruto;
}

/** Id do usuário se o token é válido (não usado, não expirado, usuário ativo). Não consome. */
function token_validar(string $token, string $tipo): ?int
{
    token_tipo_ok($tipo);
    $hash = token_hash($token);
    if ($hash === null) {
        return null;
    }
    $id = db_valor(
        "SELECT t.usuario_id FROM tokens_email t JOIN usuarios u ON u.id = t.usuario_id
          WHERE t.token_hash = ? AND t.tipo = ? AND t.usado_em IS NULL AND t.expira_em > NOW() AND u.status = 'ativo'",
        [$hash, $tipo]
    );
    return $id === null ? null : (int) $id;
}

/** Consome o token de forma atômica. Retorna o id do usuário ou null (inválido/já usado/expirado). */
function token_consumir(string $token, string $tipo): ?int
{
    token_tipo_ok($tipo);
    $hash = token_hash($token);
    if ($hash === null) {
        return null;
    }
    $n = db_alterar(
        "UPDATE tokens_email t JOIN usuarios u ON u.id = t.usuario_id
            SET t.usado_em = NOW()
          WHERE t.token_hash = ? AND t.tipo = ? AND t.usado_em IS NULL AND t.expira_em > NOW() AND u.status = 'ativo'",
        [$hash, $tipo]
    );
    if ($n !== 1) {
        return null;
    }
    return (int) db_valor('SELECT usuario_id FROM tokens_email WHERE token_hash = ?', [$hash]);
}

// ======================================================================= mensagens

function email_url(string $caminho): string
{
    return rtrim(config('APP_URL'), '/') . '/' . ltrim($caminho, '/');
}

/** Envolve o conteúdo no layout da marca (tabelas e estilos inline, próprios de e-mail). */
function email_layout(string $titulo, string $corpo_html): string
{
    $app = e(config('APP_NOME') ?: 'Somalto');
    $inicio = e(email_url('index.php'));
    $privacidade = e(email_url('privacidade.php'));
    return '<!doctype html><html lang="pt-BR"><head><meta charset="utf-8">'
        . '<meta name="viewport" content="width=device-width, initial-scale=1"><title>' . e($titulo) . '</title></head>'
        . '<body style="margin:0;padding:0;background:#F3F5F4;">'
        . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="background:#F3F5F4;">'
        . '<tr><td align="center" style="padding:24px 12px;">'
        . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="max-width:560px;background:#FFFFFF;border-radius:10px;overflow:hidden;font-family:Arial,Helvetica,sans-serif;color:#1F2933;">'
        . '<tr><td style="background:#0F7B5F;padding:18px 24px;">'
        . '<a href="' . $inicio . '" style="color:#FFFFFF;text-decoration:none;font-size:22px;font-weight:bold;letter-spacing:0.5px;">' . $app . '</a>'
        . '</td></tr>'
        . '<tr><td style="background:#D99A00;height:4px;line-height:4px;font-size:0;">&nbsp;</td></tr>'
        . '<tr><td style="padding:24px;font-size:15px;line-height:1.55;color:#1F2933;">'
        . '<h1 style="margin:0 0 16px;font-size:20px;color:#1F2933;">' . e($titulo) . '</h1>'
        . $corpo_html
        . '</td></tr>'
        . '<tr><td style="padding:16px 24px;border-top:1px solid #E4E7EB;font-size:12px;color:#52606D;">'
        . 'Mensagem automática do ' . $app . ' — suas contas somando para o alto. Não responda a este e-mail.<br>'
        . '<a href="' . $privacidade . '" style="color:#0F7B5F;">Privacidade e termos</a>'
        . '</td></tr></table></td></tr></table></body></html>';
}

/** Botão de ação para o corpo do e-mail. */
function email_botao(string $url, string $rotulo): string
{
    return '<p style="margin:24px 0;"><a href="' . e($url) . '" style="display:inline-block;background:#0F7B5F;color:#FFFFFF;'
        . 'text-decoration:none;font-weight:bold;padding:12px 22px;border-radius:6px;">' . e($rotulo) . '</a></p>'
        . '<p style="font-size:13px;color:#52606D;">Se o botão não funcionar, copie e cole este endereço no navegador:<br>'
        . '<span style="word-break:break-all;">' . e($url) . '</span></p>';
}

/**
 * Envia o link de confirmação de e-mail (válido por 48 h).
 * Lança DomainException se houver muitos envios na última hora.
 */
function enviar_confirmacao_email(int $usuario_id): void
{
    $u = db_linha("SELECT id, nome, email, email_confirmado_em FROM usuarios WHERE id = ? AND status = 'ativo'", [$usuario_id]);
    if (!$u || $u['email_confirmado_em'] !== null) {
        return;
    }
    $chave = 'confirmacao:usuario:' . $usuario_id;
    if (limite_bloqueado($chave)) {
        throw new DomainException('Já enviamos alguns e-mails de confirmação. Aguarde uma hora e tente novamente.');
    }
    limite_registrar($chave, 5, 3600, 3600);

    $token = token_criar($usuario_id, 'confirmacao');
    $link = email_url('confirmar_email.php?token=' . rawurlencode($token));
    $titulo = 'Confirme seu e-mail';
    $html = email_layout($titulo,
        '<p>Olá!</p>' // sem o nome digitado no cadastro: quem cadastra pode não ser o dono do e-mail
        . '<p>Confirme que este endereço é seu para receber lembretes de vencimento e poder recuperar a senha.</p>'
        . email_botao($link, 'Confirmar e-mail')
        . '<p style="font-size:13px;color:#52606D;">O link vale por 48 horas. Se você não criou uma conta no Somalto, ignore esta mensagem.</p>'
    );
    $texto = "Olá!\n\nConfirme seu e-mail no Somalto abrindo o link abaixo (vale por 48 horas):\n\n$link\n\n"
        . "Se você não criou uma conta no Somalto, ignore esta mensagem.\n";
    $ok = enviar_email($u['email'], 'Confirme seu e-mail no Somalto', $html, $texto);
    auditar($ok ? 'confirmacao_enviada' : 'confirmacao_falhou', [], $usuario_id);
}

/**
 * "Esqueci a senha". Sempre retorna sem revelar se o e-mail existe.
 * Limites: 3 pedidos por e-mail e 10 por IP a cada hora. Envia para qualquer conta ativa, mesmo com e-mail ainda
 * não confirmado (quem recebe o link controla a caixa de e-mail; concluir a redefinição confirma o e-mail).
 */
function solicitar_redefinicao(string $email): void
{
    $inicio = hrtime(true);
    $email = normalizar_email($email);
    $chave_email = 'redefinicao:email:' . $email;
    $chave_ip = 'redefinicao:ip:' . ip_para_limite(ip_cliente());

    if (limite_bloqueado($chave_email) || limite_bloqueado($chave_ip)) {
        auditar('redefinicao_bloqueada', ['email' => mb_substr($email, 0, 190)]);
    } else {
        limite_registrar($chave_email, 3, 3600, 3600);
        limite_registrar($chave_ip, 10, 3600, 3600);
        $u = filter_var($email, FILTER_VALIDATE_EMAIL) ? db_linha(
            "SELECT id, nome, email FROM usuarios WHERE email = ? AND status = 'ativo'",
            [$email]
        ) : null;
        if ($u) {
            $token = token_criar((int) $u['id'], 'redefinicao');
            $link = email_url('redefinir_senha.php?token=' . rawurlencode($token));
            $titulo = 'Redefinir sua senha';
            $html = email_layout($titulo,
                '<p>Olá!</p>'
                . '<p>Recebemos um pedido para redefinir a senha da sua conta no Somalto.</p>'
                . email_botao($link, 'Criar nova senha')
                . '<p style="font-size:13px;color:#52606D;">O link vale por 1 hora e só pode ser usado uma vez. '
                . 'Se não foi você, ignore esta mensagem: sua senha continua a mesma.</p>'
            );
            $texto = "Olá!\n\nRecebemos um pedido para redefinir a senha da sua conta no Somalto.\n"
                . "Abra o link abaixo para criar uma nova senha (vale por 1 hora, uso único):\n\n$link\n\n"
                . "Se não foi você, ignore esta mensagem: sua senha continua a mesma.\n";
            $ok = enviar_email($u['email'], 'Redefinição de senha do Somalto', $html, $texto);
            auditar($ok ? 'redefinicao_solicitada' : 'redefinicao_falhou', [], (int) $u['id']);
        } else {
            // Mesmo custo aproximado do caminho com conta (geração e hash do token).
            hash('sha256', bin2hex(random_bytes(32)));
        }
    }

    // Tempo de resposta parecido com e sem conta: completa até um mínimo, com pequena variação.
    $alvo_ms = config('MAIL_MODO') === 'smtp' ? 2000 : 300;
    $gasto_ms = (int) ((hrtime(true) - $inicio) / 1e6);
    if ($gasto_ms < $alvo_ms) {
        usleep(($alvo_ms - $gasto_ms + random_int(0, 60)) * 1000);
    }
}
