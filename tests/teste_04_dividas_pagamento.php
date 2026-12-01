<?php
novo_usuario('div', 100000); // R$ 1.000,00
$cat = (int) db_valor('SELECT id FROM categorias WHERE usuario_id = ? AND nome = ?', [uid(), 'Moradia']);
$d = divida_salvar(null, ['descricao' => 'Geladeira', 'credor' => 'Loja X', 'categoria_id' => (string) $cat,
    'valor_total' => '1.000,00', 'num_parcelas' => '3', 'vencimento' => hoje()]);
$div = divida_obter($d);
igual('333.33', $div['valor_parcela'], 'valor da parcela');
igual(33334, divida_valor_parcela($div, 3), 'última parcela absorve arredondamento');
igual(100000, divida_resumo($div)['saldo_devedor'], 'saldo devedor inicial');

// Saldo insuficiente (Figura 3)
$grande = divida_salvar(null, ['descricao' => 'Carro', 'credor' => 'Banco', 'categoria_id' => '', 'valor_total' => '50000',
    'num_parcelas' => '1', 'vencimento' => hoje()]);
espera_erro(fn() => pagar_divida($grande, 'parcela'), 'Saldo insuficiente', 'pagamento sem saldo recusado');
igual(100000, saldo_atual(), 'saldo intacto após recusa');
divida_cancelar($grande);
igual('cancelada', divida_obter($grande)['status'], 'cancelar dívida sem pagamento');

// Parcela
$mov = pagar_divida($d, 'parcela');
igual(100000 - 33333, saldo_atual(), 'saldo debitado da parcela');
$div = divida_obter($d);
igual(1, (int) $div['parcelas_pagas'], '1 parcela paga');
igual(somar_meses(hoje(), 1, (int) substr(hoje(), 8, 2)), $div['vencimento'], 'vencimento avança 1 mês');
espera_erro(fn() => divida_salvar($d, ['descricao' => 'Geladeira', 'credor' => 'Loja X', 'valor_total' => '900', 'num_parcelas' => '3', 'vencimento' => hoje()]),
    'não receberam pagamento', 'não edita dívida com pagamento');
espera_erro(fn() => divida_cancelar($d), 'pagamentos', 'não cancela dívida com pagamento');

// Parcial
pagar_divida($d, 'parcial', 10000);
$div = divida_obter($d);
igual('100.00', $div['pago_parcela_atual'], 'parcial acumulado');
igual(1, (int) $div['parcelas_pagas'], 'parcial não conta parcela');
igual(23333, divida_resumo($div)['restante_parcela'], 'restante da parcela após parcial');

// Antecipar as 2 restantes -> liquida
$calc = divida_calcular_pagamento($div, 'antecipar', 0, 2);
igual(23333 + 33334, $calc['principal'], 'principal da antecipação');
$ult = pagar_divida($d, 'antecipar', 0, 2);
$div = divida_obter($d);
igual('liquidada', $div['status'], 'dívida liquidada na última parcela');
igual(0, saldo_atual() - (100000 - 100000), 'saldo final zero');
espera_erro(fn() => pagar_divida($d, 'parcela'), 'não está pendente', 'não paga dívida liquidada');

// Estorno: só o último pagamento
espera_erro(fn() => estornar_movimentacao($mov, 'erro de lançamento'), 'mais recente', 'estorno fora de ordem recusado');
estornar_movimentacao($ult, 'teste de estorno');
$div = divida_obter($d);
igual('pendente', $div['status'], 'estorno reabre dívida');
igual(1, (int) $div['parcelas_pagas'], 'estorno restaura parcelas pagas');
igual('100.00', $div['pago_parcela_atual'], 'estorno restaura parcial');
igual(56667, saldo_atual(), 'estorno devolve o valor');
igual('estornada', movimentacao_obter($ult)['status'], 'original marcada estornada');
espera_erro(fn() => estornar_movimentacao($ult, 'de novo'), 'efetivadas', 'não estorna duas vezes');
igual(saldo_atual(), saldo_pelo_historico(uid()), 'saldo = histórico após estornos');
