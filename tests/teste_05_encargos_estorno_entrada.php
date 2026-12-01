<?php
novo_usuario('enc', 200000);
$venc = date('Y-m-d', strtotime('-30 days'));
$d = divida_salvar(null, ['descricao' => 'Conta de luz', 'credor' => 'Energisa', 'valor_total' => '100,00', 'num_parcelas' => '1',
    'vencimento' => $venc, 'multa_pct' => '2', 'juros_mes_pct' => '1']);
$div = divida_obter($d);
verificar(divida_resumo($div)['atrasada'], 'dívida marcada como atrasada');
$calc = divida_calcular_pagamento($div, 'parcela');
igual(200, $calc['encargos']['multa'], 'multa 2% de 100,00');
igual(100, $calc['encargos']['juros'], 'juros 1% ao mês por 30 dias');
igual(10300, $calc['total'], 'total com encargos');
$mov = pagar_divida($d, 'parcela');
igual(200000 - 10300, saldo_atual(), 'saldo debitado com encargos');
igual('3.00', movimentacao_obter($mov)['valor_encargos'], 'encargos gravados');

// Estorno de entrada não pode deixar saldo negativo
$r = registrar_recebimento(5000, hoje(), 'Pix recebido', null);
$inicial = (int) db_valor("SELECT id FROM movimentacoes WHERE usuario_id = ? AND tipo = 'saldo_inicial'", [uid()]);
espera_erro(fn() => estornar_movimentacao($inicial, 'lançado errado'), 'negativo', 'estorno que negativa saldo é recusado');
estornar_movimentacao($r, 'valor duplicado');
igual(200000 - 10300, saldo_atual(), 'estorno de recebimento retira valor');
espera_erro(fn() => estornar_movimentacao($r, 'x'), 'motivo', 'motivo curto recusado');
