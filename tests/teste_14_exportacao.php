<?php
// Exportação LGPD em fluxo: CSV gravado linha a linha, memória constante.

$u = novo_usuario('export', 10000);
registrar_recebimento(500, hoje(), '=HYPERLINK("http://exemplo.invalid")', null);
$outro = novo_usuario('export-outro', 7777);
logar_como($u);

$sql = 'SELECT id, tipo, valor, descricao FROM movimentacoes WHERE usuario_id = ? ORDER BY id';
$arq = tempnam(sys_get_temp_dir(), 'teste-csv-');
$n = exportar_csv_arquivo($arq, $sql, [$u], ['id', 'tipo', 'valor', 'descricao']);
$csv = file_get_contents($arq);
igual(2, $n, 'exportação: só as linhas do usuário (saldo inicial + recebimento)');
verificar(str_starts_with($csv, "\xEF\xBB\xBFid;tipo;valor;descricao"), 'exportação: BOM e cabeçalho');
verificar(str_contains($csv, "'=HYPERLINK"), 'exportação: fórmula neutralizada com apóstrofo');
verificar(!str_contains($csv, '77.77'), 'exportação: nada de outro usuário');

// Memória constante: 32 mil lançamentos exportados sem crescer o pico de memória do PHP
db_executar("INSERT INTO movimentacoes (usuario_id, tipo, natureza, valor, descricao, data_movimento, status)
             SELECT usuario_id, 'recebimento', 'entrada', 1.00, REPEAT('x', 120), data_movimento, 'efetivada' FROM movimentacoes WHERE usuario_id = ?", [$u]);
for ($i = 0; $i < 14; $i++) {
    db_executar("INSERT INTO movimentacoes (usuario_id, tipo, natureza, valor, descricao, data_movimento, status)
                 SELECT usuario_id, tipo, natureza, valor, descricao, data_movimento, status FROM movimentacoes WHERE usuario_id = ? AND descricao = REPEAT('x', 120)", [$u]);
}
$total = (int) db_valor('SELECT COUNT(*) FROM movimentacoes WHERE usuario_id = ?', [$u]);
verificar($total > 30000, "exportação: base grande para o teste ($total linhas)");
gc_collect_cycles();
memory_reset_peak_usage();
$base = memory_get_usage();
$n = exportar_csv_arquivo($arq, $sql, [$u], ['id', 'tipo', 'valor', 'descricao']);
$pico = memory_get_peak_usage() - $base;
igual($total, $n, 'exportação grande: todas as linhas gravadas');
verificar(filesize($arq) > 4 * 1024 * 1024, 'exportação grande: arquivo com mais de 4 MB');
verificar($pico < 1024 * 1024, 'exportação grande: pico de memória abaixo de 1 MB (foi ' . round($pico / 1024) . ' KB)');
unlink($arq);
