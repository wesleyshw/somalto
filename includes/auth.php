<?php
/**
 * Autenticação (RF01, RF02), reautenticação para operações críticas (RNF01) e
 * isolamento por usuário (RNF05: use sempre uid() nas consultas).
 */

const SENHA_MINIMA = 8;
const SENHA_MAXIMA = 72; // limite do bcrypt
const CATEGORIAS_PADRAO = ['Alimentação', 'Moradia', 'Transporte', 'Saúde', 'Educação', 'Lazer', 'Contas e serviços', 'Outros'];

/** Usuário logado (linha de usuarios) ou null. Cache por requisição. */
function usuario_atual(bool $recarregar = false): ?array
{
    static $cache = false;
    if ($recarregar) {
        $cache = false;
    }
    if ($cache !== false) {
        return $cache;
    }
    $cache = null;
    if (!empty($_SESSION['usuario_id'])) {
        $u = db_linha(
            "SELECT id, nome, email, saldo, onboarding_concluido, email_confirmado_em, lembrete_email, demo,
                    status, versao_sessao, criado_em
               FROM usuarios WHERE id = ? AND status = 'ativo'",
            [(int) $_SESSION['usuario_id']]
        );
        if ($u && (int) $u['versao_sessao'] === (int) ($_SESSION['versao_sessao'] ?? -1)) {
            $cache = $u;
        } else {
            encerrar_sessao();
            session_start();
        }
    }
    return $cache;
}

/** Id do usuário logado (só chame depois de exigir_login()). */
function uid(): int
{
    return (int) (usuario_atual()['id'] ?? 0);
}

/** Exige login; sem sessão válida vai para login.php (guardando o destino). */
function exigir_login(): array
{
    $u = usuario_atual();
    if ($u === null) {
        $destino = basename((string) ($_SERVER['SCRIPT_NAME'] ?? 'painel.php'));
        $qs = (string) ($_SERVER['QUERY_STRING'] ?? '');
        $volta = url_interna_segura($destino . ($qs !== '' ? '?' . $qs : ''), 'painel.php');
        redirecionar('login.php?volta=' . rawurlencode($volta));
    }
    return $u;
}

/**
 * Exige login E onboarding concluído (saldo inicial ou fonte de renda primária).
 * Use em todas as páginas internas, exceto onboarding/perfil/sair.
 */
function exigir_usuario_pronto(): array
{
    $u = exigir_login();
    // Conta de administrador é só de administração: sem configuração inicial nem telas financeiras.
    if (function_exists('e_admin') && e_admin($u)) {
        redirecionar('admin.php');
    }
    if (!(int) $u['onboarding_concluido']) {
        redirecionar('onboarding.php');
    }
    return $u;
}

/** Valida a força mínima da senha. Retorna mensagem de erro ou null. */
function validar_nova_senha(string $senha, string $email = '', string $nome = ''): ?string
{
    $tam = strlen($senha);
    if ($tam < SENHA_MINIMA) {
        return 'A senha deve ter pelo menos ' . SENHA_MINIMA . ' caracteres.';
    }
    if ($tam > SENHA_MAXIMA) {
        return 'A senha deve ter no máximo ' . SENHA_MAXIMA . ' bytes.';
    }
    if (!preg_match('/[A-Za-z]/', $senha) || !preg_match('/\d/', $senha)) {
        return 'A senha deve ter letras e números.';
    }
    $baixa = mb_strtolower($senha);
    $usuario_email = mb_strtolower(strstr($email, '@', true) ?: '');
    $primeiro_nome = mb_strtolower(explode(' ', trim($nome))[0] ?? '');
    if (mb_strlen($primeiro_nome) >= 4 && str_contains($baixa, $primeiro_nome)) {
        return 'A senha não pode conter o seu nome.';
    }
    if (($usuario_email !== '' && strlen($usuario_email) >= 4 && str_contains($baixa, $usuario_email))
        || in_array($baixa, ['12345678', 'senha123', 'password1', 'abcd1234', 'qwerty123'], true)) {
        return 'Escolha uma senha menos previsível.';
    }
    return null;
}

function hash_senha(string $senha): string
{
    return password_hash($senha, PASSWORD_DEFAULT);
}

function normalizar_email(string $email): string
{
    return mb_strtolower(trim($email));
}

/**
 * Cadastra usuário (RF01) e cria as categorias padrão. Retorna o id.
 * Lança DomainException com mensagem amigável.
 */
function cadastrar_usuario(string $nome, string $email, string $senha): int
{
    $nome = trim(preg_replace('/\s+/', ' ', $nome));
    $email = normalizar_email($email);
    if (mb_strlen($nome) < 2 || mb_strlen($nome) > 120) {
        throw new DomainException('Informe seu nome (2 a 120 caracteres).');
    }
    // ".invalid" é reservado (RFC 2606) e o encerramento de conta usa "@anonimo.invalid": nunca aceitar no cadastro.
    if (!filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 190 || str_ends_with($email, '.invalid')) {
        throw new DomainException('Informe um e-mail válido.');
    }
    $erro = validar_nova_senha($senha, $email, $nome);
    if ($erro) {
        throw new DomainException($erro);
    }
    // Endereços de administrador não podem ser cadastrados pela web (alguém poderia ocupá-los antes do dono).
    // Crie a conta primeiro e só depois coloque o e-mail em ADMIN_EMAILS.
    if (function_exists('admin_emails') && in_array($email, admin_emails(), true)) {
        throw new DomainException('Não foi possível concluir o cadastro com esse e-mail. Se já tem conta, entre ou recupere a senha.');
    }
    return db_transacao(function () use ($nome, $email, $senha) {
        if (db_valor('SELECT id FROM usuarios WHERE email = ?', [$email])) {
            throw new DomainException('Não foi possível concluir o cadastro com esse e-mail. Se já tem conta, entre ou recupere a senha.');
        }
        $id = db_inserir(
            'INSERT INTO usuarios (nome, email, senha_hash, termos_versao, termos_aceitos_em) VALUES (?, ?, ?, ?, NOW())',
            [$nome, $email, hash_senha($senha), (string) config('TERMOS_VERSAO')]
        );
        foreach (CATEGORIAS_PADRAO as $cat) {
            db_inserir('INSERT INTO categorias (usuario_id, nome) VALUES (?, ?)', [$id, $cat]);
        }
        return $id;
    });
}

/** Coloca o usuário na sessão (novo ID de sessão). */
function abrir_sessao_usuario(array $u): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_regenerate_id(true);
    }
    $_SESSION = [];
    $_SESSION['usuario_id'] = (int) $u['id'];
    $_SESSION['versao_sessao'] = (int) $u['versao_sessao'];
    $_SESSION['inicio'] = time();
    $_SESSION['ultimo_acesso'] = time();
    $_SESSION['csrf'] = bin2hex(random_bytes(32));
    usuario_atual(true);
}

/**
 * Hash fictício usado quando o e-mail não existe, para o tempo de resposta ser igual ao de uma
 * conta real. É gerado com o algoritmo/custo atuais do PHP e guardado em storage/.
 */
function hash_ficticio(): string
{
    static $hash = null;
    if ($hash !== null) {
        return $hash;
    }
    $arquivo = __DIR__ . '/../storage/hash_ficticio.txt';
    $hash = is_readable($arquivo) ? trim((string) file_get_contents($arquivo)) : '';
    if ($hash === '' || password_needs_rehash($hash, PASSWORD_DEFAULT)) {
        $hash = password_hash(bin2hex(random_bytes(16)), PASSWORD_DEFAULT);
        @file_put_contents($arquivo, $hash, LOCK_EX);
    }
    return $hash;
}

/**
 * Login (RF02). Retorna null em sucesso ou a mensagem de erro (sempre genérica).
 * Limites (janela e bloqueio de 15 min):
 *  - 5 tentativas por conta e IP (quem erra num IP não bloqueia a vítima em outro IP);
 *  - 30 tentativas por conta, de qualquer IP (ataque distribuído);
 *  - 20 falhas por IP (IPv6 agrupado por /64).
 * As tentativas da conta são contadas ANTES de conferir a senha (reserva atômica), então
 * requisições em paralelo não passam do limite. A conta é identificada pelo id: variações do
 * e-mail que o banco considera iguais não geram contadores novos.
 */
function fazer_login(string $email, string $senha): ?string
{
    $email = normalizar_email($email);
    $generica = 'E-mail ou senha incorretos.';
    $bloqueado = 'Muitas tentativas. Aguarde 15 minutos e tente novamente.';
    $ip = ip_para_limite(ip_cliente());
    $chave_ip = 'login:ip:' . $ip;

    $u = null;
    if (filter_var($email, FILTER_VALIDATE_EMAIL) && mb_strlen($email) <= 190) {
        $u = db_linha('SELECT id, senha_hash, versao_sessao, status FROM usuarios WHERE email = ?', [$email]);
    }
    $conta = $u ? 'id:' . $u['id'] : 'email:' . $email;
    $chave_conta = 'login:conta:' . $conta;
    $chave_conta_ip = 'login:conta-ip:' . $conta . '|' . $ip;

    if (limite_bloqueado($chave_ip) || limite_bloqueado($chave_conta) || limite_bloqueado($chave_conta_ip)) {
        auditar('login_bloqueado', ['email' => mb_substr($email, 0, 190)], $u ? (int) $u['id'] : null);
        return $bloqueado;
    }
    if (limite_incrementar($chave_conta_ip, 5, 900, 900) > 5 || limite_incrementar($chave_conta, 30, 900, 900) > 30) {
        auditar('login_bloqueado', ['email' => mb_substr($email, 0, 190)], $u ? (int) $u['id'] : null);
        return $bloqueado;
    }

    // Confere mesmo quando o usuário não existe, para o tempo de resposta ser parecido.
    $ok = password_verify(substr($senha, 0, 4096), $u['senha_hash'] ?? hash_ficticio());

    if ($u && $ok && $u['status'] === 'suspenso') {
        // Só quem sabe a senha descobre que a conta está suspensa (não revela nada a terceiros).
        auditar('login_suspenso', [], (int) $u['id']);
        return 'Esta conta está suspensa. Para saber o motivo ou pedir a reativação, escreva para o canal de privacidade (veja a Política de Privacidade).';
    }
    if (!$u || !$ok || $u['status'] !== 'ativo') {
        limite_registrar($chave_ip, 20, 900, 900);
        auditar('login_falhou', ['email' => mb_substr($email, 0, 190)], $u ? (int) $u['id'] : null);
        return $generica;
    }

    if (password_needs_rehash($u['senha_hash'], PASSWORD_DEFAULT)) {
        db_alterar('UPDATE usuarios SET senha_hash = ? WHERE id = ?', [hash_senha($senha), (int) $u['id']]);
    }
    limite_zerar($chave_conta_ip);
    abrir_sessao_usuario($u);
    auditar('login', [], (int) $u['id']);
    return null;
}

function fazer_logout(): void
{
    if (isset($_SESSION['usuario_id'])) {
        auditar('logout');
    }
    encerrar_sessao();
}

/**
 * Confere a senha do usuário logado (RNF01). Conta falhas: 5 erros em 15 min bloqueiam
 * a reautenticação e encerram a sessão.
 */
function conferir_senha_atual(string $senha): bool
{
    $id = uid();
    $chave = 'reauth:' . $id;
    if (limite_bloqueado($chave)) {
        return false;
    }
    $hash = (string) db_valor('SELECT senha_hash FROM usuarios WHERE id = ?', [$id]);
    if ($hash !== '' && password_verify(substr($senha, 0, 4096), $hash)) {
        limite_zerar($chave);
        $_SESSION['reauth_ate'] = time() + (int) config('REAUTENTICACAO');
        return true;
    }
    auditar('senha_conferencia_falhou');
    if (limite_registrar($chave, 5, 900, 900)) {
        fazer_logout();
        session_start();
        flash('erro', 'Muitas tentativas de senha. Entre novamente em 15 minutos.');
        redirecionar('login.php');
    }
    return false;
}

/** true se a senha foi confirmada nos últimos minutos (REAUTENTICACAO). */
function senha_recente(): bool
{
    return (int) ($_SESSION['reauth_ate'] ?? 0) > time();
}

/**
 * Para páginas protegidas por senha (ex.: extrato): sem senha recente, manda para
 * confirmar_senha.php?volta=<esta página>.
 */
function exigir_senha_recente(): void
{
    if (!senha_recente()) {
        $destino = basename((string) ($_SERVER['SCRIPT_NAME'] ?? 'painel.php'));
        $qs = (string) ($_SERVER['QUERY_STRING'] ?? '');
        redirecionar('confirmar_senha.php?volta=' . rawurlencode(url_interna_segura($destino . ($qs !== '' ? '?' . $qs : ''))));
    }
}

/** Troca a senha do usuário logado e derruba as outras sessões (versao_sessao + 1). */
function trocar_senha(int $usuario_id, string $nova): void
{
    $u = db_linha('SELECT email, nome FROM usuarios WHERE id = ?', [$usuario_id]);
    $erro = validar_nova_senha($nova, (string) ($u['email'] ?? ''), (string) ($u['nome'] ?? ''));
    if ($erro) {
        throw new DomainException($erro);
    }
    db_transacao(function () use ($nova, $usuario_id) {
        db_alterar(
            'UPDATE usuarios SET senha_hash = ?, versao_sessao = versao_sessao + 1 WHERE id = ?',
            [hash_senha($nova), $usuario_id]
        );
        // Links de redefinição pendentes deixam de valer depois de qualquer troca de senha.
        db_alterar(
            "UPDATE tokens_email SET usado_em = NOW() WHERE usuario_id = ? AND tipo = 'redefinicao' AND usado_em IS NULL",
            [$usuario_id]
        );
    });
    auditar('senha_alterada', [], $usuario_id);
}
