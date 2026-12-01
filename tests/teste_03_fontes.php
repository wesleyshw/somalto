<?php
novo_usuario('fonte', 1000);
$f = fonte_salvar(null, ['nome' => 'Aluguel sala', 'tipo' => 'aluguel', 'valor_previsto' => '800', 'dia_recebimento' => '10', 'recorrente' => '']);
espera_erro(fn() => fonte_salvar(null, ['nome' => 'X', 'tipo' => 'outro', 'valor_previsto' => '1']), 'nome da fonte', 'nome curto recusado');
espera_erro(fn() => fonte_salvar(null, ['nome' => 'Bolsa', 'tipo' => 'hacker', 'valor_previsto' => '1']), 'Tipo', 'tipo inválido recusado');
espera_erro(fn() => fonte_salvar(null, ['nome' => 'Bolsa', 'tipo' => 'outro', 'valor_previsto' => '0', 'recorrente' => '1']), 'recebimentos mensais', 'recorrente exige valor e dia');
registrar_recebimento(80000, date('Y-m-d', strtotime('+5 days')), 'Aluguel previsto', $f);
espera_erro(fn() => fonte_inativar($f, false), 'Confirme', 'inativar com previsto pede confirmação');
igual('ativa', fonte_obter($f)['status'], 'fonte continua ativa sem confirmação');
igual(1, fonte_inativar($f, true), 'inativar confirmando cancela 1 previsto');
igual('inativa', fonte_obter($f)['status'], 'fonte inativa');
igual(0, count(fonte_previstos($f)), 'sem previstos após inativar');
espera_erro(fn() => fonte_salvar($f, ['nome' => 'Novo', 'tipo' => 'outro', 'valor_previsto' => '1']), 'ativas', 'não edita fonte inativa');
espera_erro(fn() => registrar_recebimento(100, hoje(), 'x x', $f), 'inativa', 'não recebe em fonte inativa');
fonte_reativar($f);
igual('ativa', fonte_obter($f)['status'], 'reativar');
