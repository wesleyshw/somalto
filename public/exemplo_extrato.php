<?php
/** Extrato de exemplo em CSV para testar a importação (dados fictícios, datas dos últimos dias). */
require __DIR__ . '/../includes/bootstrap.php';
exigir_usuario_pronto();
header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename="extrato-exemplo-somalto.csv"');
echo demo_extrato_csv();
