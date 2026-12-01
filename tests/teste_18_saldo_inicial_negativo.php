<?php
// Saldo inicial negativo (conta no cheque especial ou devedora).

$id = novo_usuario('negativo');
onboarding_concluir(-15000, null);
igual(-15000, saldo_atual(), 'saldo inicial negativo vira saldo negativo');
$m = db_linha("SELECT natureza, valor FROM movimentacoes WHERE usuario_id = ? AND tipo = 'saldo_inicial'", [$id]);
verificar($m['natureza'] === 'saida' && db_para_centavos($m['valor']) === 15000, 'saldo inicial negativo é uma saída com valor positivo');
$ext = extrato(hoje(), hoje());
igual(-15000, $ext['saldo_final'], 'extrato fecha com o saldo negativo');
igual(0, resumo_mes()['saidas'], 'saldo inicial negativo não conta como gasto do mês');

// Pagamento continua bloqueado sem saldo (regra do documento)
$d = divida_salvar(null, ['descricao' => 'Conta de luz', 'credor' => 'Energia', 'valor_total' => '50,00', 'num_parcelas' => '1', 'vencimento' => hoje()]);
espera_erro(fn() => pagar_divida($d, 'parcela'), 'Saldo insuficiente', 'saldo negativo bloqueia pagamento');

// Recebimento tira do negativo
registrar_recebimento(20000, hoje(), 'Salário', null);
igual(5000, saldo_atual(), 'recebimento soma ao saldo negativo');

// Estorno do saldo inicial negativo devolve o valor
$mov = (int) db_valor("SELECT id FROM movimentacoes WHERE usuario_id = ? AND tipo = 'saldo_inicial'", [$id]);
estornar_movimentacao($mov, 'informei errado');
igual(20000, saldo_atual(), 'estorno do saldo inicial negativo devolve o valor');
