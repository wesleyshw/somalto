<?php
$a = novo_usuario('iso-a', 100000);
$da = divida_salvar(null, ['descricao' => 'Dívida de A', 'credor' => 'Credor A', 'valor_total' => '100', 'num_parcelas' => '1', 'vencimento' => hoje()]);
$fa = fonte_salvar(null, ['nome' => 'Fonte de A', 'tipo' => 'outro', 'valor_previsto' => '10']);
$ma = registrar_recebimento(1000, hoje(), 'Receb A', null);
$ca = (int) db_valor('SELECT id FROM categorias WHERE usuario_id = ? LIMIT 1', [$a]);

$b = novo_usuario('iso-b', 100000);
igual(null, divida_obter($da), 'B não vê dívida de A');
igual(null, fonte_obter($fa), 'B não vê fonte de A');
igual(null, movimentacao_obter($ma), 'B não vê movimentação de A');
igual(null, categoria_obter($ca), 'B não vê categoria de A');
espera_erro(fn() => pagar_divida($da, 'parcela'), 'não encontrada', 'B não paga dívida de A');
espera_erro(fn() => estornar_movimentacao($ma, 'tentativa indevida'), 'efetivadas', 'B não estorna movimento de A');
espera_erro(fn() => fonte_inativar($fa, true), 'não encontrada', 'B não inativa fonte de A');
espera_erro(fn() => registrar_recebimento(100, hoje(), 'abc', $fa), 'inválida', 'B não usa fonte de A');
espera_erro(fn() => divida_salvar(null, ['descricao' => 'xx', 'credor' => 'yy', 'categoria_id' => (string) $ca, 'valor_total' => '1', 'num_parcelas' => '1', 'vencimento' => hoje()]),
    'Categoria inválida', 'B não usa categoria de A');
espera_erro(fn() => divida_cancelar($da), 'não encontrada', 'B não cancela dívida de A');
igual(0, count(array_filter(movimentacoes_listar(['limite' => 200]), fn($m) => (int) $m['usuario_id'] !== $b)), 'lista de B só tem dados de B');
logar_como($a);
igual(101000, saldo_atual(), 'saldo de A intacto');
