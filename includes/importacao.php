<?php
/**
 * Importação de extrato bancário (OFX ou CSV) — alternativa gratuita ao Open Finance.
 *
 * Fluxo: importacao_ler() lê o arquivo (sem gravar nada) -> importacao_preparar() classifica
 * cada linha (nova, já importada, parecida com lançamento manual, anterior ao início do controle,
 * futura) -> o usuário revisa -> importacao_confirmar() grava tudo numa transação.
 *
 * Entrada do extrato = recebimento; saída = pagamento avulso (sem dívida), com categoria.
 * O arquivo não é guardado: só o hash dele e as linhas escolhidas.
 */

const IMPORTACAO_MAX_BYTES = 2 * 1024 * 1024;
const IMPORTACAO_MAX_LINHAS = 400; // cada linha usa 2 campos no formulário (max_input_vars padrão = 1000)

// ======================================================================= leitura do arquivo

/** Converte para UTF-8 (bancos ainda exportam em Windows-1252/ISO-8859-1) e tira o BOM. */
function importacao_texto(string $bruto): string
{
    if (str_starts_with($bruto, "\xEF\xBB\xBF")) {
        $bruto = substr($bruto, 3);
    }
    if (!mb_check_encoding($bruto, 'UTF-8')) {
        $bruto = mb_convert_encoding($bruto, 'UTF-8', 'Windows-1252');
    }
    return texto_utf8($bruto);
}

/**
 * Valor monetário do extrato -> centavos com sinal, ou null se não for número.
 * Aceita "1.234,56", "1,234.56", "-12.3", "R$ -12,30", "(12,30)", "12,30-", "+50".
 */
function importacao_valor(string $texto): ?int
{
    $t = str_replace(["R$", "\u{00A0}", ' '], '', trim($texto));
    $negativo = false;
    if (preg_match('/^\((.*)\)$/', $t, $m)) {
        $negativo = true;
        $t = $m[1];
    }
    if (str_ends_with($t, '-')) {
        $negativo = true;
        $t = substr($t, 0, -1);
    }
    if ($t !== '' && ($t[0] === '-' || $t[0] === '+')) {
        $negativo = $negativo || $t[0] === '-';
        $t = substr($t, 1);
    }
    if (!preg_match('/^\d[\d.,]*$/', $t)) {
        return null;
    }
    $pv = strrpos($t, ',');
    $pp = strrpos($t, '.');
    $dec = null; // posição do separador decimal
    if ($pv !== false && $pp !== false) {
        $dec = max($pv, $pp);
    } elseif ($pv !== false || $pp !== false) {
        $pos = $pv !== false ? $pv : $pp;
        $sep = $t[$pos];
        $depois = strlen($t) - $pos - 1;
        // Separador único seguido de 1 ou 2 dígitos = decimal; senão é milhar ("1.234").
        if (substr_count($t, $sep) === 1 && $depois >= 1 && $depois <= 2) {
            $dec = $pos;
        }
    }
    if ($dec === null) {
        $inteiro = preg_replace('/\D/', '', $t);
        $fracao = '00';
    } else {
        $inteiro = preg_replace('/\D/', '', substr($t, 0, $dec));
        $fracao = substr(str_pad(preg_replace('/\D/', '', substr($t, $dec + 1)), 2, '0'), 0, 2);
    }
    $inteiro = ltrim($inteiro, '0');
    if (strlen($inteiro) > 11) { // acima de R$ 99 bilhões: não é um lançamento real
        return null;
    }
    $c = (int) $inteiro * 100 + (int) $fracao;
    return $negativo ? -$c : $c;
}

/** Data do extrato -> "Y-m-d" ou null. Aceita 20261105[hhmmss...], 05/11/2026, 05/11/26, 2026-11-05, 05-11-2026, 05.11.2026. */
function importacao_data(string $texto): ?string
{
    $t = trim($texto);
    if (preg_match('/^(\d{4})(\d{2})(\d{2})/', $t, $m)) {
        return validar_data("$m[1]-$m[2]-$m[3]");
    }
    if (preg_match('/^(\d{4})-(\d{2})-(\d{2})/', $t, $m)) {
        return validar_data("$m[1]-$m[2]-$m[3]");
    }
    if (preg_match('#^(\d{1,2})[/.\-](\d{1,2})[/.\-](\d{2}|\d{4})$#', $t, $m)) {
        $ano = strlen($m[3]) === 2 ? '20' . $m[3] : $m[3];
        return validar_data(sprintf('%s-%02d-%02d', $ano, $m[2], $m[1]));
    }
    return null;
}

/** Descrição limpa (espaços, entidades do OFX), entre 2 e 160 caracteres. */
function importacao_descricao(string $texto): string
{
    $t = trim(preg_replace('/\s+/u', ' ', html_entity_decode($texto, ENT_QUOTES | ENT_XML1, 'UTF-8')));
    $t = mb_substr($t, 0, 160);
    return mb_strlen($t) < 2 ? 'Lançamento importado' : $t;
}

/** Minúsculas sem acento, para comparar cabeçalhos e descrições. */
function importacao_normalizar(string $t): string
{
    $t = mb_strtolower(trim($t));
    $t = strtr($t, [
        'á' => 'a', 'à' => 'a', 'â' => 'a', 'ã' => 'a', 'ä' => 'a', 'é' => 'e', 'ê' => 'e', 'è' => 'e', 'ë' => 'e',
        'í' => 'i', 'ì' => 'i', 'î' => 'i', 'ï' => 'i', 'ó' => 'o', 'ô' => 'o', 'õ' => 'o', 'ò' => 'o', 'ö' => 'o',
        'ú' => 'u', 'ù' => 'u', 'û' => 'u', 'ü' => 'u', 'ç' => 'c', 'ñ' => 'n',
    ]);
    return trim(preg_replace('/\s+/', ' ', $t));
}

/**
 * Chaves para aprender a categoria de um lançamento pelo "nome do estabelecimento":
 * tira números, datas, pontuação e palavras genéricas de extrato ("pix", "compra", "débito"...).
 * Devolve [chave com até 2 palavras, chave só com a 1ª palavra] (vazias se não sobrar nada útil).
 * Ex.: "IFOOD *IFD SAO PAULO 12/11" -> ["ifood ifd", "ifood"]; "Pix enviado - Maria Souza" -> ["maria souza", "maria"].
 */
function importacao_chaves_aprendizado(string $descricao): array
{
    static $genericas = ['pix', 'ted', 'doc', 'tef', 'transferencia', 'transf', 'enviado', 'enviada', 'recebido', 'recebida',
        'compra', 'compras', 'pagamento', 'pagto', 'pgto', 'pag', 'debito', 'credito', 'cartao', 'deb', 'cred', 'aut', 'autom',
        'automatico', 'no', 'na', 'nos', 'de', 'do', 'da', 'dos', 'das', 'em', 'via', 'ao', 'com', 'para', 'por', 'int', 'internet',
        'app', 'boleto', 'conta', 'qrcode', 'qr', 'ltda', 'sa', 'me', 'eireli', 'mei', 'cia'];
    $t = preg_replace('/[^a-z ]+/', ' ', importacao_normalizar($descricao));
    $palavras = array_values(array_filter(explode(' ', (string) $t), fn($w) => strlen($w) >= 3 && !in_array($w, $genericas, true)));
    if (!$palavras) {
        return ['', ''];
    }
    return [implode(' ', array_slice($palavras, 0, 2)), strlen($palavras[0]) >= 4 ? $palavras[0] : ''];
}

/**
 * Lê o conteúdo de um extrato. $inverter troca o sinal de todos os valores
 * (faturas de cartão em CSV costumam trazer gastos como positivos).
 * Retorna ['formato' => 'ofx'|'csv'|'pdf', 'linhas' => [[data, descricao, valor, id_banco, conta]], 'ignoradas' => n].
 */
function importacao_ler(string $bruto, bool $inverter = false): array
{
    if ($bruto === '' || strlen($bruto) > IMPORTACAO_MAX_BYTES) {
        throw new DomainException('Envie um arquivo de extrato com até 2 MB.');
    }
    if (str_starts_with(ltrim(substr($bruto, 0, 1024)), '%PDF-')) {
        $r = importacao_ler_pdf($bruto);
    } else {
        $texto = importacao_texto($bruto);
        $r = preg_match('/<OFX>|OFXHEADER/i', $texto) ? importacao_ler_ofx($texto) : importacao_ler_csv($texto);
    }
    if (!$r['linhas']) {
        throw new DomainException('Nenhum lançamento encontrado no arquivo. Confira se é o extrato em OFX ou CSV exportado pelo banco.');
    }
    importacao_conferir_teto(count($r['linhas']));
    foreach ($r['linhas'] as $l) {
        importacao_conferir_valor($l['valor']);
    }
    if ($inverter) {
        foreach ($r['linhas'] as &$l) {
            $l['valor'] = -$l['valor'];
        }
        unset($l);
    }
    return $r;
}

/** OFX 1.x (SGML, sem tags de fechamento nos campos) ou 2.x (XML). Lido por expressão regular: sem parser XML, sem entidades externas. */
function importacao_ler_ofx(string $texto): array
{
    $campo = function (string $bloco, string $tag): string {
        return preg_match('/<' . $tag . '>\s*([^<\r\n]*)/i', $bloco, $m) ? trim($m[1]) : '';
    };
    $conta = $campo($texto, 'BANKID') . '/' . $campo($texto, 'ACCTID');
    preg_match_all('/<STMTTRN>(.*?)(?=<\/STMTTRN>|<STMTTRN>|<\/BANKTRANLIST>|$)/is', $texto, $m);
    $linhas = [];
    $ignoradas = 0;
    foreach ($m[1] as $bloco) {
        $data = importacao_data($campo($bloco, 'DTPOSTED'));
        $valor = importacao_valor($campo($bloco, 'TRNAMT'));
        if ($data === null || $valor === null || $valor === 0) {
            $ignoradas++;
            continue;
        }
        $nome = $campo($bloco, 'NAME');
        $memo = $campo($bloco, 'MEMO');
        $desc = $memo !== '' ? $memo : $nome;
        if ($nome !== '' && $memo !== '' && importacao_normalizar($nome) !== importacao_normalizar($memo)) {
            $desc = $nome . ' — ' . $memo;
        }
        importacao_conferir_teto(count($linhas) + 1);
        $linhas[] = [
            'data' => $data, 'descricao' => importacao_descricao($desc), 'valor' => $valor,
            'id_banco' => mb_substr($campo($bloco, 'FITID'), 0, 255), 'conta' => $conta,
        ];
    }
    return ['formato' => 'ofx', 'linhas' => $linhas, 'ignoradas' => $ignoradas];
}

/** Papel de cada coluna do CSV pelo nome do cabeçalho. */
function importacao_colunas(array $cabecalho): array
{
    $cols = [];
    foreach ($cabecalho as $i => $nome) {
        $n = importacao_normalizar((string) $nome);
        $n = trim(preg_replace('/\(.*\)/', '', $n));
        if (str_contains($n, 'saldo')) {
            continue;
        }
        $papel = match (true) {
            (bool) preg_match('/^(data|date|dt)\b/', $n) => 'data',
            (bool) preg_match('/^(descricao|historico|title|titulo|lancamentos?|estabelecimento|memo|detalhes?|description|transacao|favorecido)\b/', $n) => 'descricao',
            (bool) preg_match('/^(valor|amount|value|quantia|montante)\b/', $n) => 'valor',
            (bool) preg_match('/^(credito|entrada)s?\b/', $n) => 'credito',
            (bool) preg_match('/^(debito|saida)s?\b/', $n) => 'debito',
            (bool) preg_match('/^(identificador|id|fitid)$/', $n) => 'id',
            default => null,
        };
        if ($papel === 'descricao') {
            $cols['descricao'][] = $i; // várias colunas de texto são unidas
        } elseif ($papel !== null && !isset($cols[$papel])) {
            $cols[$papel] = $i;
        }
    }
    return $cols;
}

/** Gerador de linhas do texto (\n, \r\n ou \r), sem dividir o arquivo inteiro de uma vez. */
function importacao_linhas_texto(string $texto): Generator
{
    $pos = 0;
    $len = strlen($texto);
    while ($pos < $len) {
        $fim = strcspn($texto, "\r\n", $pos);
        yield substr($texto, $pos, $fim);
        $pos += $fim;
        $pos += ($pos < $len && $texto[$pos] === "\r" && ($texto[$pos + 1] ?? '') === "\n") ? 2 : 1;
    }
}

/** Interrompe a leitura assim que o arquivo passa do máximo de lançamentos (não lê o resto). */
function importacao_conferir_teto(int $quantidade): void
{
    if ($quantidade > IMPORTACAO_MAX_LINHAS) {
        throw new DomainException('O arquivo tem mais de ' . IMPORTACAO_MAX_LINHAS . ' lançamentos, o máximo por importação. Exporte um período menor (ex.: um mês).');
    }
}

/** Valor de uma linha importada: mesmo teto do lançamento manual (R$ 999.999.999,99). */
function importacao_conferir_valor(int $valor): void
{
    if (abs($valor) > 99999999999) {
        throw new DomainException('O arquivo tem um lançamento acima de R$ 999.999.999,99, que o Somalto não aceita.');
    }
}

function importacao_ler_csv(string $texto): array
{
    // Lê linha a linha (sem montar um array com o arquivo inteiro).
    $linhas_txt = importacao_linhas_texto($texto);
    // Procura o cabeçalho nas primeiras linhas (alguns bancos põem título e dados da conta antes).
    $cab = null;
    foreach ($linhas_txt as $n => $linha) {
        if ($n >= 20) {
            break;
        }
        foreach ([';', ',', "\t"] as $sep) {
            $cols = importacao_colunas(str_getcsv($linha, $sep, '"', ''));
            if (isset($cols['data']) && (isset($cols['valor']) || isset($cols['credito']) || isset($cols['debito']))) {
                $cab = ['sep' => $sep, 'cols' => $cols];
                break 2;
            }
        }
    }
    if ($cab === null) {
        throw new DomainException('Não reconheci as colunas do CSV. O arquivo precisa ter um cabeçalho com "Data" e "Valor" (ou "Crédito" e "Débito"), e de preferência "Descrição". Se o banco oferecer OFX, prefira esse formato.');
    }
    $c = $cab['cols'];
    $linhas = [];
    $ignoradas = 0;
    $linhas_txt->next(); // continua do gerador, depois do cabeçalho
    for (; $linhas_txt->valid(); $linhas_txt->next()) {
        $linha = $linhas_txt->current();
        if (trim($linha) === '') {
            continue;
        }
        $v = str_getcsv($linha, $cab['sep'], '"', '');
        $data = importacao_data((string) ($v[$c['data']] ?? ''));
        $partes = [];
        foreach ($c['descricao'] ?? [] as $ic) {
            $t = trim((string) ($v[$ic] ?? ''));
            if ($t !== '') {
                $partes[] = $t;
            }
        }
        $desc = implode(' — ', $partes);
        if (isset($c['valor'])) {
            $valor = importacao_valor((string) ($v[$c['valor']] ?? ''));
        } else {
            $cr = isset($c['credito']) ? importacao_valor((string) ($v[$c['credito']] ?? '')) : null;
            $db = isset($c['debito']) ? importacao_valor((string) ($v[$c['debito']] ?? '')) : null;
            $valor = ($cr === null && $db === null) ? null : abs($cr ?? 0) - abs($db ?? 0);
        }
        // Linhas de saldo ("Saldo anterior", "S A L D O") e rodapés não são lançamentos.
        $saldo = (bool) preg_match('/^(saldo|s a l d o)\b/', importacao_normalizar($desc));
        if ($data === null || $valor === null || $valor === 0 || $saldo) {
            $ignoradas++;
            continue;
        }
        importacao_conferir_teto(count($linhas) + 1);
        $linhas[] = [
            'data' => $data, 'descricao' => importacao_descricao($desc), 'valor' => $valor,
            'id_banco' => isset($c['id']) ? mb_substr(trim((string) ($v[$c['id']] ?? '')), 0, 255) : '', 'conta' => '',
        ];
    }
    return ['formato' => 'csv', 'linhas' => $linhas, 'ignoradas' => $ignoradas];
}

// ======================================================================= prévia

/**
 * Chave de identidade de cada linha. Com identificador do banco (FITID), usa ele;
 * sem, usa data + valor + descrição + ordem de repetição no arquivo
 * (duas compras iguais no mesmo dia continuam sendo duas).
 */
function importacao_chaves(array $linhas): array
{
    $vistos = [];
    $chaves = [];
    foreach ($linhas as $i => $l) {
        if (preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i', $l['id_banco'])) {
            // UUID é único em qualquer conta: a mesma chave no CSV e no OFX (ex.: Nubank), que nem
            // sempre trazem o número da conta. Assim o reenvio em outro formato é reconhecido.
            $base = 'uuid|' . strtolower($l['id_banco']);
        } elseif ($l['id_banco'] !== '') {
            $base = 'id|' . $l['conta'] . '|' . $l['id_banco'];
        } else {
            $base = 'linha|' . $l['data'] . '|' . $l['valor'] . '|' . importacao_normalizar($l['descricao']);
        }
        $vistos[$base] = ($vistos[$base] ?? 0) + 1;
        $chaves[$i] = hash('sha256', $base . '|' . $vistos[$base]);
    }
    return $chaves;
}

/** Data a partir da qual o Somalto controla o saldo (saldo inicial ou criação da conta). */
function importacao_inicio_controle(int $uid): string
{
    $d = db_valor("SELECT MIN(data_movimento) FROM movimentacoes WHERE usuario_id = ? AND tipo = 'saldo_inicial' AND status = 'efetivada'", [$uid]);
    return $d ?? substr((string) db_valor('SELECT criado_em FROM usuarios WHERE id = ?', [$uid]), 0, 10);
}

/**
 * Classifica as linhas lidas para a revisão do usuário. Cada linha ganha:
 * chave, situacao (nova | duplicada | parecida | anterior | futura), marcada (bool) e categoria_id sugerida.
 */
function importacao_preparar(array $lido): array
{
    $uid = uid();
    $linhas = $lido['linhas'];
    $chaves = importacao_chaves($linhas);
    $existentes = [];
    foreach (array_chunk(array_values($chaves), 200) as $lote) {
        $marcas = implode(',', array_fill(0, count($lote), '?'));
        foreach (db_linhas("SELECT import_chave FROM movimentacoes WHERE usuario_id = ? AND import_chave IN ($marcas)", array_merge([$uid], $lote)) as $r) {
            $existentes[$r['import_chave']] = true;
        }
    }
    $inicio = importacao_inicio_controle($uid);
    // Categoria usada da última vez para o mesmo estabelecimento: aprende com tudo o que você já
    // categorizou (importado ou lançado à mão). Vale a mais recente.
    $exatas = $por_chave = $por_palavra = [];
    foreach (db_linhas(
        "SELECT m.descricao, m.categoria_id FROM movimentacoes m
           JOIN categorias c ON c.id = m.categoria_id AND c.usuario_id = m.usuario_id AND c.status = 'ativa'
          WHERE m.usuario_id = ? AND m.natureza = 'saida' AND m.tipo = 'pagamento' AND m.status = 'efetivada'
          ORDER BY m.id DESC LIMIT 3000",
        [$uid]
    ) as $r) {
        $cat = (int) $r['categoria_id'];
        $exatas[importacao_normalizar($r['descricao'])] ??= $cat;
        [$chave, $palavra] = importacao_chaves_aprendizado($r['descricao']);
        if ($chave !== '') {
            $por_chave[$chave] ??= $cat;
        }
        if ($palavra !== '') {
            $por_palavra[$palavra] ??= $cat;
        }
    }
    $sugerir = function (string $descricao) use ($exatas, $por_chave, $por_palavra, &$cat_nomes): array {
        [$chave, $palavra] = importacao_chaves_aprendizado($descricao);
        $aprendida = $exatas[importacao_normalizar($descricao)] ?? ($chave !== '' ? ($por_chave[$chave] ?? null) : null)
            ?? ($palavra !== '' ? ($por_palavra[$palavra] ?? null) : null);
        if ($aprendida !== null) {
            return [$aprendida, 'historico'];
        }
        $por_regra = importacao_categoria_palavra($descricao, $cat_nomes);
        return [$por_regra, $por_regra !== null ? 'palavra' : null];
    };

    $cat_nomes = [];
    foreach (categorias_listar() as $c) {
        $cat_nomes[importacao_normalizar($c['nome'])] = (int) $c['id'];
    }
    $saida = [];
    foreach ($linhas as $i => $l) {
        $natureza = $l['valor'] > 0 ? 'entrada' : 'saida';
        $situacao = 'nova';
        if (isset($existentes[$chaves[$i]])) {
            $situacao = 'duplicada';
        } elseif ($l['data'] > hoje()) {
            $situacao = 'futura';
        } elseif ($l['data'] < $inicio) {
            $situacao = 'anterior';
        } elseif ((int) db_valor(
            "SELECT COUNT(*) FROM movimentacoes WHERE usuario_id = ? AND data_movimento = ? AND natureza = ? AND valor = ?
                AND status = 'efetivada' AND tipo IN ('recebimento','pagamento')",
            [$uid, $l['data'], $natureza, centavos_para_db(abs($l['valor']))]
        ) > 0) {
            $situacao = 'parecida';
        }
        [$cat_sugerida, $origem] = $natureza === 'saida' ? $sugerir($l['descricao']) : [null, null];
        $saida[] = [
            'data' => $l['data'], 'descricao' => $l['descricao'], 'valor' => $l['valor'], 'natureza' => $natureza,
            'chave' => $chaves[$i], 'situacao' => $situacao, 'marcada' => $situacao === 'nova',
            'categoria_id' => $cat_sugerida, 'categoria_origem' => $origem,
        ];
    }
    importacao_marcar_compensadas($saida);
    return ['formato' => $lido['formato'], 'ignoradas' => $lido['ignoradas'], 'verificado' => $lido['verificado'] ?? null, 'inicio_controle' => $inicio, 'linhas' => $saida];
}

/**
 * Pares de entrada e saída de mesmo valor no mesmo dia (ex.: "Pix pago com cartão" + "crédito liberado").
 * Não mudam o saldo e o gasto real já aparece no pagamento da fatura: vêm desmarcados.
 */
/** Descrição típica do crédito do cartão que paga um Pix (Itaú: "crédito liberado para Pix", "Pix enviado com cartão"; Nubank: "valor adicionado na conta por cartão de crédito"). */
function importacao_credito_cartao(string $descricao): bool
{
    return (bool) preg_match('/credito liberado|valor adicionado|pix (enviado )?com cartao|pix no credito|por cartao de credito/', importacao_normalizar($descricao));
}

function importacao_marcar_compensadas(array &$linhas): void
{
    $abertas = []; // data|valor absoluto|natureza => índices ainda sem par
    foreach ($linhas as $i => $l) {
        if (!in_array($l['situacao'], ['nova', 'anterior'], true)) {
            continue;
        }
        $abs = abs($l['valor']);
        $oposta = $l['data'] . '|' . $abs . '|' . ($l['natureza'] === 'entrada' ? 'saida' : 'entrada');
        // Só é par quando um dos lados é o crédito do cartão usado para pagar o Pix. Receber e pagar o
        // mesmo valor no mesmo dia (ex.: Pix recebido e pagamento de fatura) são dois fatos reais.
        $par = null;
        foreach ($abertas[$oposta] ?? [] as $pos => $j) {
            if (importacao_credito_cartao($l['descricao']) || importacao_credito_cartao($linhas[$j]['descricao'])) {
                $par = $pos;
                break;
            }
        }
        if ($par !== null) {
            $j = $abertas[$oposta][$par];
            array_splice($abertas[$oposta], $par, 1);
            foreach ([$i, $j] as $k) {
                $linhas[$k]['situacao'] = 'compensada';
                $linhas[$k]['marcada'] = false;
            }
        } else {
            $abertas[$l['data'] . '|' . $abs . '|' . $l['natureza']][] = $i;
        }
    }
}

/** Categoria sugerida por palavra-chave, só entre as categorias ativas do usuário (nome normalizado => id). */
function importacao_categoria_palavra(string $descricao, array $cat_nomes): ?int
{
    $regras = [
        'alimentacao' => '/mercado|supermerc|atacad|restaurante|lanchonete|padaria|panificadora|acai|burger|pizza|ifood|sabor|hortifruti|acougue/',
        'transporte' => '/\b(posto|combustiv|uber|99 ?app|onibus|estacionamento|pedagio|shell|ipiranga)/',
        'saude' => '/drogasil|droga|farmac|hospital|clinica|laborat|odonto|unimed/',
        'lazer' => '/netflix|spotify|cinema|ingresso|disney|prime video|hbo|steam/',
        'educacao' => '/escola|faculdade|universit|curso|livraria/',
        'contas e servicos' => '/energisa|enel|cemig|copel|\blight\b|sabesp|saneamento|claro|\bvivo\b|\btim\b|\boi\b|internet|seguro|iof|juros|tarifa|capitalizacao|cap pic/',
    ];
    $d = importacao_normalizar($descricao);
    foreach ($regras as $cat => $re) {
        if (isset($cat_nomes[$cat]) && preg_match($re, $d)) {
            return $cat_nomes[$cat];
        }
    }
    return null;
}

/** Saldo depois de importar as linhas marcadas por padrão (para o aviso da revisão). */
function importacao_saldo_projetado(array $previa, int $saldo, ?array $marcadas = null): int
{
    foreach ($previa['linhas'] as $i => $l) {
        if ($marcadas === null ? $l['marcada'] : isset($marcadas[$i])) {
            $saldo += $l['valor'];
        }
    }
    return $saldo;
}

/** Situações que o usuário pode escolher importar. */
function importacao_selecionavel(array $linha): bool
{
    return in_array($linha['situacao'], ['nova', 'parecida', 'anterior', 'compensada'], true);
}

// ======================================================================= gravação

/**
 * Grava as linhas escolhidas da prévia. $escolhas = [indice => categoria_id|null] (só índices marcados).
 * Tudo numa transação com o saldo travado: entradas somam, saídas subtraem.
 * Diferente do pagamento de dívida, aqui o saldo PODE ficar negativo: o extrato registra fatos que já
 * aconteceram no banco (ex.: uso do limite da conta/cheque especial). A revisão avisa antes de confirmar.
 * Retorna ['importacao_id', 'importadas', 'ja_existentes', 'entradas', 'saidas'].
 */
function importacao_confirmar(array $previa, array $escolhas, string $arquivo_nome, string $arquivo_hash): array
{
    $uid = uid();
    $sel = [];
    foreach ($escolhas as $i => $cat) {
        $l = $previa['linhas'][$i] ?? null;
        if (!is_int($i) || $l === null || !importacao_selecionavel($l)) {
            throw new DomainException('Seleção inválida. Leia o arquivo novamente.');
        }
        $l['categoria_id'] = $l['natureza'] === 'saida' ? validar_categoria_id($cat === null ? '' : (string) $cat) : null;
        $sel[$i] = $l;
    }
    if (!$sel) {
        throw new DomainException('Marque ao menos um lançamento para importar.');
    }
    uasort($sel, fn($a, $b) => [$a['data'], $a['natureza'] === 'entrada' ? 0 : 1] <=> [$b['data'], $b['natureza'] === 'entrada' ? 0 : 1]);
    $arquivo_nome = mb_substr(importacao_descricao($arquivo_nome), 0, 120);

    return db_transacao(function () use ($uid, $sel, $previa, $arquivo_nome, $arquivo_hash) {
        $saldo = travar_saldo($uid); // serializa importações do mesmo usuário
        lancamentos_limite_diario($uid, count($sel));
        $marcas = implode(',', array_fill(0, count($sel), '?'));
        $ja = [];
        foreach (db_linhas("SELECT import_chave FROM movimentacoes WHERE usuario_id = ? AND import_chave IN ($marcas)",
            array_merge([$uid], array_column($sel, 'chave'))) as $r) {
            $ja[$r['import_chave']] = true;
        }
        $imp = db_inserir(
            'INSERT INTO importacoes (usuario_id, formato, arquivo_nome, arquivo_hash, qtd_lidas) VALUES (?, ?, ?, ?, ?)',
            [$uid, $previa['formato'], $arquivo_nome, $arquivo_hash, count($previa['linhas'])]
        );
        $n = 0;
        $entradas = 0;
        $saidas = 0;
        foreach ($sel as $l) {
            if (isset($ja[$l['chave']])) {
                continue; // importada por outra aba enquanto esta revisava
            }
            $v = abs($l['valor']);
            $saldo += $l['natureza'] === 'entrada' ? $v : -$v;
            db_inserir(
                "INSERT INTO movimentacoes (usuario_id, tipo, natureza, valor, valor_principal, descricao, data_movimento, status,
                                            categoria_id, importacao_id, import_chave, efetivada_em)
                 VALUES (?, ?, ?, ?, ?, ?, ?, 'efetivada', ?, ?, ?, NOW())",
                [$uid, $l['natureza'] === 'entrada' ? 'recebimento' : 'pagamento', $l['natureza'], centavos_para_db($v), centavos_para_db($v),
                 $l['descricao'], $l['data'], $l['categoria_id'], $imp, $l['chave']]
            );
            $n++;
            if ($l['natureza'] === 'entrada') {
                $entradas += $v;
            } else {
                $saidas += $v;
            }
        }
        if ($n === 0) {
            throw new DomainException('Esses lançamentos já foram importados.');
        }
        gravar_saldo($uid, $saldo);
        db_alterar('UPDATE importacoes SET qtd_importadas = ?, total_entradas = ?, total_saidas = ? WHERE id = ?',
            [$n, centavos_para_db($entradas), centavos_para_db($saidas), $imp]);
        auditar('importacao_extrato', ['importacao_id' => $imp, 'formato' => $previa['formato'], 'importadas' => $n,
            'entradas' => centavos_para_db($entradas), 'saidas' => centavos_para_db($saidas)], $uid);
        return ['importacao_id' => $imp, 'importadas' => $n, 'ja_existentes' => count($sel) - $n, 'entradas' => $entradas, 'saidas' => $saidas];
    });
}

function importacoes_listar(int $limite = 10): array
{
    return db_linhas('SELECT * FROM importacoes WHERE usuario_id = ? ORDER BY id DESC LIMIT ?', [uid(), $limite]);
}
