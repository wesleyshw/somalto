<?php
/**
 * Funções utilitárias: escape, dinheiro (em centavos), datas, entrada, flash, redirecionamento,
 * IP do cliente e auditoria.
 *
 * Erros de regra de negócio: lance DomainException('mensagem para o usuário').
 * As páginas capturam DomainException e mostram a mensagem; qualquer outra exceção é erro interno.
 */

/** Escapa texto para HTML (use em TODA saída). */
function e($valor): string
{
    return htmlspecialchars((string) $valor, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/** Primeira palavra do nome (para o menu): "Maria da Silva" → "Maria". Vazio se não houver nome. */
function primeiro_nome(?string $nome): string
{
    $partes = preg_split('/\s+/u', trim((string) $nome), 2, PREG_SPLIT_NO_EMPTY);
    return $partes[0] ?? '';
}

// ---------------------------------------------------------------- dinheiro

/**
 * Converte texto para centavos (int). Aceita "1.234,56", "1234,56", "1234.56", "1234" e
 * o formato do banco "1234.56". Retorna null se inválido.
 */
function dinheiro_para_centavos($texto): ?int
{
    if (is_int($texto)) {
        return $texto * 100;
    }
    $t = trim(str_replace(['R$', ' ', "\u{00A0}"], '', (string) $texto));
    if ($t === '') {
        return null;
    }
    $negativo = false;
    if ($t[0] === '-') {
        $negativo = true;
        $t = substr($t, 1);
    }
    if (preg_match('/^\d{1,3}(\.\d{3})+(,\d{1,2})?$/', $t) || preg_match('/^\d+(,\d{1,2})?$/', $t)) {
        // formato brasileiro
        $t = str_replace('.', '', $t);
        $partes = explode(',', $t);
    } elseif (preg_match('/^\d+(\.\d{1,2})?$/', $t)) {
        $partes = explode('.', $t);
    } else {
        return null;
    }
    $inteiro = ltrim($partes[0], '0');
    if (strlen($inteiro) > 12) {
        return null; // limite de 999 bilhões
    }
    $cent = isset($partes[1]) ? str_pad($partes[1], 2, '0') : '00';
    $valor = ((int) ($inteiro === '' ? '0' : $inteiro)) * 100 + (int) $cent;
    return $negativo ? -$valor : $valor;
}

/** Centavos -> "1234.56" para gravar em DECIMAL. */
function centavos_para_db(int $centavos): string
{
    $sinal = $centavos < 0 ? '-' : '';
    $abs = abs($centavos);
    return sprintf('%s%d.%02d', $sinal, intdiv($abs, 100), $abs % 100);
}

/** Valor do banco ("1234.56") -> centavos. */
function db_para_centavos($valor): int
{
    return dinheiro_para_centavos((string) $valor) ?? 0;
}

/** Formata para exibição: "R$ 1.234,56". Aceita centavos (int) ou valor do banco (string). */
function moeda($valor): string
{
    $c = is_int($valor) ? $valor : db_para_centavos($valor);
    $sinal = $c < 0 ? '-' : '';
    $abs = abs($c);
    return $sinal . 'R$ ' . number_format(intdiv($abs, 100), 0, ',', '.') . ',' . sprintf('%02d', $abs % 100);
}

/** Centavos -> "1234,56" para preencher campos de formulário. */
function centavos_para_campo(int $c): string
{
    return number_format($c / 100, 2, ',', '.');
}

// ---------------------------------------------------------------- datas

function hoje(): string
{
    return date('Y-m-d');
}

/** "2026-11-16" -> "16/11/2026". */
function data_br(?string $data): string
{
    if (!$data) {
        return '';
    }
    $d = DateTime::createFromFormat('Y-m-d', substr($data, 0, 10));
    return $d ? $d->format('d/m/Y') : '';
}

/** "2026-11-16 10:20:00" -> "16/11/2026 10:20". */
function data_hora_br(?string $data): string
{
    if (!$data) {
        return '';
    }
    $d = DateTime::createFromFormat('Y-m-d H:i:s', $data);
    return $d ? $d->format('d/m/Y H:i') : '';
}

/** Valida data "Y-m-d" (campo <input type=date>). Retorna a data ou null. */
function validar_data($texto): ?string
{
    $t = trim((string) $texto);
    $d = DateTime::createFromFormat('!Y-m-d', $t);
    if (!$d || $d->format('Y-m-d') !== $t) {
        return null;
    }
    $ano = (int) $d->format('Y');
    if ($ano < 1990 || $ano > 2100) {
        return null;
    }
    return $t;
}

/** Último dia do mês de "Y-m". */
function ultimo_dia_mes(int $ano, int $mes): int
{
    return (int) (new DateTime(sprintf('%04d-%02d-01', $ano, $mes)))->format('t');
}

/** Data no mês ($ano,$mes) com o dia desejado limitado ao fim do mês. */
function data_no_mes(int $ano, int $mes, int $dia): string
{
    $dia = max(1, min($dia, ultimo_dia_mes($ano, $mes)));
    return sprintf('%04d-%02d-%02d', $ano, $mes, $dia);
}

/** Avança $meses a partir de $data mantendo o dia preferido ($dia). */
function somar_meses(string $data, int $meses, int $dia): string
{
    $d = new DateTime($data);
    $ano = (int) $d->format('Y');
    $mes = (int) $d->format('n') + $meses;
    $ano += intdiv($mes - 1, 12);
    $mes = (($mes - 1) % 12) + 1;
    return data_no_mes($ano, $mes, $dia);
}

/** Dias corridos de $de até $ate (positivo se $ate depois). */
function dias_entre(string $de, string $ate): int
{
    $a = new DateTime($de);
    $b = new DateTime($ate);
    return (int) $a->diff($b)->format('%r%a');
}

// ---------------------------------------------------------------- entrada

function metodo_post(): bool
{
    return ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
}

/** Garante UTF-8 válido (bytes inválidos viram U+FFFD) e remove caracteres de controle, exceto quebra de linha e tab. */
function texto_utf8(string $v): string
{
    $v = mb_check_encoding($v, 'UTF-8') ? $v : mb_scrub($v, 'UTF-8');
    return (string) preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $v);
}

/** Texto de $_POST, aparado, com tamanho máximo. */
function post(string $chave, int $max = 1000): string
{
    $v = $_POST[$chave] ?? '';
    if (!is_string($v)) {
        return '';
    }
    return mb_substr(trim(texto_utf8($v)), 0, $max);
}

/** Texto de $_GET, aparado, com tamanho máximo. */
function get(string $chave, int $max = 200): string
{
    $v = $_GET[$chave] ?? '';
    if (!is_string($v)) {
        return '';
    }
    return mb_substr(trim(texto_utf8($v)), 0, $max);
}

/** Inteiro positivo de $_GET/$_POST (ou 0). */
function id_param(string $chave): int
{
    $v = $_POST[$chave] ?? $_GET[$chave] ?? '';
    if (!is_string($v) || !preg_match('/^[1-9]\d{0,9}$/', $v)) {
        return 0;
    }
    return (int) $v;
}

// ---------------------------------------------------------------- navegação

/** Mensagem exibida na próxima página. Tipos: sucesso | erro | aviso | info. */
function flash(string $tipo, string $mensagem): void
{
    $_SESSION['flash'][] = ['tipo' => $tipo, 'mensagem' => $mensagem];
}

function flash_obter(): array
{
    $m = $_SESSION['flash'] ?? [];
    unset($_SESSION['flash']);
    return $m;
}

/**
 * Aceita apenas destinos internos no formato "pagina.php" ou "pagina.php?query".
 * Qualquer outra coisa vira $padrao (evita redirecionamento aberto).
 */
function url_interna_segura(string $url, string $padrao = 'painel.php'): string
{
    if (preg_match('/^[a-z][a-z0-9_]*\.php(\?[A-Za-z0-9_=&%.\-]*)?(#[a-z0-9\-]{1,40})?$/', $url)) {
        return $url;
    }
    return $padrao;
}

/** Redireciona para uma página interna (relativa) e encerra. */
function redirecionar(string $url): void
{
    header('Location: ' . url_interna_segura($url, 'index.php'), true, 303);
    exit;
}

/** Responde com erro HTTP simples e encerra. */
function abortar(int $codigo, string $mensagem): void
{
    http_response_code($codigo);
    $titulo = $codigo === 404 ? 'Não encontrado' : ($codigo === 403 ? 'Acesso negado' : 'Erro');
    $ativo = ''; // variáveis locais são vistas pelos templates incluídos abaixo
    $logado = function_exists('usuario_atual') && usuario_atual() !== null;
    require __DIR__ . '/../templates/' . ($logado ? 'cabecalho.php' : 'cabecalho_publico.php');
    echo '<section class="cartao vazio"><h1>' . e($titulo) . '</h1><p>' . e($mensagem) . '</p>'
        . '<p><a class="botao" href="index.php">Voltar ao início</a></p></section>';
    require __DIR__ . '/../templates/' . ($logado ? 'rodape.php' : 'rodape_publico.php');
    exit;
}

// ---------------------------------------------------------------- cliente e auditoria

/**
 * true se $ip estiver em PROXY_CONFIAVEL (lista separada por vírgulas de IPs ou faixas CIDR,
 * ex.: "127.0.0.1, 10.0.0.0/8, 2400:cb00::/32").
 */
function ip_e_proxy_confiavel(string $ip): bool
{
    return ip_na_lista($ip, (string) config('PROXY_CONFIAVEL'));
}

/** $ip pertence a algum item da lista "IP, IP/prefixo, ..."? Itens inválidos são ignorados. */
function ip_na_lista(string $ip, string $lista): bool
{
    $bin = @inet_pton($ip);
    if ($bin === false) {
        return false;
    }
    foreach (array_filter(array_map('trim', explode(',', $lista))) as $item) {
        [$rede, $bits] = array_pad(explode('/', $item, 2), 2, null);
        $rede_bin = @inet_pton($rede);
        if ($rede_bin === false || strlen($rede_bin) !== strlen($bin)) {
            continue;
        }
        // Prefixo inválido ("10.0.0.0/", "/x", "/99") é ignorado: nunca vira /0 (confiar em todos).
        if ($bits !== null && (!preg_match('/^\d{1,3}$/', $bits) || (int) $bits > strlen($bin) * 8)) {
            continue;
        }
        $bits = $bits === null ? strlen($bin) * 8 : (int) $bits;
        $bytes = intdiv($bits, 8);
        $resto = $bits % 8;
        if (substr($bin, 0, $bytes) !== substr($rede_bin, 0, $bytes)) {
            continue;
        }
        if ($resto === 0 || ((ord($bin[$bytes]) ^ ord($rede_bin[$bytes])) & (0xFF << (8 - $resto)) & 0xFF) === 0) {
            return true;
        }
    }
    return false;
}

/**
 * IP do cliente. Só considera X-Forwarded-For quando a conexão vem de um proxy confiável;
 * nesse caso percorre a lista da direita para a esquerda e devolve o primeiro IP que não é proxy.
 * (No Nginx, prefira o módulo real_ip, que já entrega o IP correto em REMOTE_ADDR.)
 */
function ip_cliente(): string
{
    $remoto = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
    if (!ip_e_proxy_confiavel($remoto) || empty($_SERVER['HTTP_X_FORWARDED_FOR'])) {
        return $remoto;
    }
    $partes = array_reverse(array_map('trim', explode(',', (string) $_SERVER['HTTP_X_FORWARDED_FOR'])));
    foreach ($partes as $ip) {
        if (!filter_var($ip, FILTER_VALIDATE_IP)) {
            return $remoto;
        }
        if (!ip_e_proxy_confiavel($ip)) {
            return $ip;
        }
    }
    return $remoto;
}

/**
 * Registra um evento na tabela auditoria. Nunca interrompe o fluxo principal.
 * $usuario_id omitido = usuário da sessão; null (ou 0) = evento anônimo; >0 = usuário informado.
 */
function auditar(string $acao, array $detalhes = [], ?int $usuario_id = 0): void
{
    if ($usuario_id === 0) {
        $usuario_id = null;
    }
    if (func_num_args() < 3 && isset($_SESSION['usuario_id'])) {
        $usuario_id = (int) $_SESSION['usuario_id'];
    }
    try {
        db_inserir(
            'INSERT INTO auditoria (usuario_id, acao, detalhes, ip, user_agent) VALUES (?, ?, ?, ?, ?)',
            [
                $usuario_id,
                mb_substr($acao, 0, 60),
                $detalhes ? json_encode($detalhes, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_PARTIAL_OUTPUT_ON_ERROR) : null,
                PHP_SAPI === 'cli' ? 'cli' : ip_cliente(),
                PHP_SAPI === 'cli' ? 'cli' : mb_substr(texto_utf8((string) ($_SERVER['HTTP_USER_AGENT'] ?? '')), 0, 255),
            ]
        );
    } catch (Throwable $erro) {
        registrar_log('auditoria falhou: ' . $erro->getMessage());
    }
}

/** Grava linha em storage/logs/app.log. */
function registrar_log(string $mensagem): void
{
    $arquivo = __DIR__ . '/../storage/logs/app-' . date('Y-m') . '.log';
    if (is_link($arquivo)) {
        return; // nunca escrever por um link simbólico (poderia apontar para fora de storage/)
    }
    @file_put_contents($arquivo, '[' . date('Y-m-d H:i:s') . '] ' . $mensagem . PHP_EOL, FILE_APPEND | LOCK_EX);
}

/** Rótulos para exibição. */
function rotulo(string $grupo, string $valor): string
{
    $mapa = [
        'tipo_fonte' => [
            'salario' => 'Salário', 'aluguel' => 'Aluguel', 'autonomo' => 'Autônomo',
            'investimento' => 'Investimento', 'beneficio' => 'Benefício', 'outro' => 'Outro',
        ],
        'tipo_mov' => [
            'saldo_inicial' => 'Saldo inicial', 'recebimento' => 'Recebimento',
            'pagamento' => 'Pagamento', 'estorno' => 'Estorno',
        ],
        'status' => [
            'ativa' => 'Ativa', 'inativa' => 'Inativa', 'pendente' => 'Pendente',
            'liquidada' => 'Liquidada', 'cancelada' => 'Cancelada', 'efetivada' => 'Efetivada',
            'prevista' => 'Prevista', 'estornada' => 'Estornada', 'ativo' => 'Ativo', 'suspenso' => 'Suspenso', 'encerrado' => 'Encerrado',
        ],
    ];
    return $mapa[$grupo][$valor] ?? $valor;
}
