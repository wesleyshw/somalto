<?php
/**
 * Leitura de extrato bancário em PDF (PHP puro, sem bibliotecas).
 *
 * Só funciona com PDF gerado por sistema (com texto), não com PDF escaneado. Passos:
 *  1. Separa os objetos do PDF e descomprime os streams (FlateDecode) com teto de tamanho.
 *  2. Interpreta o conteúdo de cada página (operadores de texto e de posição) e traduz os
 *     códigos dos caracteres pelo mapa ToUnicode da fonte.
 *  3. Reconstrói a tabela do extrato pela posição: cabeçalho com "Data" e "Valor" (mais
 *     "Lançamentos"/"Histórico", "Descrição" e "Saldo", se houver) define as colunas.
 *  4. Confere os lançamentos lidos contra os saldos diários impressos no próprio PDF.
 *     Se não baterem, recusa: é melhor não importar do que importar errado.
 *
 * Feito a partir do extrato do Itaú (app), mas o reconhecimento é por cabeçalho e posição,
 * então outros extratos com tabela parecida também podem funcionar.
 */

const PDF_MAX_OBJETOS = 5000;
const PDF_MAX_PAGINAS = 60;
const PDF_MAX_STREAM = 8 * 1024 * 1024;      // descomprimido, por stream
const PDF_MAX_TOTAL = 32 * 1024 * 1024;      // descomprimido, somando tudo
const PDF_MAX_GLIFOS = 400000;
const PDF_MAX_CMAP = 64 * 1024;              // bytes de um mapa ToUnicode (os reais têm < 1 KB)
const PDF_MAX_CODIGOS = 65536;
const PDF_MAX_ARRAY = 4096;                 // operandos dentro de [ ... ] (um TJ real tem dezenas)               // códigos mapeados somando todas as fontes do documento

/** Mensagem única para PDF que não conseguimos ler com segurança. */
function pdf_falha(string $detalhe = ''): DomainException
{
    return new DomainException('Não consegui ler este PDF' . ($detalhe !== '' ? ' (' . $detalhe . ')' : '') .
        '. Ele precisa ser o extrato gerado pelo banco (não uma foto ou digitalização). Se possível, exporte em OFX ou CSV.');
}

// ======================================================================= objetos e streams

/** Lista "número => conteúdo" dos objetos do PDF (sem object streams, que extratos simples não usam). */
function pdf_objetos(string $bruto): array
{
    if (preg_match('/\/Encrypt\b/', $bruto)) {
        throw pdf_falha('o arquivo está protegido');
    }
    // Varredura linear: acha um cabeçalho "N G obj" e depois o "endobj" seguinte com strpos.
    // (Uma regex única "obj(.*?)endobj" fica quadrática quando há muitos cabeçalhos sem endobj.)
    $objs = [];
    $pos = 0;
    $qtd = 0;
    while (preg_match('/(?<![0-9])(\d{1,7})\s+\d{1,5}\s+obj\b/', $bruto, $m, PREG_OFFSET_CAPTURE, $pos)) {
        if (++$qtd > PDF_MAX_OBJETOS) {
            throw pdf_falha('estrutura grande demais');
        }
        $ini = $m[0][1] + strlen($m[0][0]);
        $fim = pdf_achar_palavra($bruto, 'endobj', $ini);
        if ($fim === null) {
            break;
        }
        $objs[(int) $m[1][0]] = substr($bruto, $ini, $fim - $ini);
        $pos = $fim + 6;
    }
    if (preg_last_error() !== PREG_NO_ERROR) {
        throw pdf_falha();
    }
    if (!$objs) {
        throw pdf_falha();
    }
    return $objs;
}

/** Posição da próxima ocorrência de $palavra (como palavra inteira) a partir de $de, ou null. */
function pdf_achar_palavra(string $texto, string $palavra, int $de): ?int
{
    $n = strlen($palavra);
    while (($p = strpos($texto, $palavra, $de)) !== false) {
        $antes = $p > 0 ? $texto[$p - 1] : ' ';
        $depois = $texto[$p + $n] ?? ' ';
        if (!ctype_alnum($antes) && $antes !== '_' && !ctype_alnum($depois) && $depois !== '_') {
            return $p;
        }
        $de = $p + 1;
    }
    return null;
}

/** Conteúdo (descomprimido) do stream de um objeto, com teto de tamanho. */
function pdf_stream(string $obj, int &$total): string
{
    if (!preg_match('/^(.*?)\bstream\r?\n/s', $obj, $m)) {
        return '';
    }
    $dic = $m[1];
    $dados = substr($obj, strlen($m[0]));
    if (preg_match('/\/Length\s+(\d+)(?!\s+\d+\s+R)/', $dic, $l) && (int) $l[1] <= strlen($dados)) {
        $dados = substr($dados, 0, (int) $l[1]);
    } else {
        $fim = strrpos($dados, 'endstream');
        $dados = rtrim($fim === false ? $dados : substr($dados, 0, $fim), "\r\n");
    }
    if (preg_match('/\/Filter\s*\[?\s*\/(\w+)/', $dic, $f)) {
        if ($f[1] !== 'FlateDecode' || preg_match('/\/Filter\s*\[\s*\/\w+\s*\/\w+/', $dic)) {
            throw pdf_falha('compressão não suportada');
        }
        $dados = pdf_inflar($dados, min(PDF_MAX_STREAM, PDF_MAX_TOTAL - $total));
    }
    $total += strlen($dados);
    if ($total > PDF_MAX_TOTAL) {
        throw pdf_falha('conteúdo grande demais');
    }
    return $dados;
}

/**
 * Descomprime zlib (FlateDecode) em blocos pequenos, conferindo o tamanho a cada passo:
 * um arquivo malicioso ("bomba") é recusado antes de ocupar memória. O parâmetro de tamanho
 * máximo do gzuncompress() não é confiável para isso.
 */
function pdf_inflar(string $dados, int $limite): string
{
    $ctx = $limite > 0 ? @inflate_init(ZLIB_ENCODING_DEFLATE) : false;
    if ($ctx === false) {
        throw pdf_falha('conteúdo grande demais ou corrompido');
    }
    $saida = '';
    $tam = strlen($dados);
    for ($i = 0; $i < $tam; $i += 1024) {
        $parte = @inflate_add($ctx, substr($dados, $i, 1024), $i + 1024 >= $tam ? ZLIB_FINISH : ZLIB_SYNC_FLUSH);
        if ($parte === false) {
            // Alguns geradores deixam lixo depois do fim do fluxo: aceita o que já foi lido.
            if (inflate_get_status($ctx) === ZLIB_STREAM_END || $saida !== '') {
                break;
            }
            throw pdf_falha('conteúdo corrompido');
        }
        $saida .= $parte;
        if (strlen($saida) > $limite) {
            throw pdf_falha('conteúdo grande demais');
        }
        if (inflate_get_status($ctx) === ZLIB_STREAM_END) {
            break;
        }
    }
    return $saida;
}

/** Número do objeto referenciado por "/Chave N 0 R" num dicionário, ou null. */
function pdf_ref(string $dic, string $chave): ?int
{
    return preg_match('/\/' . preg_quote($chave, '/') . '\s+(\d+)\s+\d+\s+R/', $dic, $m) ? (int) $m[1] : null;
}

/** Páginas na ordem do documento (Catalog -> Pages -> Kids), com teto. */
function pdf_paginas(array $objs): array
{
    $raiz = null;
    foreach ($objs as $o) {
        if (preg_match('/\/Type\s*\/Catalog\b/', $o)) {
            $raiz = pdf_ref($o, 'Pages');
            break;
        }
    }
    $paginas = [];
    $pilha = $raiz !== null ? [$raiz] : [];
    $vistos = [];
    $empilhados = 0;
    while ($pilha) {
        $n = array_pop($pilha);
        if (isset($vistos[$n]) || !isset($objs[$n])) {
            continue;
        }
        $vistos[$n] = true;
        $o = $objs[$n];
        if (preg_match('/\/Kids\s*\[([^\]]*)\]/', $o, $k)) {
            preg_match_all('/(\d+)\s+\d+\s+R/', $k[1], $filhos);
            // Pilha com array_pop (O(1)); os filhos entram ao contrário para manter a ordem das páginas.
            $filhos = array_unique(array_map('intval', $filhos[1]));
            $empilhados += count($filhos);
            if ($empilhados > 4 * PDF_MAX_OBJETOS) {
                throw pdf_falha('páginas demais');
            }
            foreach (array_reverse($filhos) as $f) {
                $pilha[] = $f;
            }
        } elseif (preg_match('/\/Type\s*\/Page\b/', $o)) {
            $paginas[] = $n;
        }
        if (count($paginas) > PDF_MAX_PAGINAS || count($vistos) > PDF_MAX_OBJETOS) {
            throw pdf_falha('páginas demais');
        }
    }
    if (!$paginas) {
        throw pdf_falha();
    }
    return $paginas;
}

// ======================================================================= fontes (ToUnicode)

/** Converte "<00410042>" (UTF-16BE em hexadecimal) em texto UTF-8. */
function pdf_hex_utf8(string $hex): string
{
    $hex = preg_replace('/[^0-9A-Fa-f]/', '', $hex);
    if (strlen($hex) % 4 === 2) {
        $hex = '00' . $hex;
    }
    $t = @mb_convert_encoding((string) hex2bin($hex), 'UTF-8', 'UTF-16BE');
    return is_string($t) ? $t : '';
}

/**
 * Lê um CMap ToUnicode: devolve ['bytes' => tamanho do código, 'mapa' => [código int => texto]].
 * $orcamento é o total de códigos que ainda podem ser mapeados no documento (compartilhado entre
 * as fontes). Códigos de origem têm no máximo 2 bytes (4 dígitos hex): acima disso hexdec()
 * devolveria float e a faixa nunca terminaria.
 */
function pdf_cmap(string $cmap, ?int &$orcamento = null): array
{
    $orcamento ??= PDF_MAX_CODIGOS;
    if (strlen($cmap) > PDF_MAX_CMAP) {
        throw pdf_falha('fonte grande demais');
    }
    $gastar = function (int $n) use (&$orcamento): void {
        $orcamento -= $n;
        if ($orcamento < 0) {
            throw pdf_falha('fonte grande demais');
        }
    };
    $bytes = 1;
    if (preg_match('/begincodespacerange\s*<([0-9A-Fa-f]+)>/', $cmap, $c)) {
        $bytes = max(1, min(2, intdiv(strlen($c[1]), 2)));
    }
    $mapa = [];
    if (preg_match_all('/beginbfchar(.*?)endbfchar/s', $cmap, $blocos)) {
        foreach ($blocos[1] as $b) {
            preg_match_all('/<([0-9A-Fa-f]+)>\s*<([0-9A-Fa-f]+)>/', $b, $pares, PREG_SET_ORDER);
            $gastar(count($pares));
            foreach ($pares as $p) {
                if (strlen($p[1]) > 4) {
                    throw pdf_falha('fonte inválida');
                }
                $mapa[hexdec($p[1])] = pdf_hex_utf8($p[2]);
            }
        }
    }
    if (preg_match_all('/beginbfrange(.*?)endbfrange/s', $cmap, $blocos)) {
        foreach ($blocos[1] as $b) {
            preg_match_all('/<([0-9A-Fa-f]+)>\s*<([0-9A-Fa-f]+)>\s*(?:<([0-9A-Fa-f]+)>|\[([^\]]*)\])/', $b, $faixas, PREG_SET_ORDER);
            foreach ($faixas as $f) {
                if (strlen($f[1]) > 4 || strlen($f[2]) > 4 || (isset($f[3]) && strlen($f[3]) > 8)) {
                    throw pdf_falha('fonte inválida');
                }
                $ini = hexdec($f[1]);
                $fim = hexdec($f[2]);
                $gastar(max(1, $fim - $ini + 1));
                if (isset($f[4]) && $f[4] !== '') {
                    preg_match_all('/<([0-9A-Fa-f]+)>/', $f[4], $lista);
                    foreach ($lista[1] as $k => $h) {
                        if ($ini + $k <= $fim) {
                            $mapa[$ini + $k] = pdf_hex_utf8($h);
                        }
                    }
                } else {
                    $base = hexdec($f[3]);
                    for ($cod = $ini; $cod <= $fim; $cod++) {
                        $mapa[$cod] = (string) mb_chr($base + $cod - $ini, 'UTF-8');
                    }
                }
            }
        }
    }
    return ['bytes' => $bytes, 'mapa' => $mapa];
}

/** Fontes de uma página: nome do recurso ("/F4") => cmap. */
function pdf_fontes_pagina(array $objs, string $pagina, int &$total, array &$cache, ?int &$orcamento = null): array
{
    $rec = $pagina;
    if (($r = pdf_ref($pagina, 'Resources')) !== null && isset($objs[$r])) {
        $rec = $objs[$r];
    }
    $fontes_dic = '';
    if (($r = pdf_ref($rec, 'Font')) !== null && isset($objs[$r])) {
        $fontes_dic = $objs[$r];
    } elseif (preg_match('/\/Font\s*<<(.*?)>>/s', $rec, $m)) {
        $fontes_dic = $m[1];
    }
    $fontes = [];
    preg_match_all('/\/([^\s\/<>\[\]()]+)\s+(\d+)\s+\d+\s+R/', $fontes_dic, $m, PREG_SET_ORDER);
    foreach ($m as $f) {
        $n = (int) $f[2];
        if (!isset($cache[$n])) {
            $tu = isset($objs[$n]) ? pdf_ref($objs[$n], 'ToUnicode') : null;
            $cache[$n] = ($tu !== null && isset($objs[$tu])) ? pdf_cmap(pdf_stream($objs[$tu], $total), $orcamento) : ['bytes' => 1, 'mapa' => []];
        }
        $fontes[$f[1]] = $cache[$n];
    }
    return $fontes;
}

/** Decodifica os bytes de uma string do PDF com o cmap da fonte (sem cmap: Latin-1). */
function pdf_decodificar(string $bytes, ?array $fonte): string
{
    if (!$fonte || !$fonte['mapa']) {
        return (string) mb_convert_encoding($bytes, 'UTF-8', 'ISO-8859-1');
    }
    $t = '';
    $passo = $fonte['bytes'];
    for ($i = 0; $i + $passo <= strlen($bytes); $i += $passo) {
        $cod = $passo === 2 ? (ord($bytes[$i]) << 8) | ord($bytes[$i + 1]) : ord($bytes[$i]);
        $t .= $fonte['mapa'][$cod] ?? '';
    }
    return $t;
}

/** Lê a string literal que começa em $pos ("("). Devolve [conteúdo|null, nova posição]; custo linear. */
function pdf_ler_literal(string $c, int $pos): array
{
    $len = strlen($c);
    $fim = min($len, $pos + 65536);
    $prof = 0;
    for ($i = $pos; $i < $fim; $i++) {
        $ch = $c[$i];
        if ($ch === '\\') {
            $i++;
        } elseif ($ch === '(') {
            $prof++;
        } elseif ($ch === ')' && --$prof === 0) {
            return [substr($c, $pos + 1, $i - $pos - 1), $i + 1];
        }
    }
    return [null, max($i, $pos + 1)];
}

/** Desfaz os escapes de uma string literal "(...)" do PDF. */
function pdf_literal(string $s): string
{
    return (string) preg_replace_callback('/\\\\([nrtbf()\\\\]|[0-7]{1,3}|\r?\n)/', function ($m) {
        $c = $m[1];
        $mapa = ['n' => "\n", 'r' => "\r", 't' => "\t", 'b' => "\x08", 'f' => "\x0C", '(' => '(', ')' => ')', '\\' => '\\'];
        if (isset($mapa[$c])) {
            return $mapa[$c];
        }
        return ctype_digit($c) ? chr(octdec($c) & 0xFF) : '';
    }, $s);
}

// ======================================================================= conteúdo da página

/**
 * Interpreta o conteúdo de uma página e devolve os glifos com posição:
 * [['x' => float, 'y' => float, 't' => texto]] em coordenadas da página (y para cima).
 */
function pdf_glifos(string $conteudo, array $fontes, int &$contagem): array
{
    // Tokens com tamanho limitado: uma tentativa que falha nunca varre o resto do arquivo (sem custo quadrático).
    $re = '/(?:(<[0-9A-Fa-f\s]{0,8192}>)|(\(\))|(\/[^\s\/\[\]()<>{}%]{1,127})|([+-]?(?:\d{1,12}\.?\d{0,12}|\.\d{1,12}))|(\[|\])|(<<|>>)|([A-Za-z\'"*][A-Za-z0-9*]{0,15})|(%[^\r\n]*))/A';
    $pos = 0;
    $len = strlen($conteudo);
    $pilha = [];          // operandos
    $arr = null;          // array em construção (TJ)
    $ctm = [1, 0, 0, 1, 0, 0];
    $estados = [];
    $tm = $tlm = [1, 0, 0, 1, 0, 0];
    $fonte = null;
    $tam = 0.0; // tamanho da fonte (Tf)
    $lead = 0.0;
    $glifos = [];
    $mult = function (array $a, array $b): array { // a × b (matrizes 3x2 do PDF)
        return [
            $a[0] * $b[0] + $a[1] * $b[2], $a[0] * $b[1] + $a[1] * $b[3],
            $a[2] * $b[0] + $a[3] * $b[2], $a[2] * $b[1] + $a[3] * $b[3],
            $a[4] * $b[0] + $a[5] * $b[2] + $b[4], $a[4] * $b[1] + $a[5] * $b[3] + $b[5],
        ];
    };
    $mostrar = function (string $bytes) use (&$glifos, &$tm, &$ctm, &$fonte, &$tam, &$contagem, $mult) {
        $t = pdf_decodificar($bytes, $fonte);
        if ($t === '') {
            return;
        }
        $m = $mult($tm, $ctm);
        // Tamanho efetivo do texto na página e largura estimada (~0,42 da altura por caractere, média de fontes proporcionais): basta para
        // separar colunas, sem precisar ler a tabela de larguras de cada fonte.
        $esc = hypot($m[0], $m[1]) * ($tam > 0 ? $tam : 1.0);
        $glifos[] = ['x' => $m[4], 'y' => $m[5], 't' => $t, 's' => $esc, 'w' => mb_strlen($t) * 0.42 * $esc];
        if (++$contagem > PDF_MAX_GLIFOS) {
            throw pdf_falha('texto grande demais');
        }
    };
    while ($pos < $len) {
        $pos += strspn($conteudo, " \t\r\n\f\0", $pos);
        if ($pos >= $len) {
            break;
        }
        if ($conteudo[$pos] === '(') {
            // String literal: leitura manual, linear, aceita parênteses aninhados e escapes.
            [$lit, $pos] = pdf_ler_literal($conteudo, $pos);
            if ($lit === null) {
                continue; // não fechou: o trecho percorrido já foi pulado
            }
            $v = ['s', pdf_literal($lit)];
            if ($arr !== null) {
                if (count($arr) >= PDF_MAX_ARRAY) {
                    throw pdf_falha('conteúdo inválido'); // lista sem limite esgotaria a memória (auditoria run-4)
                }
                $arr[] = $v;
            } else {
                $pilha[] = $v;
            }
            continue;
        }
        if (!preg_match($re, $conteudo, $m, 0, $pos)) {
            $pos++; // byte inesperado: pula
            continue;
        }
        $pos += strlen($m[0]);
        if (isset($m[8]) && $m[8] !== '') {
            continue; // comentário
        }
        if ($m[1] !== '') {
            $v = ['s', (string) hex2bin(strlen($h = preg_replace('/\s+/', '', substr($m[1], 1, -1))) % 2 ? $h . '0' : $h)];
        } elseif (isset($m[2]) && $m[2] !== '') {
            $v = ['s', pdf_literal(substr($m[2], 1, -1))];
        } elseif (isset($m[3]) && $m[3] !== '') {
            $v = ['n', substr($m[3], 1)];
        } elseif (isset($m[4]) && $m[4] !== '') {
            $v = ['f', (float) $m[4]];
        } elseif (isset($m[5]) && $m[5] !== '') {
            if ($m[5] === '[') {
                $arr = [];
            } else {
                $pilha[] = ['a', $arr ?? []];
                $arr = null;
            }
            continue;
        } elseif (isset($m[6]) && $m[6] !== '') {
            continue;
        } else {
            $op = $m[7];
            $n = function (int $i) use (&$pilha): float {
                $x = $pilha[count($pilha) - $i] ?? null;
                return ($x && $x[0] === 'f') ? $x[1] : 0.0;
            };
            switch ($op) {
                case 'q': $estados[] = $ctm; if (count($estados) > 256) { throw pdf_falha(); } break;
                case 'Q': $ctm = array_pop($estados) ?? $ctm; break;
                case 'cm': $ctm = $mult([$n(6), $n(5), $n(4), $n(3), $n(2), $n(1)], $ctm); break;
                case 'BT': $tm = $tlm = [1, 0, 0, 1, 0, 0]; break;
                case 'Tf':
                    $nome = $pilha[count($pilha) - 2] ?? null;
                    $fonte = ($nome && $nome[0] === 'n') ? ($fontes[$nome[1]] ?? null) : null;
                    $tam = abs($n(1));
                    break;
                case 'TL': $lead = $n(1); break;
                case 'Tm': $tm = $tlm = [$n(6), $n(5), $n(4), $n(3), $n(2), $n(1)]; break;
                case 'Td': case 'TD':
                    if ($op === 'TD') { $lead = -$n(1); }
                    $tm = $tlm = $mult([1, 0, 0, 1, $n(2), $n(1)], $tlm);
                    break;
                case 'T*': $tm = $tlm = $mult([1, 0, 0, 1, 0, -$lead], $tlm); break;
                case "'": case '"':
                    $tm = $tlm = $mult([1, 0, 0, 1, 0, -$lead], $tlm);
                    $s = end($pilha);
                    if ($s && $s[0] === 's') { $mostrar($s[1]); }
                    break;
                case 'Tj':
                    $s = end($pilha);
                    if ($s && $s[0] === 's') { $mostrar($s[1]); }
                    break;
                case 'TJ':
                    $a = end($pilha);
                    if ($a && $a[0] === 'a') {
                        $junto = '';
                        foreach ($a[1] as $item) {
                            if ($item[0] === 's') {
                                $junto .= $item[1];
                            } elseif ($item[0] === 'f' && $item[1] < -250 && $junto !== '') {
                                $mostrar($junto); // espaço grande dentro do TJ separa palavras
                                $junto = '';
                                $tm = $mult([1, 0, 0, 1, 0.001, 0], $tm);
                            }
                        }
                        if ($junto !== '') { $mostrar($junto); }
                    }
                    break;
                case 'BI':
                    $fim = strpos($conteudo, 'EI', $pos); // imagem embutida: pula os dados
                    $pos = $fim === false ? $len : $fim + 2;
                    break;
            }
            $pilha = [];
            continue;
        }
        if ($arr !== null) {
            if (count($arr) >= PDF_MAX_ARRAY) {
                throw pdf_falha('conteúdo inválido');
            }
            $arr[] = $v;
        } else {
            $pilha[] = $v;
            if (count($pilha) > 64) {
                array_shift($pilha);
            }
        }
    }
    return $glifos;
}

/**
 * Agrupa glifos em células de texto: mesma linha (y) e próximos em x.
 * Devolve linhas (de cima para baixo) com células [['x0','x1','t']] ordenadas por x.
 */
function pdf_linhas(array $glifos): array
{
    usort($glifos, fn($a, $b) => [-round($a['y'], 1), $a['x']] <=> [-round($b['y'], 1), $b['x']]);
    $linhas = [];
    foreach ($glifos as $g) {
        $ultima = count($linhas) - 1;
        if ($ultima < 0 || abs($linhas[$ultima]['y'] - $g['y']) > 2.0) {
            $linhas[] = ['y' => $g['y'], 'glifos' => []];
            $ultima++;
        }
        $linhas[$ultima]['glifos'][] = $g;
    }
    $saida = [];
    foreach ($linhas as $l) {
        usort($l['glifos'], fn($a, $b) => $a['x'] <=> $b['x']);
        $celulas = [];
        foreach ($l['glifos'] as $g) {
            $c = count($celulas) - 1;
            // Junta ao trecho anterior se o espaço vazio entre o fim estimado dele e este início for
            // pequeno (menos que ~1 caractere). Coluna nova = vão maior.
            $vao = $c >= 0 ? $g['x'] - $celulas[$c]['fim'] : INF;
            $tolerancia = 0.9 * max($g['s'] ?? 0, $celulas[$c]['s'] ?? 0, 1.0);
            if ($c >= 0 && $vao <= $tolerancia && $g['x'] >= $celulas[$c]['x0']) {
                $celulas[$c]['g'][] = $g;
                $celulas[$c]['t'] .= $g['t'];
                $celulas[$c]['x1'] = $g['x'];
                $celulas[$c]['fim'] = max($celulas[$c]['fim'], $g['x'] + ($g['w'] ?? 0));
            } else {
                $celulas[] = ['x0' => $g['x'], 'x1' => $g['x'], 'fim' => $g['x'] + ($g['w'] ?? 0), 's' => $g['s'] ?? 0, 't' => $g['t'], 'g' => [$g]];
            }
        }
        foreach ($celulas as &$c) {
            $c['t'] = trim(preg_replace('/\s+/u', ' ', $c['t']));
        }
        unset($c);
        $celulas = array_values(array_filter($celulas, fn($c) => $c['t'] !== ''));
        if ($celulas) {
            $saida[] = $celulas;
        }
    }
    return $saida;
}

/** Texto de todas as páginas como linhas de células, na ordem do documento. */
function pdf_texto_tabular(string $bruto): array
{
    $objs = pdf_objetos($bruto);
    $total = 0;
    $contagem = 0;
    $cache = [];
    $orcamento = PDF_MAX_CODIGOS;
    $todas = [];
    foreach (pdf_paginas($objs) as $p) {
        $pagina = $objs[$p];
        $conteudo = '';
        if (preg_match('/\/Contents\s*\[([^\]]*)\]/', $pagina, $lista)) {
            preg_match_all('/(\d+)\s+\d+\s+R/', $lista[1], $refs);
            foreach ($refs[1] as $r) {
                $conteudo .= isset($objs[(int) $r]) ? pdf_stream($objs[(int) $r], $total) . "\n" : '';
            }
        } elseif (($r = pdf_ref($pagina, 'Contents')) !== null && isset($objs[$r])) {
            $conteudo = pdf_stream($objs[$r], $total);
        }
        $fontes = pdf_fontes_pagina($objs, $pagina, $total, $cache, $orcamento);
        foreach (pdf_linhas(pdf_glifos($conteudo, $fontes, $contagem)) as $l) {
            $todas[] = $l;
        }
    }
    return $todas;
}

// ======================================================================= tabela do extrato

/** Corta células que atravessam o início de uma coluna de texto do cabeçalho (ex.: data grudada no tipo). */
function pdf_dividir_celulas(array $celulas, array $cols): array
{
    $cortes = [];
    foreach (['lancamento', 'descricao'] as $p) {
        if (isset($cols[$p])) {
            $cortes[] = $cols[$p]['x0'] - 3;
        }
    }
    $saida = [];
    foreach ($celulas as $c) {
        $atual = null;
        foreach ($c['g'] ?? [] as $g) {
            $cruzou = false;
            foreach ($cortes as $x) {
                if ($atual !== null && $atual['x1'] < $x && $g['x'] >= $x) {
                    $cruzou = true;
                }
            }
            if ($atual === null || $cruzou) {
                if ($atual !== null) {
                    $saida[] = $atual;
                }
                $atual = ['x0' => $g['x'], 'x1' => $g['x'], 't' => ''];
            }
            $atual['t'] .= $g['t'];
            $atual['x1'] = $g['x'];
        }
        if ($atual !== null) {
            $saida[] = $atual;
        }
    }
    foreach ($saida as &$c) {
        $c['t'] = trim(preg_replace('/\s+/u', ' ', $c['t']));
    }
    unset($c);
    return array_values(array_filter($saida, fn($c) => $c['t'] !== ''));
}

/** Papel de uma célula de cabeçalho (ou null). */
function pdf_papel_cabecalho(string $t): ?string
{
    $n = importacao_normalizar($t);
    return match (true) {
        (bool) preg_match('/^data\b/', $n) => 'data',
        (bool) preg_match('/^(lancamentos?|historico|tipo)\b/', $n) => 'lancamento',
        (bool) preg_match('/^(descricao|detalhes?|complemento)\b/', $n) => 'descricao',
        (bool) preg_match('/^valor\b/', $n) => 'valor',
        (bool) preg_match('/^saldo\b/', $n) => 'saldo',
        default => null,
    };
}

/**
 * Lê o extrato em PDF. Devolve o mesmo formato de importacao_ler_csv/ofx, mais
 * 'verificado' (quantos intervalos de saldo diário conferiram).
 */
function importacao_ler_pdf(string $bruto): array
{
    $linhas = pdf_texto_tabular($bruto);
    $cols = null;      // papel => ['x0','x1']
    $registros = [];
    $atual = null;
    $fim_tabela = false;
    $dinheiro = '/^[+-]?\s*(R\$\s*)?-?\d{1,3}(\.\d{3})*,\d{2}-?$/u';
    foreach ($linhas as $celulas) {
        // Cabeçalho da tabela (repete a cada página)
        $papeis = [];
        foreach ($celulas as $c) {
            $p = pdf_papel_cabecalho($c['t']);
            if ($p !== null && !isset($papeis[$p])) {
                $papeis[$p] = $c;
            }
        }
        if (isset($papeis['data'], $papeis['valor']) && count($papeis) >= 3 && count($papeis) === count($celulas)) {
            $cols = $papeis;
            $fim_tabela = false;
            continue;
        }
        if ($cols === null) {
            continue;
        }
        $celulas = pdf_dividir_celulas($celulas, $cols);
        if (preg_match('/^(posicao consolidada|limites|aviso|informacoes adicionais)/', importacao_normalizar($celulas[0]['t']))) {
            $fim_tabela = true; // seções depois da tabela
        }
        if ($fim_tabela) {
            continue;
        }
        $linha = ['data' => '', 'lancamento' => [], 'descricao' => [], 'valor' => '', 'saldo' => ''];
        foreach ($celulas as $c) {
            if ($c['x0'] < $cols['data']['x0'] - 20 && !isset($cols['lancamento'])) {
                continue;
            }
            if (preg_match($dinheiro, $c['t'])) {
                // Números alinhados à direita: coluna cujo final está mais perto do final da célula.
                $alvo = 'valor';
                if (isset($cols['saldo']) && abs($c['x1'] - $cols['saldo']['x1']) < abs($c['x1'] - $cols['valor']['x1'])) {
                    $alvo = 'saldo';
                }
                $linha[$alvo] = $c['t'];
                continue;
            }
            if (importacao_data($c['t']) !== null && abs($c['x0'] - $cols['data']['x0']) < 25) {
                $linha['data'] = $c['t'];
                continue;
            }
            // Texto: coluna de texto cujo início está mais perto (à esquerda) do início da célula.
            $alvo = null;
            $melhor = INF;
            foreach (['lancamento', 'descricao'] as $p) {
                if (isset($cols[$p]) && $c['x0'] >= $cols[$p]['x0'] - 15 && $c['x0'] - $cols[$p]['x0'] < $melhor) {
                    $melhor = $c['x0'] - $cols[$p]['x0'];
                    $alvo = $p;
                }
            }
            if ($alvo !== null) {
                $linha[$alvo][] = $c['t'];
            }
        }
        // Linha que começa na coluna da data sem ser data (título, rodapé de seção): não é continuação.
        if ($linha['data'] === '' && $celulas[0]['x0'] < ($cols['lancamento']['x0'] ?? $cols['descricao']['x0'] ?? $cols['valor']['x0']) - 15) {
            if ($atual) {
                $registros[] = $atual;
                $atual = null;
            }
            continue;
        }
        if ($linha['data'] !== '') {
            if ($atual) {
                $registros[] = $atual;
            }
            $atual = $linha;
        } elseif ($atual) {
            // Continuação de texto quebrado em várias linhas
            foreach (['lancamento', 'descricao'] as $p) {
                $atual[$p] = array_merge($atual[$p], $linha[$p]);
            }
            foreach (['valor', 'saldo'] as $p) {
                if ($atual[$p] === '' && $linha[$p] !== '') {
                    $atual[$p] = $linha[$p];
                }
            }
        }
    }
    if ($atual) {
        $registros[] = $atual;
    }
    if ($cols === null || !$registros) {
        // Sem tabela com cabeçalho: tenta o layout em blocos por dia (ex.: Nubank).
        $blocos = pdf_ler_blocos_dia($linhas);
        if ($blocos !== null) {
            return $blocos;
        }
        throw pdf_falha('não encontrei a tabela de lançamentos');
    }

    // Lançamentos e saldos diários, na ordem do arquivo
    $itens = [];
    $qtd_mov = 0;
    $ignoradas = 0;
    foreach ($registros as $r) {
        $data = importacao_data($r['data']);
        $valor = $r['valor'] !== '' ? importacao_valor($r['valor']) : null;
        $saldo = $r['saldo'] !== '' ? importacao_valor($r['saldo']) : null;
        $partes = array_filter([implode(' ', $r['lancamento']), implode(' ', $r['descricao'])], fn($t) => trim($t) !== '');
        $desc = implode(' — ', $partes);
        if ($data === null) {
            $ignoradas++;
            continue;
        }
        if ($valor === null && $saldo !== null) {
            $itens[] = ['tipo' => 'saldo', 'data' => $data, 'saldo' => $saldo];
            continue;
        }
        if ($valor === null || $valor === 0 || preg_match('/^(saldo|s a l d o)\b/', importacao_normalizar($desc))) {
            $ignoradas++;
            continue;
        }
        importacao_conferir_teto(++$qtd_mov);
        $itens[] = ['tipo' => 'mov', 'data' => $data, 'descricao' => importacao_descricao($desc), 'valor' => $valor];
    }

    // Conferência: entre dois saldos diários, a soma dos lançamentos tem de explicar a diferença.
    // Alguns bancos imprimem o saldo negativo sem sinal, por isso aceita as duas leituras.
    $verificados = 0;
    $saldo_ant = null;
    $soma = 0;
    $tem_mov = false;
    foreach ($itens as $it) {
        if ($it['tipo'] === 'saldo') {
            if ($saldo_ant !== null && $tem_mov) {
                $ok = abs($it['saldo'] - $saldo_ant) === abs($soma) || abs($it['saldo'] + $saldo_ant) === abs($soma);
                if (!$ok) {
                    throw pdf_falha('os lançamentos lidos não batem com o saldo de ' . data_br($it['data']) . ' impresso no extrato');
                }
                $verificados++;
            }
            $saldo_ant = $it['saldo'];
            $soma = 0;
            $tem_mov = false;
        } elseif ($saldo_ant !== null) {
            $soma += $it['valor'];
            $tem_mov = true;
        }
    }

    $linhas_mov = [];
    foreach ($itens as $it) {
        if ($it['tipo'] === 'mov') {
            $linhas_mov[] = ['data' => $it['data'], 'descricao' => $it['descricao'], 'valor' => $it['valor'], 'id_banco' => '', 'conta' => ''];
        }
    }
    return ['formato' => 'pdf', 'linhas' => $linhas_mov, 'ignoradas' => $ignoradas, 'verificado' => $verificados];
}

/** Valor monetário de uma célula ("+ 594,00", "-1.569,91", "R$ 0,09"), ou null. */
function pdf_dinheiro(string $t): ?int
{
    return preg_match('/^[+-]?\s*(R\$\s*)?-?\d{1,3}(\.\d{3})*,\d{2}$/u', trim($t)) ? importacao_valor($t) : null;
}

/**
 * Layout em blocos por dia, sem cabeçalho de colunas (ex.: extrato do Nubank):
 *   "02 NOV 2026 | Total de entradas | + 594,00"  -> abre o dia e a seção (sinal +)
 *   "Descrição (coluna 1) | Contraparte (coluna 2) | 594,00" -> lançamento (valor sem sinal)
 *   linhas seguintes sem valor -> continuação do texto
 * Conferência: soma de cada seção = total da seção; totais do período e
 * saldo inicial + entradas - saídas + rendimento = saldo final (quando o resumo existe).
 * Devolve null se o layout não for reconhecido.
 */
function pdf_ler_blocos_dia(array $linhas): ?array
{
    $meses = ['JAN' => 1, 'FEV' => 2, 'MAR' => 3, 'ABR' => 4, 'MAI' => 5, 'JUN' => 6,
              'JUL' => 7, 'AGO' => 8, 'SET' => 9, 'OUT' => 10, 'NOV' => 11, 'DEZ' => 12];
    $resumo = [];
    $secoes = [];
    $data = null;
    $sec = null;       // índice da seção atual
    $item = null;      // índice do lançamento atual na seção
    $x_item = null;    // coluna 1 (alinhada com "Total de ...")
    $x_contra = null;  // coluna 2 (contraparte)
    $em_movimentos = false;
    foreach ($linhas as $celulas) {
        $primeira = importacao_normalizar($celulas[0]['t']);
        if (!$em_movimentos) {
            // Resumo do período, antes de "Movimentações"
            if ($primeira === 'movimentacoes') {
                $em_movimentos = true;
                continue;
            }
            for ($i = 0; $i + 1 < count($celulas); $i++) {
                $rotulo = importacao_normalizar($celulas[$i]['t']);
                $v = pdf_dinheiro($celulas[$i + 1]['t']);
                if ($v !== null && preg_match('/^(saldo inicial|rendimento liquido|total de entradas|total de saidas|saldo final do periodo)$/', $rotulo)) {
                    $resumo[$rotulo] = $v;
                }
            }
            continue;
        }
        // Abre um dia: "02 NOV 2026"
        if (preg_match('/^(\d{1,2}) ([A-Z]{3}) (\d{4})$/', mb_strtoupper(trim($celulas[0]['t'])), $m) && isset($meses[$m[2]])) {
            $data = validar_data(sprintf('%04d-%02d-%02d', $m[3], $meses[$m[2]], $m[1]));
            if ($data === null) {
                return null;
            }
            array_shift($celulas);
            if (!$celulas) {
                continue;
            }
            $primeira = importacao_normalizar($celulas[0]['t']);
        }
        if ($data === null) {
            continue;
        }
        // Abre uma seção: "Total de entradas | + 594,00"
        if (preg_match('/^total de (entradas|saidas)$/', $primeira, $m)) {
            $total = pdf_dinheiro($celulas[count($celulas) - 1]['t']);
            if ($total === null) {
                return null;
            }
            $x_item ??= $celulas[0]['x0'];
            $secoes[] = ['data' => $data, 'sinal' => $m[1] === 'entradas' ? 1 : -1, 'total' => abs($total), 'itens' => []];
            $sec = count($secoes) - 1;
            $item = null;
            continue;
        }
        // Fora das colunas de lançamento (cabeçalho/rodapé de página): encerra o lançamento atual.
        if ($sec === null || $x_item === null || abs($celulas[0]['x0'] - $x_item) > 8 && ($x_contra === null || abs($celulas[0]['x0'] - $x_contra) > 8)) {
            $item = null;
            continue;
        }
        $valor = null;
        $textos = [1 => [], 2 => []];
        foreach ($celulas as $c) {
            $v = pdf_dinheiro($c['t']);
            if ($v !== null && $c['x0'] > $x_item + 150) {
                $valor = abs($v);
                continue;
            }
            if (abs($c['x0'] - $x_item) <= 8) {
                $textos[1][] = $c['t'];
            } else {
                $x_contra ??= $c['x0'];
                $textos[2][] = $c['t'];
            }
        }
        if ($valor !== null) {
            $secoes[$sec]['itens'][] = ['valor' => $valor, 'textos' => $textos];
            $item = count($secoes[$sec]['itens']) - 1;
        } elseif ($item !== null) {
            foreach ([1, 2] as $k) {
                $secoes[$sec]['itens'][$item]['textos'][$k] = array_merge($secoes[$sec]['itens'][$item]['textos'][$k], $textos[$k]);
            }
        }
    }
    if (!$secoes) {
        return null;
    }

    // Conferência
    $verificados = 0;
    $entradas = 0;
    $saidas = 0;
    $linhas_mov = [];
    foreach ($secoes as $s) {
        $soma = array_sum(array_column($s['itens'], 'valor'));
        if ($soma !== $s['total']) {
            throw pdf_falha('os lançamentos lidos não batem com o total do dia ' . data_br($s['data']) . ' impresso no extrato');
        }
        $verificados++;
        foreach ($s['itens'] as $it) {
            $desc = implode(' — ', array_filter([implode(' ', $it['textos'][1]), implode(' ', $it['textos'][2])], fn($t) => trim($t) !== ''));
            importacao_conferir_teto(count($linhas_mov) + 1);
            $linhas_mov[] = ['data' => $s['data'], 'descricao' => importacao_descricao($desc), 'valor' => $s['sinal'] * $it['valor'], 'id_banco' => '', 'conta' => ''];
        }
        $s['sinal'] > 0 ? $entradas += $soma : $saidas += $soma;
    }
    $confere = function (string $chave, int $esperado) use ($resumo, &$verificados) {
        if (isset($resumo[$chave])) {
            if (abs($resumo[$chave]) !== abs($esperado)) {
                throw pdf_falha('os lançamentos lidos não batem com o resumo do período impresso no extrato');
            }
            $verificados++;
        }
    };
    $confere('total de entradas', $entradas);
    $confere('total de saidas', $saidas);
    if (isset($resumo['saldo inicial'], $resumo['saldo final do periodo'])) {
        $confere('saldo final do periodo', $resumo['saldo inicial'] + $entradas - $saidas + ($resumo['rendimento liquido'] ?? 0));
    }
    return ['formato' => 'pdf', 'linhas' => $linhas_mov, 'ignoradas' => 0, 'verificado' => $verificados];
}
