<?php
// Importação de extrato em PDF (dados fictícios; PDF montado aqui mesmo).

/**
 * Monta um PDF mínimo com uma página. $linhas = [[y, [[x, texto], ...]], ...].
 * $glifos = true desenha letra por letra com avanço (como o Chrome/Skia faz no PDF do Itaú).
 */
function pdf_teste(array $linhas, bool $glifos = false, string $extra_trailer = '', ?string $stream_bruto = null): string
{
    $cont = "BT\n/F1 9 Tf\n";
    foreach ($linhas as [$y, $celulas]) {
        foreach ($celulas as [$x, $texto]) {
            $latin = mb_convert_encoding($texto, 'ISO-8859-1', 'UTF-8');
            $esc = fn($s) => '(' . strtr($s, ['\\' => '\\\\', '(' => '\\(', ')' => '\\)']) . ')';
            $cont .= "1 0 0 1 $x $y Tm\n";
            if ($glifos) {
                foreach (str_split($latin) as $i => $ch) {
                    $cont .= ($i ? '4.8 0 Td ' : '') . $esc($ch) . " Tj\n";
                }
            } else {
                $cont .= $esc($latin) . " Tj\n";
            }
        }
    }
    $cont .= "ET\n";
    $dados = $stream_bruto ?? gzcompress($cont);
    $objs = [
        1 => '<</Type /Catalog /Pages 2 0 R>>',
        2 => '<</Type /Pages /Kids [3 0 R] /Count 1>>',
        3 => '<</Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Resources <</Font <</F1 4 0 R>>>> /Contents 5 0 R>>',
        4 => '<</Type /Font /Subtype /Type1 /BaseFont /Helvetica>>',
        5 => '<</Length ' . strlen($dados) . " /Filter /FlateDecode>>\nstream\n" . $dados . "\nendstream",
    ];
    $pdf = "%PDF-1.4\n";
    foreach ($objs as $n => $o) {
        $pdf .= "$n 0 obj\n$o\nendobj\n";
    }
    return $pdf . "trailer\n<</Root 1 0 R$extra_trailer>>\n%%EOF\n";
}

$hoje_br = date('d/m/Y');
$ontem_br = date('d/m/Y', strtotime('-1 day'));
$cab = [[40, 'Data'], [100, 'Lançamentos'], [256, 'Descrição'], [416, 'Valor (R$)'], [500, 'Saldo (R$)']];
$extrato = function (string $saldo_hoje) use ($cab, $hoje_br, $ontem_br): array {
    return [
        [780, [[40, 'Extrato conta corrente']]],
        [740, $cab],
        [720, [[40, $hoje_br], [510, $saldo_hoje]]],
        [700, [[40, $hoje_br], [100, 'PIX ENVIADO'], [256, 'FULANO DE TAL'], [430, '-50,00']]],
        [680, [[40, $hoje_br], [100, 'COMPRA DÉBITO'], [256, 'MERCADO'], [430, '-30,00']]],
        [668, [[256, 'CENTRO']]],
        [648, [[40, $ontem_br], [510, '1.080,00']]],
        [628, [[40, $ontem_br], [100, 'PIX RECEBIDO'], [256, 'CICLANO'], [430, '1.000,00']]],
        [600, [[40, 'Posição consolidada']]],
        [580, [[40, 'Saldo'], [500, '1.000,00']]],
    ];
};

foreach ([false, true] as $glifos) {
    $modo = $glifos ? 'letra a letra' : 'palavra inteira';
    $r = importacao_ler(pdf_teste($extrato('1.000,00'), $glifos));
    igual('pdf', $r['formato'], "PDF ($modo): formato");
    igual(3, count($r['linhas']), "PDF ($modo): três lançamentos, sem as linhas de saldo nem o rodapé");
    igual(['PIX ENVIADO — FULANO DE TAL', 'COMPRA DÉBITO — MERCADO CENTRO', 'PIX RECEBIDO — CICLANO'], array_column($r['linhas'], 'descricao'), "PDF ($modo): tipo + descrição, linha quebrada unida");
    igual([-5000, -3000, 100000], array_column($r['linhas'], 'valor'), "PDF ($modo): valores e sinais");
    igual(1, $r['verificado'], "PDF ($modo): um intervalo de saldo conferido");
}

espera_erro(fn() => importacao_ler(pdf_teste($extrato('1.001,00'))), 'não batem com o saldo', 'PDF: leitura que não bate com o saldo impresso é recusada');
espera_erro(fn() => importacao_ler(pdf_teste([[700, [[40, 'Um documento qualquer']]]])), 'não encontrei a tabela', 'PDF sem tabela de extrato é recusado');
espera_erro(fn() => importacao_ler(pdf_teste($extrato('1.000,00'), false, ' /Encrypt 9 0 R')), 'protegido', 'PDF protegido é recusado');
$bomba = gzcompress(str_repeat(' ', PDF_MAX_STREAM + 1024), 9);
verificar(strlen($bomba) < IMPORTACAO_MAX_BYTES, 'bomba cabe no limite de upload');
espera_erro(fn() => importacao_ler(pdf_teste([], false, '', $bomba)), 'grande demais', 'PDF: stream que descomprime além do teto é recusado');

// importação completa de um PDF (prévia + gravação)
novo_usuario('pdf', 10000);
db_alterar("UPDATE movimentacoes SET data_movimento = ? WHERE usuario_id = ? AND tipo = 'saldo_inicial'", [date('Y-m-d', strtotime('-30 days')), uid()]);
$p = importacao_preparar(importacao_ler(pdf_teste($extrato('1.000,00'), true)));
igual(1, $p['verificado'], 'prévia leva a conferência do PDF');
$r = importacao_confirmar($p, [0 => null, 1 => null, 2 => null], 'extrato.pdf', 'h');
igual(3, $r['importadas'], 'PDF: três lançamentos importados');
igual('pdf', db_valor('SELECT formato FROM importacoes WHERE id = ?', [$r['importacao_id']]), 'importação registrada como PDF');
igual(10000 + 100000 - 8000, saldo_atual(), 'PDF: saldo atualizado');

// Layout em blocos por dia, sem cabeçalho de colunas (como o PDF do Nubank)
$dia = mb_strtoupper(strtr(date('d M Y'), ['Feb' => 'FEV', 'Apr' => 'ABR', 'May' => 'MAI', 'Aug' => 'AGO', 'Sep' => 'SET', 'Oct' => 'OUT', 'Dec' => 'DEZ']));
$nubank = function (string $total_saidas_dia) use ($dia): array {
    return [
        [800, [[336, 'Saldo inicial'], [515, '5,09']]],
        [790, [[336, 'Rendimento líquido'], [511, '+0,05']]],
        [780, [[336, 'Total de entradas'], [495, '+64,00']]],
        [770, [[336, 'Total de saídas'], [499, '-68,40']]],
        [760, [[336, 'Saldo final do período'], [517, '0,74']]],
        [740, [[57, 'Movimentações']]],
        [720, [[58, $dia], [120, 'Total de entradas'], [498, '+ 64,00']]],
        [705, [[120, 'Valor adicionado na conta por'], [262, 'Valor adicionado para Pix'], [505, '59,40']]],
        [695, [[120, 'cartão de crédito']]],
        [685, [[120, 'Transferência recebida pelo Pix'], [262, 'FULANO DE TAL - BANCO X'], [507, '4,60']]],
        [675, [[120, 'Total de saídas'], [499, $total_saidas_dia]]],
        [665, [[120, 'Transferência enviada pelo Pix'], [262, 'LOJA FICTÍCIA - Agência: 1'], [505, '64,00']]],
        [655, [[262, 'Conta: 123-4']]],
        [645, [[120, 'Pagamento de fatura'], [508, '4,40']]],
        [600, [[57, 'Tem alguma dúvida? Mande uma mensagem']]],
        [590, [[109, 'Extrato gerado dia 30'], [517, '1 de 1']]],
    ];
};
$rn = importacao_ler(pdf_teste($nubank('- 68,40')));
igual(4, count($rn['linhas']), 'PDF blocos por dia: quatro lançamentos, sem rodapé');
igual([5940, 460, -6400, -440], array_column($rn['linhas'], 'valor'), 'PDF blocos por dia: sinal vem da seção (entradas/saídas)');
igual('Valor adicionado na conta por cartão de crédito — Valor adicionado para Pix', $rn['linhas'][0]['descricao'], 'PDF blocos por dia: texto em duas colunas e várias linhas');
igual('Transferência enviada pelo Pix — LOJA FICTÍCIA - Agência: 1 Conta: 123-4', $rn['linhas'][2]['descricao'], 'PDF blocos por dia: continuação da contraparte');
igual(5, $rn['verificado'], 'PDF blocos por dia: 2 seções + 2 totais + saldo final conferidos');
espera_erro(fn() => importacao_ler(pdf_teste($nubank('- 68,41'))), 'total do dia', 'PDF blocos por dia: total do dia divergente é recusado');
