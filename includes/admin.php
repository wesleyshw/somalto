<?php
/**
 * Administração do Somalto (public/admin.php).
 *
 * Princípios:
 *  - Quem é admin vem só da configuração (ADMIN_EMAILS); não há cadastro nem promoção pela web.
 *    A conta precisa estar ativa e com o e-mail confirmado.
 *  - Entrar no admin exige a senha e um código de 6 dígitos enviado por e-mail (segundo fator),
 *    com validade de ADMIN_SESSAO_SEG.
 *  - O admin NUNCA vê dados financeiros (saldo, lançamentos, descrições, extratos): as consultas
 *    daqui leem só as colunas listadas em ADMIN_COLUNAS_CONTA e contagens agregadas.
 *  - Toda ação fica registrada duas vezes: no registro do admin (com IP) e em "Meus acessos" da
 *    pessoa afetada (sem o IP do admin).
 */

const ADMIN_SESSAO_SEG = 1800;          // 30 min de acesso ao admin depois do código
const ADMIN_CODIGO_VALIDADE = 600;      // código vale 10 min
const ADMIN_CODIGO_TENTATIVAS = 5;
const ADMIN_COLUNAS_CONTA = 'u.id, u.nome, u.email, u.status, u.criado_em, u.email_confirmado_em, u.onboarding_concluido, u.encerrado_em, u.email_pendente, u.email_pendente_ate';
const ADMIN_EMAIL_CARENCIA_DIAS = 7; // a troca de e-mail pedida ao admin só vale depois disso, se o endereço atual não cancelar

/** E-mails de administrador configurados (ADMIN_EMAILS, separados por vírgula). */
function admin_emails(): array
{
    $lista = array_map('normalizar_email', explode(',', (string) config('ADMIN_EMAILS')));
    return array_values(array_filter($lista, fn($e) => filter_var($e, FILTER_VALIDATE_EMAIL)));
}

/** true se $u (linha de usuarios) é administrador. */
function e_admin(?array $u): bool
{
    return $u !== null
        && ($u['status'] ?? '') === 'ativo'
        && !empty($u['email_confirmado_em'])
        && in_array(normalizar_email((string) $u['email']), admin_emails(), true);
}

/** Responde 404 (a página de admin "não existe" para quem não é admin). */
function admin_nao_encontrado(): never
{
    http_response_code(404);
    header('Content-Type: text/html; charset=utf-8');
    exit('<!doctype html><meta charset="utf-8"><title>Página não encontrada</title><p>Página não encontrada.</p>');
}

/** Exige usuário logado que seja admin; senão 404. */
function admin_exigir(): array
{
    $u = usuario_atual();
    if (!e_admin($u)) {
        admin_nao_encontrado();
    }
    return $u;
}

/** true se o segundo fator foi confirmado nesta sessão e ainda vale. */
function admin_verificado(): bool
{
    return (int) ($_SESSION['admin_uid'] ?? 0) === uid() && uid() > 0 && (int) ($_SESSION['admin_ate'] ?? 0) > time();
}

/** Gera e envia o código de 6 dígitos para o e-mail do admin. */
function admin_codigo_enviar(array $admin): void
{
    $chave = 'admin:codigo:' . (int) $admin['id'];
    if (limite_registrar($chave, 6, 3600, 3600)) { // bloqueia ao atingir 6: permite 5 códigos por hora
        throw new DomainException('Muitos códigos pedidos. Aguarde uma hora.');
    }
    $codigo = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
    $_SESSION['admin_codigo'] = [
        'hash' => hash_hmac('sha256', $codigo, csrf_token()),
        'expira' => time() + ADMIN_CODIGO_VALIDADE,
        'tentativas' => 0,
    ];
    $html = email_layout('Código de acesso à administração',
        '<p>Seu código para entrar na administração do Somalto:</p>'
        . '<p style="font-size:28px;font-weight:700;letter-spacing:6px;">' . e($codigo) . '</p>'
        . '<p style="font-size:13px;color:#52606D;">Vale por 10 minutos. Se não foi você, troque sua senha agora.</p>');
    $texto = "Seu código para entrar na administração do Somalto: $codigo\nVale por 10 minutos. Se não foi você, troque sua senha agora.\n";
    if (!enviar_email((string) $admin['email'], 'Somalto: código de acesso à administração', $html, $texto)) {
        unset($_SESSION['admin_codigo']);
        throw new DomainException('Não foi possível enviar o código por e-mail. Veja os registros do servidor.');
    }
    auditar('adm_codigo_enviado', [], (int) $admin['id']);
}

/** Confere o código. Em caso de sucesso, libera o admin por ADMIN_SESSAO_SEG. */
function admin_codigo_conferir(string $codigo): bool
{
    $c = $_SESSION['admin_codigo'] ?? null;
    if (!is_array($c) || $c['expira'] < time() || $c['tentativas'] >= ADMIN_CODIGO_TENTATIVAS) {
        unset($_SESSION['admin_codigo']);
        throw new DomainException('O código expirou ou teve tentativas demais. Peça um novo.');
    }
    $_SESSION['admin_codigo']['tentativas']++;
    $codigo = preg_replace('/\D/', '', $codigo);
    if (strlen($codigo) !== 6 || !hash_equals($c['hash'], hash_hmac('sha256', $codigo, csrf_token()))) {
        auditar('adm_codigo_falhou');
        return false;
    }
    unset($_SESSION['admin_codigo']);
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_regenerate_id(true); // novo ID ao subir de privilégio
    }
    $_SESSION['admin_uid'] = uid();
    $_SESSION['admin_ate'] = time() + ADMIN_SESSAO_SEG;
    auditar('adm_entrou');
    return true;
}

/** Sai do modo admin (a sessão normal continua). */
function admin_sair(): void
{
    unset($_SESSION['admin_uid'], $_SESSION['admin_ate'], $_SESSION['admin_codigo']);
}

/**
 * Cria a conta de administrador FORA do cadastro do site (scripts/criar_admin.php ou, em hospedagem sem
 * terminal, public/_criar_admin.php temporário). A conta nasce com e-mail confirmado e uma senha
 * aleatória que ninguém conhece: o dono define a dele pelo "Esqueci minha senha" (link enviado aqui).
 * Depois, coloque o e-mail em ADMIN_EMAILS.
 */
function admin_criar_conta(string $nome, string $email): int
{
    $nome = trim(preg_replace('/\s+/', ' ', $nome));
    $email = normalizar_email($email);
    if (mb_strlen($nome) < 2 || mb_strlen($nome) > 120) {
        throw new DomainException('Informe o nome (2 a 120 caracteres).');
    }
    if (!filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 190 || str_ends_with($email, '.invalid')) {
        throw new DomainException('Informe um e-mail válido.');
    }
    $id = db_transacao(function () use ($nome, $email) {
        if (db_valor('SELECT id FROM usuarios WHERE email = ?', [$email])) {
            throw new DomainException('Já existe uma conta com esse e-mail; nada foi alterado.');
        }
        $id = db_inserir(
            'INSERT INTO usuarios (nome, email, senha_hash, email_confirmado_em, termos_versao, termos_aceitos_em)
             VALUES (?, ?, ?, NOW(), ?, NOW())',
            [$nome, $email, hash_senha(bin2hex(random_bytes(24)) . 'a1'), (string) config('TERMOS_VERSAO')]
        );
        foreach (CATEGORIAS_PADRAO as $cat) {
            db_inserir('INSERT INTO categorias (usuario_id, nome) VALUES (?, ?)', [$id, $cat]);
        }
        return $id;
    });
    auditar('conta_admin_criada', [], $id);
    solicitar_redefinicao($email); // manda o link para o dono criar a própria senha
    return $id;
}

// ======================================================================= consultas (sem dados financeiros)

/** Números agregados para a visão geral. */
function admin_estatisticas(): array
{
    $por_status = [];
    foreach (db_linhas('SELECT status, COUNT(*) AS n FROM usuarios WHERE demo = 0 GROUP BY status') as $l) {
        $por_status[$l['status']] = (int) $l['n'];
    }
    $mensal = db_linhas(
        "SELECT DATE_FORMAT(criado_em, '%Y-%m') AS mes, COUNT(*) AS n FROM usuarios
          WHERE demo = 0 AND criado_em >= DATE_FORMAT(DATE_SUB(CURDATE(), INTERVAL 5 MONTH), '%Y-%m-01')
          GROUP BY mes ORDER BY mes"
    );
    return [
        'por_status' => $por_status + ['ativo' => 0, 'suspenso' => 0, 'encerrado' => 0],
        'confirmados' => (int) db_valor("SELECT COUNT(*) FROM usuarios WHERE demo = 0 AND status = 'ativo' AND email_confirmado_em IS NOT NULL"),
        'configurados' => (int) db_valor("SELECT COUNT(*) FROM usuarios WHERE demo = 0 AND status = 'ativo' AND onboarding_concluido = 1"),
        'ativos_30d' => (int) db_valor("SELECT COUNT(DISTINCT a.usuario_id) FROM auditoria a JOIN usuarios u ON u.id = a.usuario_id AND u.demo = 0
                                         WHERE a.acao = 'login' AND a.criado_em >= NOW() - INTERVAL 30 DAY"),
        'importacoes_30d' => (int) db_valor('SELECT COUNT(*) FROM importacoes i JOIN usuarios u ON u.id = i.usuario_id AND u.demo = 0 WHERE i.criado_em >= NOW() - INTERVAL 30 DAY'),
        'demos_24h' => (int) db_valor('SELECT COUNT(*) FROM usuarios WHERE demo = 1 AND criado_em >= NOW() - INTERVAL 1 DAY'),
        'cadastros_mes' => $mensal,
    ];
}

/** Busca contas por nome ou e-mail (parte do texto). 50 por página. */
function admin_buscar_contas(string $busca, string $status = '', int $pagina = 1): array
{
    $sql = 'SELECT ' . ADMIN_COLUNAS_CONTA . ',
                   (SELECT MAX(a.criado_em) FROM auditoria a WHERE a.usuario_id = u.id AND a.acao = \'login\') AS ultimo_acesso
              FROM usuarios u WHERE u.demo = 0';
    $p = [];
    $busca = trim($busca);
    if ($busca !== '') {
        $like = '%' . addcslashes(mb_substr($busca, 0, 100), '%_\\') . '%';
        $sql .= ' AND (u.email LIKE ? OR u.nome LIKE ?)';
        array_push($p, $like, $like);
    }
    if (in_array($status, ['ativo', 'suspenso', 'encerrado'], true)) {
        $sql .= ' AND u.status = ?';
        $p[] = $status;
    }
    $pagina = min(max(1, $pagina), 10000);
    $sql .= ' ORDER BY u.id DESC LIMIT 51 OFFSET ' . (($pagina - 1) * 50);
    $linhas = db_linhas($sql, $p);
    return ['linhas' => array_slice($linhas, 0, 50), 'tem_mais' => count($linhas) > 50];
}

/** Uma conta (só colunas de identificação e situação). */
function admin_conta(int $id): ?array
{
    $u = db_linha('SELECT ' . ADMIN_COLUNAS_CONTA . ' FROM usuarios u WHERE u.id = ?', [$id]);
    if (!$u) {
        return null;
    }
    $u['ultimo_acesso'] = db_valor("SELECT MAX(criado_em) FROM auditoria WHERE usuario_id = ? AND acao = 'login'", [$id]);
    $u['bloqueado'] = limite_bloqueado('login:conta:id:' . $id) || limite_bloqueado('reauth:' . $id)
        || array_filter(admin_ips_recentes($id), fn($ip) => limite_bloqueado('login:conta-ip:id:' . $id . '|' . $ip)) !== [];
    $u['e_admin'] = in_array(normalizar_email((string) $u['email']), admin_emails(), true);
    return $u;
}

/** IPs (agrupados como nos limites) das tentativas de login recentes da conta. */
function admin_ips_recentes(int $id): array
{
    $ips = db_linhas(
        "SELECT DISTINCT ip FROM auditoria
          WHERE usuario_id = ? AND acao IN ('login_falhou','login_bloqueado','login') AND ip IS NOT NULL
            AND criado_em >= NOW() - INTERVAL 1 DAY LIMIT 50",
        [$id]
    );
    return array_values(array_unique(array_map(fn($l) => ip_para_limite((string) $l['ip']), $ips)));
}

/** Ações do próprio admin (registro do admin). */
function admin_registro(int $admin_id, int $limite = 100): array
{
    return db_linhas(
        "SELECT acao, detalhes, ip, criado_em FROM auditoria
          WHERE usuario_id = ? AND acao LIKE 'adm\\_%' ORDER BY id DESC LIMIT " . max(1, min(500, $limite)),
        [$admin_id]
    );
}

/** Situação do sistema (sem dados de usuários além do que já está nos logs, que mascaram e-mails). */
function admin_saude(): array
{
    $logs = __DIR__ . '/../storage/logs';
    $app = $logs . '/app-' . date('Y-m') . '.log';
    $cauda = function (string $arq, int $n): array {
        if (!is_file($arq) || is_link($arq) || !is_readable($arq)) {
            return [];
        }
        $tam = filesize($arq);
        $h = fopen($arq, 'rb');
        fseek($h, max(0, $tam - 65536));
        $linhas = explode("\n", rtrim((string) stream_get_contents($h)));
        fclose($h);
        return array_slice($linhas, -$n);
    };
    $app_linhas = $cauda($app, 400);
    // Mensagens do banco e do PHP podem citar valores digitados por usuários ("Duplicate entry 'Mercado-12'"):
    // na tela, o conteúdo entre aspas vira "…".
    $limpar = fn(array $linhas): array => array_map(fn($l) => (string) preg_replace(['/\'[^\']*\'/u', '/"[^"]*"/u'], ["'…'", '"…"'], $l), $linhas);
    return [
        'php' => PHP_VERSION,
        'banco' => (string) db_valor('SELECT VERSION()'),
        'gatilhos' => (int) db_valor("SELECT COUNT(*) FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA = DATABASE() AND TRIGGER_NAME LIKE 'trg\\_%\\_sem\\_delete'"),
        'mail_modo' => config('MAIL_MODO') . (config('MAIL_MODO') === 'smtp' && config('SMTP_PROVEDOR') !== '' ? ' (' . config('SMTP_PROVEDOR') . ')' : ''),
        'cron_web' => config('CRON_WEB') === '1',
        'tarefa_diaria' => is_readable(TAREFA_DIARIA_MARCA) ? trim((string) file_get_contents(TAREFA_DIARIA_MARCA)) : null,
        'storage_gravavel' => is_writable($logs),
        'falhas_email_mes' => count(array_filter($app_linhas, fn($l) => str_contains($l, 'E-MAIL falhou'))),
        'app_log' => $limpar(array_slice($app_linhas, -40)),
        'php_erros' => $limpar($cauda($logs . '/php-erros.log', 20)),
    ];
}

// ======================================================================= ações

/** Carrega a conta alvo e recusa ações em contas de administrador ou inexistentes. */
function admin_alvo(int $id, array $admin): array
{
    $u = admin_conta($id);
    if (!$u) {
        throw new DomainException('Conta não encontrada.');
    }
    if ((int) $u['id'] === (int) $admin['id'] || $u['e_admin']) {
        throw new DomainException('Contas de administrador não podem ser alteradas por aqui.');
    }
    return $u;
}

/** Registra a ação: no registro do admin (com IP) e em "Meus acessos" da pessoa (sem o IP do admin). */
function admin_registrar(array $admin, string $acao_admin, string $acao_alvo, int $alvo, array $detalhes = []): void
{
    auditar($acao_admin, ['conta' => $alvo] + $detalhes, (int) $admin['id']);
    db_inserir(
        'INSERT INTO auditoria (usuario_id, acao, detalhes, ip, user_agent) VALUES (?, ?, ?, NULL, ?)',
        [$alvo, $acao_alvo, $detalhes ? json_encode($detalhes, JSON_UNESCAPED_UNICODE) : null, 'Administrador do Somalto']
    );
}

/** "f***@dominio.com": o suficiente para reconhecer o endereço sem expô-lo inteiro. */
function admin_mascarar_email(string $email): string
{
    return (string) preg_replace('/^(.).*(@.*)$/u', '$1***$2', $email);
}

function admin_motivo(string $motivo): string
{
    $motivo = trim(preg_replace('/\s+/', ' ', $motivo));
    if (mb_strlen($motivo) < 5 || mb_strlen($motivo) > 200) {
        throw new DomainException('Descreva o motivo (5 a 200 caracteres).');
    }
    return $motivo;
}

function admin_suspender(array $admin, int $id, string $motivo): void
{
    $motivo = admin_motivo($motivo);
    $u = admin_alvo($id, $admin);
    if ($u['status'] !== 'ativo') {
        throw new DomainException('Só contas ativas podem ser suspensas.');
    }
    if (db_alterar("UPDATE usuarios SET status = 'suspenso', versao_sessao = versao_sessao + 1 WHERE id = ? AND status = 'ativo'", [$id]) !== 1) {
        throw new DomainException('A situação da conta mudou. Recarregue a página.');
    }
    admin_registrar($admin, 'adm_suspendeu', 'admin_conta_suspensa', $id, ['motivo' => $motivo]);
}

function admin_reativar(array $admin, int $id): void
{
    $u = admin_alvo($id, $admin);
    if ($u['status'] !== 'suspenso') {
        throw new DomainException('Só contas suspensas podem ser reativadas.');
    }
    // Reativa com sessões e links pendentes zerados (a suspensão pode ter sido por suspeita de invasão).
    if (db_alterar("UPDATE usuarios SET status = 'ativo', versao_sessao = versao_sessao + 1 WHERE id = ? AND status = 'suspenso'", [$id]) !== 1) {
        throw new DomainException('A situação da conta mudou. Recarregue a página.');
    }
    db_alterar('UPDATE tokens_email SET usado_em = NOW() WHERE usuario_id = ? AND usado_em IS NULL', [$id]);
    admin_registrar($admin, 'adm_reativou', 'admin_conta_reativada', $id);
}

/**
 * Troca de e-mail a pedido da pessoa (LGPD, Art. 18, III), feita com CARÊNCIA para o admin nunca conseguir
 * tomar a conta (o e-mail é a credencial de recuperação; auditoria run-4):
 *  - o pedido fica pendente por ADMIN_EMAIL_CARENCIA_DIAS; o e-mail da conta não muda nesse período, então a
 *    redefinição de senha continua indo para o endereço atual;
 *  - o endereço atual recebe um link para cancelar (token "cancelar_email");
 *  - sem cancelamento, a tarefa diária aplica a troca (email_pendente_aplicar), derruba as sessões e manda o link
 *    de confirmação ao novo endereço.
 */
function admin_trocar_email(array $admin, int $id, string $novo): void
{
    $u = admin_alvo($id, $admin);
    if ($u['status'] === 'encerrado') {
        throw new DomainException('Conta encerrada não pode ter o e-mail alterado.');
    }
    $novo = normalizar_email($novo);
    if (!filter_var($novo, FILTER_VALIDATE_EMAIL) || mb_strlen($novo) > 190 || str_ends_with($novo, '.invalid')) {
        throw new DomainException('Informe um e-mail válido.');
    }
    if ($novo === normalizar_email((string) $u['email'])) {
        throw new DomainException('O novo e-mail é igual ao atual.');
    }
    if (in_array($novo, admin_emails(), true)) {
        throw new DomainException('Este e-mail é reservado.');
    }
    $antigo = (string) $u['email'];
    db_transacao(function () use ($id, $novo) {
        if (db_valor('SELECT id FROM usuarios WHERE (email = ? OR email_pendente = ?) AND id <> ?', [$novo, $novo, $id])) {
            throw new DomainException('Já existe outra conta com esse e-mail.');
        }
        db_alterar('UPDATE usuarios SET email_pendente = ?, email_pendente_ate = NOW() + INTERVAL ' . ADMIN_EMAIL_CARENCIA_DIAS . ' DAY WHERE id = ?', [$novo, $id]);
    });
    $ate = (string) db_valor('SELECT email_pendente_ate FROM usuarios WHERE id = ?', [$id]);
    auditar('adm_pediu_troca_email', ['conta' => $id, 'de' => admin_mascarar_email($antigo), 'para' => admin_mascarar_email($novo),
        'para_hash' => substr(hash('sha256', $novo), 0, 16)], (int) $admin['id']);
    db_inserir('INSERT INTO auditoria (usuario_id, acao, detalhes, ip, user_agent) VALUES (?, ?, ?, NULL, ?)',
        [$id, 'admin_email_troca_pedida', json_encode(['para' => admin_mascarar_email($novo), 'vale_em' => $ate]), 'Administrador do Somalto']);
    $token = token_criar($id, 'cancelar_email');
    $link = email_url('cancelar_troca_email.php?token=' . rawurlencode($token));
    $data = data_hora_br($ate);
    $html = email_layout('Pedido de troca do seu e-mail no Somalto',
        '<p>Recebemos, pelo canal de privacidade, um pedido para trocar o e-mail da sua conta no Somalto para <strong>'
        . e(admin_mascarar_email($novo)) . '</strong>.</p>'
        . '<p>Se foi você, não precisa fazer nada: a troca vale em <strong>' . e($data) . '</strong>.</p>'
        . '<p><strong>Se não foi você, cancele agora</strong> (o link vale até essa data):</p>'
        . email_botao($link, 'Cancelar a troca de e-mail'));
    $avisado = enviar_email($antigo, 'Somalto: pedido de troca do e-mail da sua conta', $html,
        'Recebemos um pedido para trocar o e-mail da sua conta no Somalto para ' . admin_mascarar_email($novo) . ".\n"
        . "Se foi você, não precisa fazer nada: a troca vale em $data.\n"
        . "Se NÃO foi você, cancele agora: $link\n");
    if (!$avisado) {
        auditar('adm_aviso_email_falhou', ['conta' => $id], (int) $admin['id']);
    }
}

/** Cancela um pedido de troca de e-mail pendente (pelo admin). */
function admin_cancelar_troca_email(array $admin, int $id): void
{
    admin_alvo($id, $admin);
    if (db_alterar('UPDATE usuarios SET email_pendente = NULL, email_pendente_ate = NULL WHERE id = ? AND email_pendente IS NOT NULL', [$id]) !== 1) {
        throw new DomainException('Não há troca de e-mail pendente nesta conta.');
    }
    db_alterar("UPDATE tokens_email SET usado_em = NOW() WHERE usuario_id = ? AND tipo = 'cancelar_email' AND usado_em IS NULL", [$id]);
    admin_registrar($admin, 'adm_cancelou_troca_email', 'admin_email_troca_cancelada', $id);
}

/** Cancela a troca pendente pelo link enviado ao endereço atual. Devolve true se cancelou. */
function email_pendente_cancelar_por_token(string $token): bool
{
    $id = token_consumir($token, 'cancelar_email');
    if ($id === null) {
        return false;
    }
    db_alterar('UPDATE usuarios SET email_pendente = NULL, email_pendente_ate = NULL WHERE id = ?', [$id]);
    auditar('email_troca_cancelada', [], $id);
    return true;
}

/**
 * Tarefa diária: aplica as trocas de e-mail cuja carência terminou sem cancelamento. O novo endereço fica sem
 * confirmação, as sessões caem e os links pendentes deixam de valer. Devolve quantas trocas aplicou.
 */
function email_pendente_aplicar(): int
{
    $n = 0;
    foreach (db_linhas("SELECT id, email, email_pendente FROM usuarios WHERE email_pendente IS NOT NULL AND email_pendente_ate <= NOW()
                          AND status IN ('ativo','suspenso') LIMIT 100") as $u) {
        $ok = db_transacao(function () use ($u) {
            if (db_valor('SELECT id FROM usuarios WHERE email = ? AND id <> ?', [$u['email_pendente'], (int) $u['id']])) {
                db_alterar('UPDATE usuarios SET email_pendente = NULL, email_pendente_ate = NULL WHERE id = ?', [(int) $u['id']]);
                return false; // outro cadastro ocupou o endereço durante a carência
            }
            db_alterar('UPDATE usuarios SET email = email_pendente, email_pendente = NULL, email_pendente_ate = NULL, email_confirmado_em = NULL,
                               versao_sessao = versao_sessao + 1 WHERE id = ? AND email_pendente IS NOT NULL', [(int) $u['id']]);
            db_alterar('UPDATE tokens_email SET usado_em = NOW() WHERE usuario_id = ? AND usado_em IS NULL', [(int) $u['id']]);
            return true;
        });
        auditar($ok ? 'email_troca_aplicada' : 'email_troca_descartada', [], (int) $u['id']);
        if ($ok) {
            $n++;
            try {
                enviar_confirmacao_email((int) $u['id']);
            } catch (DomainException $e) {
                // limite de envios: a pessoa pode pedir de novo
            }
        }
    }
    return $n;
}

function admin_encerrar(array $admin, int $id, string $motivo): void
{
    $motivo = admin_motivo($motivo);
    $u = admin_alvo($id, $admin);
    if ($u['status'] === 'encerrado') {
        throw new DomainException('A conta já está encerrada.');
    }
    // "Reserva" o encerramento com um UPDATE condicional: dois envios simultâneos não encerram duas vezes.
    if (db_alterar("UPDATE usuarios SET status = 'encerrado', encerrado_em = COALESCE(encerrado_em, NOW()), versao_sessao = versao_sessao + 1
                     WHERE id = ? AND status <> 'encerrado'", [$id]) !== 1) {
        throw new DomainException('A conta já está encerrada.');
    }
    admin_registrar($admin, 'adm_encerrou', 'admin_conta_encerrada', $id, ['motivo' => $motivo]);
    conta_anonimizar($id);
    encerramento_registrar($id);
}

/** Remove os bloqueios de tentativas (login e confirmação de senha) da conta. */
function admin_desbloquear(array $admin, int $id): void
{
    admin_alvo($id, $admin);
    limite_zerar('login:conta:id:' . $id);
    limite_zerar('reauth:' . $id);
    foreach (admin_ips_recentes($id) as $ip) {
        limite_zerar('login:conta-ip:id:' . $id . '|' . $ip);
    }
    admin_registrar($admin, 'adm_desbloqueou', 'admin_desbloqueio', $id);
}

function admin_reenviar_confirmacao(array $admin, int $id): void
{
    $u = admin_alvo($id, $admin);
    if ($u['status'] !== 'ativo' || $u['email_confirmado_em'] !== null) {
        throw new DomainException('Só contas ativas com e-mail ainda não confirmado.');
    }
    enviar_confirmacao_email($id);
    admin_registrar($admin, 'adm_reenviou_confirmacao', 'admin_confirmacao_reenviada', $id);
}
