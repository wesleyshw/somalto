<?php
novo_usuario('recorr', 100000);
$mes_passado = date('Y-m-d', strtotime(date('Y-m-01') . ' -1 month'));
$d = divida_salvar(null, ['descricao' => 'Internet', 'credor' => 'Provedor', 'valor_total' => '99,90', 'num_parcelas' => '1',
    'vencimento' => substr($mes_passado, 0, 8) . '10', 'recorrente' => '1']);
$f = fonte_salvar(null, ['nome' => 'Salário', 'tipo' => 'salario', 'valor_previsto' => '2000', 'dia_recebimento' => '28', 'recorrente' => '1']);
db_alterar('UPDATE fontes_renda SET criado_em = ? WHERE id = ?', [$mes_passado . ' 00:00:00', $f]);
$r1 = gerar_recorrencias(uid());
$r2 = gerar_recorrencias(uid());
igual(1, $r1['dividas'], 'gera a conta do mês');
igual(1, $r1['recebimentos'], 'gera o recebimento previsto do mês');
igual(['dividas' => 0, 'recebimentos' => 0], $r2, 'rodar de novo não duplica');
igual(2, (int) db_valor("SELECT COUNT(*) FROM dividas WHERE usuario_id = ? AND descricao = 'Internet'", [uid()]), 'raiz + mês atual');
espera_erro(fn() => divida_salvar(null, ['descricao' => 'Parcelada', 'credor' => 'X Y', 'valor_total' => '10', 'num_parcelas' => '2', 'vencimento' => hoje(), 'recorrente' => '1']),
    '1 parcela', 'recorrente parcelada recusada');
divida_parar_recorrencia($d);
$prox = date('Y-m-d', strtotime(date('Y-m-01') . ' +1 month'));
igual(0, gerar_recorrencias(uid(), $prox)['dividas'], 'recorrência parada não gera mais');
verificar(count(alertas_usuario(uid())) >= 1, 'alertas incluem conta atrasada/vencendo');

// Simulador: caso conhecido sem juros
$s = simular_quitacao([
    ['id' => 1, 'descricao' => 'A', 'saldo' => 30000, 'parcela' => 10000, 'taxa_bp' => 0],
    ['id' => 2, 'descricao' => 'B', 'saldo' => 10000, 'parcela' => 5000, 'taxa_bp' => 0],
], 5000, 'bola_de_neve');
igual(2, $s['meses'], 'bola de neve sem juros: 2 meses');
igual(40000, $s['total_pago'], 'total pago = soma dos saldos');
igual(2, $s['ordem'][0]['id'], 'bola de neve quita a menor primeiro');
$av = simular_quitacao([
    ['id' => 1, 'descricao' => 'Cartão', 'saldo' => 500000, 'parcela' => 20000, 'taxa_bp' => 1000],
    ['id' => 2, 'descricao' => 'Loja', 'saldo' => 100000, 'parcela' => 20000, 'taxa_bp' => 100],
], 30000, 'avalanche');
$bn = simular_quitacao([
    ['id' => 1, 'descricao' => 'Cartão', 'saldo' => 500000, 'parcela' => 20000, 'taxa_bp' => 1000],
    ['id' => 2, 'descricao' => 'Loja', 'saldo' => 100000, 'parcela' => 20000, 'taxa_bp' => 100],
], 30000, 'bola_de_neve');
verificar($av['juros_total'] <= $bn['juros_total'], 'avalanche paga menos juros');
verificar($av['concluiu'] && $bn['concluiu'], 'ambas concluem');
$sem_fim = simular_quitacao([['id' => 9, 'descricao' => 'Agiota', 'saldo' => 100000, 'parcela' => 1000, 'taxa_bp' => 5000]], 0, 'avalanche');
verificar(!$sem_fim['concluiu'], 'juros maiores que a parcela: não conclui, sem erro');
// Transação aninhada: falha interna desfaz tudo
$antes = (int) db_valor('SELECT COUNT(*) FROM categorias WHERE usuario_id = ?', [uid()]);
try {
    db_transacao(function () {
        categoria_criar('Categoria temporária');
        db_transacao(fn() => throw new DomainException('falha'));
    });
} catch (DomainException $e) {
}
igual($antes, (int) db_valor('SELECT COUNT(*) FROM categorias WHERE usuario_id = ?', [uid()]), 'transação aninhada desfaz a externa');
