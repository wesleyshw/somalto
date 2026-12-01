<?php
$id = novo_usuario('onb');
espera_erro(fn() => onboarding_concluir(0, null), 'saldo inicial ou cadastre', 'onboarding exige saldo ou fonte');
onboarding_concluir(0, ['nome' => 'Salário', 'tipo' => 'salario', 'valor_previsto' => '3000,00', 'dia_recebimento' => '5', 'recorrente' => '1']);
igual(1, (int) db_valor('SELECT onboarding_concluido FROM usuarios WHERE id = ?', [$id]), 'onboarding concluído só com fonte');
espera_erro(fn() => onboarding_concluir(100, null), 'já foi concluída', 'onboarding não repete');

$id2 = novo_usuario('rec', 100000);
igual(100000, saldo_atual(), 'saldo inicial creditado');
$m = registrar_recebimento(50000, hoje(), 'Freela', null);
igual(150000, saldo_atual(), 'recebimento efetivado soma');
$futuro = date('Y-m-d', strtotime('+10 days'));
$p = registrar_recebimento(20000, $futuro, 'Aluguel futuro', null);
igual('prevista', movimentacao_obter($p)['status'], 'data futura vira prevista');
igual(150000, saldo_atual(), 'prevista não altera saldo');
confirmar_recebimento($p);
igual(170000, saldo_atual(), 'confirmar prevista soma');
igual(hoje(), movimentacao_obter($p)['data_movimento'], 'confirmação antecipada usa hoje');
espera_erro(fn() => confirmar_recebimento($p), 'não encontrado', 'não confirma duas vezes');
igual(saldo_atual(), saldo_pelo_historico($id2), 'saldo gravado = saldo do histórico');
