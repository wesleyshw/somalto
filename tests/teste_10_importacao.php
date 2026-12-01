<?php
// Importação de extrato bancário (OFX/CSV).

// ---- valores e datas
igual(123456, importacao_valor('1.234,56'), 'valor BR com milhar');
igual(123456, importacao_valor('1,234.56'), 'valor US com milhar');
igual(-1230, importacao_valor('R$ -12,30'), 'valor com R$ e sinal');
igual(-1230, importacao_valor('(12,30)'), 'valor entre parênteses é negativo');
igual(-1230, importacao_valor('12,30-'), 'valor com sinal no fim');
igual(-5000, importacao_valor('-50.00'), 'valor OFX');
igual(123400, importacao_valor('1.234'), 'ponto seguido de 3 dígitos é milhar');
igual(150, importacao_valor('1,5'), 'uma casa decimal');
igual(null, importacao_valor('abc'), 'texto não é valor');
igual(null, importacao_valor('999999999999999'), 'valor absurdo recusado');
igual('2026-11-05', importacao_data('20261105120000[-3:BRT]'), 'data OFX');
igual('2026-11-05', importacao_data('05/11/2026'), 'data BR');
igual('2026-11-05', importacao_data('5/11/26'), 'data BR curta');
igual('2026-11-05', importacao_data('2026-11-05'), 'data ISO');
igual(null, importacao_data('31/02/2026'), 'data inexistente');

// ---- OFX 1.x (SGML, Windows-1252)
$d1 = date('Ymd', strtotime('-3 days'));
$d2 = date('Ymd', strtotime('-2 days'));
$d3 = date('Ymd', strtotime('-1 day'));
$ofx = "OFXHEADER:100\r\nDATA:OFXSGML\r\nCHARSET:1252\r\n\r\n<OFX><BANKMSGSRSV1><STMTTRNRS><STMTRS><BANKACCTFROM><BANKID>0341<ACCTID>12345-6</BANKACCTFROM>"
    . "<BANKTRANLIST>"
    . "<STMTTRN><TRNTYPE>CREDIT<DTPOSTED>{$d1}100000[-3:BRT]<TRNAMT>2500.00<FITID>A1<MEMO>SALARIO EMPRESA</STMTTRN>"
    . "<STMTTRN><TRNTYPE>DEBIT<DTPOSTED>{$d2}<TRNAMT>-89.90<FITID>A2<NAME>PADARIA<MEMO>PADARIA S\xC3O JO\xC3O</STMTTRN>"
    . "<STMTTRN><TRNTYPE>DEBIT<DTPOSTED>{$d3}<TRNAMT>-150,00<FITID>A3<MEMO>MERCADO &amp; CIA</STMTTRN>"
    . "<STMTTRN><TRNTYPE>DEBIT<DTPOSTED>{$d3}<TRNAMT>0.00<FITID>A4<MEMO>TARIFA ZERADA</STMTTRN>"
    . "</BANKTRANLIST></STMTRS></STMTTRNRS></BANKMSGSRSV1></OFX>";
$lido = importacao_ler($ofx);
igual('ofx', $lido['formato'], 'OFX reconhecido');
igual(3, count($lido['linhas']), 'OFX: 3 lançamentos (zerado ignorado)');
igual(1, $lido['ignoradas'], 'OFX: 1 ignorada');
igual('PADARIA — PADARIA SÃO JOÃO', $lido['linhas'][1]['descricao'], 'OFX: Windows-1252 convertido e NAME + MEMO');
igual('MERCADO & CIA', $lido['linhas'][2]['descricao'], 'OFX: entidade decodificada');
igual(-15000, $lido['linhas'][2]['valor'], 'OFX: valor com vírgula');

// ---- prévia e importação
$uid_imp = novo_usuario('importa', 10000); // saldo R$ 100,00
db_alterar("UPDATE movimentacoes SET data_movimento = ? WHERE usuario_id = ? AND tipo = 'saldo_inicial'", [date('Y-m-d', strtotime('-30 days')), $uid_imp]);
$previa = importacao_preparar($lido);
igual(['nova', 'nova', 'nova'], array_column($previa['linhas'], 'situacao'), 'prévia: todas novas');
$cat = (int) db_valor("SELECT id FROM categorias WHERE usuario_id = ? AND nome = 'Alimentação'", [$uid_imp]);
$r = importacao_confirmar($previa, [0 => null, 1 => (string) $cat, 2 => (string) $cat], 'extrato.ofx', hash('sha256', $ofx));
igual(3, $r['importadas'], 'importou 3');
igual(10000 + 250000 - 8990 - 15000, saldo_atual(), 'saldo atualizado pela importação');
igual(saldo_atual(), saldo_pelo_historico($uid_imp), 'saldo gravado = histórico');
igual('recebimento', db_valor('SELECT tipo FROM movimentacoes WHERE importacao_id = ? AND natureza = \'entrada\'', [$r['importacao_id']]), 'entrada vira recebimento');
igual(2, (int) db_valor("SELECT COUNT(*) FROM movimentacoes WHERE importacao_id = ? AND tipo = 'pagamento' AND divida_id IS NULL AND categoria_id = ?", [$r['importacao_id'], $cat]), 'saídas viram pagamentos avulsos com categoria');

// mesmo arquivo de novo: tudo duplicado
$previa2 = importacao_preparar(importacao_ler($ofx));
igual(['duplicada', 'duplicada', 'duplicada'], array_column($previa2['linhas'], 'situacao'), 'reenvio: tudo já importado');
espera_erro(fn() => importacao_confirmar($previa2, [0 => null], 'x.ofx', 'h'), 'Seleção inválida', 'linha duplicada não pode ser escolhida');
// prévia antiga confirmada depois (outra aba): não duplica
espera_erro(fn() => importacao_confirmar($previa, [0 => null], 'extrato.ofx', 'h'), 'já foram importados', 'prévia antiga não importa de novo');
igual(1, (int) db_valor('SELECT COUNT(*) FROM importacoes WHERE usuario_id = ?', [$uid_imp]), 'importação recusada não deixa registro');

// sugestão de categoria aprendida
$csv_sug = "Data;Descrição;Valor\n" . date('d/m/Y') . ";PADARIA — PADARIA SÃO JOÃO;-12,00\n";
$p = importacao_preparar(importacao_ler($csv_sug));
igual($cat, $p['linhas'][0]['categoria_id'], 'categoria sugerida pela última importação da mesma descrição');

// estorno de pagamento importado devolve o saldo
$antes = saldo_atual();
$mov = (int) db_valor("SELECT id FROM movimentacoes WHERE importacao_id = ? AND tipo = 'pagamento' ORDER BY id LIMIT 1", [$r['importacao_id']]);
estornar_movimentacao($mov, 'lançado errado');
igual($antes + 8990, saldo_atual(), 'estorno de pagamento importado devolve o valor');
igual(saldo_atual(), saldo_pelo_historico($uid_imp), 'saldo = histórico após estorno');

// ---- CSV: cabeçalho após linhas de título, separador ;, linha de saldo, crédito/débito
$hoje_br = date('d/m/Y');
$csv = "Extrato de conta corrente\nAgência 1234 Conta 5678\n"
    . "Data;Histórico;Crédito (R$);Débito (R$);Saldo (R$)\n"
    . date('d/m/Y', strtotime('-40 days')) . ";Saldo Anterior;;;1.000,00\n"
    . "$hoje_br;Pix recebido;300,00;;1.300,00\n"
    . "$hoje_br;Conta de luz;;120,50;1.179,50\n"
    . date('d/m/Y', strtotime('-40 days')) . ";Compra antiga;;10,00;1.169,50\n"
    . date('d/m/Y', strtotime('+5 days')) . ";Agendado;;50,00;1.119,50\n";
$lc = importacao_ler($csv);
igual('csv', $lc['formato'], 'CSV reconhecido');
igual(4, count($lc['linhas']), 'CSV: linha de saldo ignorada');
igual([30000, -12050], [$lc['linhas'][0]['valor'], $lc['linhas'][1]['valor']], 'CSV: crédito positivo, débito negativo');
$pc = importacao_preparar($lc);
igual(['nova', 'nova', 'anterior', 'futura'], array_column($pc['linhas'], 'situacao'), 'CSV: anterior ao saldo inicial e futura');
igual([true, true, false, false], array_column($pc['linhas'], 'marcada'), 'CSV: só as novas vêm marcadas');
espera_erro(fn() => importacao_confirmar($pc, [3 => null], 'x.csv', 'h'), 'Seleção inválida', 'linha futura não pode ser importada');

// lançamento manual parecido
registrar_recebimento(4200, hoje(), 'Venda manual', null);
$pp = importacao_preparar(importacao_ler("data,descricao,valor\n" . date('Y-m-d') . ",VENDA,42.00\n"));
igual('parecida', $pp['linhas'][0]['situacao'], 'mesma data e valor de lançamento manual = parecida');
verificar($pp['linhas'][0]['marcada'] === false, 'parecida vem desmarcada');

// fatura de cartão: gastos positivos + inverter
$fat = importacao_ler("date,title,amount\n" . date('Y-m-d') . ",Restaurante,45.90\n", true);
igual(-4590, $fat['linhas'][0]['valor'], 'inverter: gasto positivo vira saída');

// saldo pode ficar negativo na importação (extrato = fatos já ocorridos, ex.: limite da conta)
$pobre = novo_usuario('pobre', 1000); // R$ 10,00
$pi = importacao_preparar(importacao_ler("Data;Descrição;Valor\n$hoje_br;Compra grande;-50,00\n$hoje_br;Pix;100,00\n"));
importacao_confirmar($pi, [0 => null, 1 => null], 'a.csv', 'h');
igual(1000 + 10000 - 5000, saldo_atual(), 'entrada e saída do mesmo dia');
$pi2 = importacao_preparar(importacao_ler("Data;Descrição;Valor\n$hoje_br;Compra enorme;-9.000,00\n"));
igual(6000 - 900000, importacao_saldo_projetado($pi2, saldo_atual()), 'prévia projeta o saldo negativo');
importacao_confirmar($pi2, [0 => null], 'b.csv', 'h');
igual(6000 - 900000, saldo_atual(), 'importação pode deixar o saldo negativo (uso do limite)');
igual(saldo_atual(), saldo_pelo_historico($pobre), 'saldo negativo confere com o histórico');

// layout do Itaú: colunas "Lançamentos" (tipo) + "Descrição" (favorecido), linhas só de saldo, Pix com cartão
$itau = "Data;Lançamentos;Descrição;Valor (R$);Saldo (R$)\n"
    . "$hoje_br;;;;1.234,56\n"
    . "$hoje_br;PIX ENVIADO COM CARTÃO;LOJA EXEMPLO;-686,67;\n"
    . "$hoje_br;CRÉDITO LIBERADO PARA PIX;CARTAO 0000;686,67;\n"
    . "$hoje_br;COMPRA DÉBITO;MERCADO EXEMPLO;-24,70;\n"
    . "$hoje_br;COMPRA DÉBITO;DROGASIL 0001;-60,02;\n"
    . "$hoje_br;PAGAMENTO DE BOLETO;CLARO-CO PRE PAGO;-20,00;\n"
    . "$hoje_br;PAGAMENTO DE IMPOSTO;IOF;-5,28;\n";
$li = importacao_ler($itau);
igual(6, count($li['linhas']), 'Itaú: linha só de saldo ignorada');
igual('PIX ENVIADO COM CARTÃO — LOJA EXEMPLO', $li['linhas'][0]['descricao'], 'Itaú: tipo + favorecido na descrição');
$pit = importacao_preparar($li);
igual(['compensada', 'compensada', 'nova', 'nova', 'nova', 'nova'], array_column($pit['linhas'], 'situacao'), 'Pix com cartão + crédito liberado se anulam');
verificar(!$pit['linhas'][0]['marcada'] && importacao_selecionavel($pit['linhas'][0]), 'par compensado vem desmarcado, mas pode ser escolhido');
$nomes = array_column(categorias_listar(), 'id', 'nome');
igual([$nomes['Alimentação'], $nomes['Saúde'], $nomes['Contas e serviços'], $nomes['Contas e serviços']], array_column(array_slice($pit['linhas'], 2), 'categoria_id'), 'categoria sugerida por palavra-chave');

// PDF recusado com orientação
espera_erro(fn() => importacao_ler("%PDF-1.7\n..."), 'OFX', 'PDF recusado com orientação para exportar OFX/CSV');

// isolamento: outro usuário importa o mesmo OFX normalmente
novo_usuario('outro', 5000);
db_alterar("UPDATE movimentacoes SET data_movimento = ? WHERE usuario_id = ? AND tipo = 'saldo_inicial'", [date('Y-m-d', strtotime('-30 days')), uid()]);
igual(['nova', 'nova', 'nova'], array_column(importacao_preparar(importacao_ler($ofx))['linhas'], 'situacao'), 'chaves de importação são por usuário');
espera_erro(fn() => importacao_confirmar($previa, [1 => (string) $cat], 'x.ofx', 'h'), 'Categoria inválida', 'categoria de outro usuário recusada');

// erros de arquivo
espera_erro(fn() => importacao_ler("nome,idade\nAna,30\n"), 'Não reconheci as colunas', 'CSV sem colunas reconhecidas');
espera_erro(fn() => importacao_ler(''), 'até 2 MB', 'arquivo vazio');
$muitas = "Data;Descrição;Valor\n" . str_repeat("$hoje_br;Item;-1,00\n", IMPORTACAO_MAX_LINHAS + 1);
espera_erro(fn() => importacao_ler($muitas), 'o máximo por importação', 'arquivo com linhas demais');

// duas compras iguais no mesmo dia continuam sendo duas
$dup = importacao_ler("Data;Descrição;Valor\n$hoje_br;Café;-5,00\n$hoje_br;Café;-5,00\n");
$ch = importacao_chaves($dup['linhas']);
verificar($ch[0] !== $ch[1], 'linhas idênticas no mesmo arquivo têm chaves diferentes');

// Nubank: CSV "Data,Valor,Identificador,Descrição" e OFX com o mesmo UUID; os dois lados do
// "Pix no crédito" repetem o identificador no CSV. Reenviar em outro formato = "já importada".
novo_usuario('nubank', 10000);
db_alterar("UPDATE movimentacoes SET data_movimento = ? WHERE usuario_id = ? AND tipo = 'saldo_inicial'", [date('Y-m-d', strtotime('-30 days')), uid()]);
$d_iso = date('Y-m-d'); $d_ofx = date('Ymd');
$u1 = '6912a0b1-1111-4aaa-8bbb-000000000001'; $u2 = '6912a0b1-2222-4aaa-8bbb-000000000002';
$nu_csv = "Data,Valor,Identificador,Descrição\n"
    . date('d/m/Y') . ",59.40,$u1,Valor adicionado na conta por cartão de crédito\n"
    . date('d/m/Y') . ",-59.40,$u1,Transferência enviada pelo Pix - LOJA FICTÍCIA\n"
    . date('d/m/Y') . ",-4.40,$u2,Pagamento de fatura\n";
$nu_ofx = "OFXHEADER:100\nDATA:OFXSGML\n<OFX><BANKMSGSRSV1><STMTTRNRS><STMTRS><BANKACCTFROM><BANKID>0260</BANKID><ACCTID>1234-5</ACCTID></BANKACCTFROM><BANKTRANLIST>"
    . "<STMTTRN><TRNTYPE>CREDIT</TRNTYPE><DTPOSTED>{$d_ofx}000000[-3:BRT]</DTPOSTED><TRNAMT>59.40</TRNAMT><FITID>$u1</FITID><MEMO>Valor adicionado na conta por cartão de crédito</MEMO></STMTTRN>"
    . "<STMTTRN><TRNTYPE>DEBIT</TRNTYPE><DTPOSTED>{$d_ofx}000000[-3:BRT]</DTPOSTED><TRNAMT>-59.40</TRNAMT><FITID>6912a0b1-3333-4aaa-8bbb-000000000003</FITID><MEMO>Transferência enviada pelo Pix - LOJA FICTÍCIA</MEMO></STMTTRN>"
    . "<STMTTRN><TRNTYPE>DEBIT</TRNTYPE><DTPOSTED>{$d_ofx}000000[-3:BRT]</DTPOSTED><TRNAMT>-4.40</TRNAMT><FITID>$u2</FITID><MEMO>Pagamento de fatura</MEMO></STMTTRN>"
    . "</BANKTRANLIST></STMTRS></STMTTRNRS></BANKMSGSRSV1></OFX>";
$pn = importacao_preparar(importacao_ler($nu_csv));
igual(['compensada', 'compensada', 'nova'], array_column($pn['linhas'], 'situacao'), 'Nubank CSV: Pix no crédito se anula, fatura é nova');
importacao_confirmar($pn, [0 => null, 1 => null, 2 => null], 'nu.csv', 'h');
$po = importacao_preparar(importacao_ler($nu_ofx));
igual(['duplicada', 'parecida', 'duplicada'], array_column($po['linhas'], 'situacao'), 'Nubank: OFX depois do CSV reconhece pelo UUID (e o lado sem UUID igual como parecido)');

// Receber e pagar o mesmo valor no mesmo dia não é par que se anula (só o crédito do cartão para Pix é)
$pr = importacao_preparar(importacao_ler("Data;Descrição;Valor\n" . date('d/m/Y') . ";Transferência recebida pelo Pix - FULANO;100,00\n" . date('d/m/Y') . ";Pagamento de fatura;-100,00\n"));
igual(['nova', 'nova'], array_column($pr['linhas'], 'situacao'), 'recebimento e pagamento de mesmo valor continuam lançamentos reais');
