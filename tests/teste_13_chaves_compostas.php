<?php
// Chaves estrangeiras compostas: o próprio banco recusa ligar registros de usuários diferentes,
// mesmo que o código PHP esqueça de conferir o dono.

$a = novo_usuario('fk-a', 10000);
$cat_a = (int) db_valor("SELECT id FROM categorias WHERE usuario_id = ? LIMIT 1", [$a]);
$fonte_a = fonte_salvar(null, ['nome' => 'Salário A', 'tipo' => 'salario', 'valor_previsto' => '100', 'dia_recebimento' => '5']);
$div_a = divida_salvar(null, ['descricao' => 'Conta A', 'credor' => 'Credor', 'valor_total' => '10,00', 'num_parcelas' => '1', 'vencimento' => hoje()]);
$mov_a = (int) db_valor("SELECT id FROM movimentacoes WHERE usuario_id = ? LIMIT 1", [$a]);
$b = novo_usuario('fk-b', 10000);

$recusa = function (string $sql, array $p, string $desc) {
    try {
        db_executar($sql, $p);
        verificar(false, $desc . ' (o banco aceitou)');
    } catch (mysqli_sql_exception $e) {
        verificar($e->getCode() === 1452, $desc . ' (erro ' . $e->getCode() . ')');
    }
};
$base = "INSERT INTO movimentacoes (usuario_id, tipo, natureza, valor, descricao, data_movimento, status, %s) VALUES (?, 'pagamento', 'saida', 1, 'x', CURDATE(), 'efetivada', ?)";
$recusa(sprintf($base, 'categoria_id'), [$b, $cat_a], 'FK composta: movimentação de B com categoria de A');
$recusa(sprintf($base, 'fonte_id'), [$b, $fonte_a], 'FK composta: movimentação de B com fonte de A');
$recusa(sprintf($base, 'divida_id'), [$b, $div_a], 'FK composta: movimentação de B com dívida de A');
$recusa(sprintf($base, 'estorno_de_id'), [$b, $mov_a], 'FK composta: estorno de B apontando movimentação de A');
$recusa("INSERT INTO dividas (usuario_id, categoria_id, descricao, credor, valor_total, valor_parcela, dia_vencimento, vencimento) VALUES (?, ?, 'x', 'y', 1, 1, 1, CURDATE())",
    [$b, $cat_a], 'FK composta: dívida de B com categoria de A');

// O caso legítimo continua funcionando
$cat_b = (int) db_valor("SELECT id FROM categorias WHERE usuario_id = ? LIMIT 1", [$b]);
db_executar(sprintf($base, 'categoria_id'), [$b, $cat_b]);
verificar(true, 'FK composta: categoria do próprio usuário é aceita');
