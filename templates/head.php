<?php
/* <head> comum. Espera $titulo. */
/** Endereço do arquivo com a versão (data de modificação): o navegador baixa de novo quando ele muda. */
$ativo_v = fn(string $caminho): string => $caminho . '?v=' . (@filemtime(__DIR__ . '/../public/' . $caminho) ?: '1');
?>
<!doctype html>
<html lang="pt-BR">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="color-scheme" content="light dark">
<meta name="theme-color" content="#0F7B5F">
<meta name="description" content="Somalto: controle financeiro pessoal — fontes de renda, dívidas, pagamentos e extrato.">
<title><?= e(($titulo ?? '') !== '' ? $titulo . ' · Somalto' : 'Somalto — suas contas somando para o alto') ?></title>
<link rel="icon" href="favicon.ico" sizes="any">
<link rel="icon" href="assets/img/favicon.svg" type="image/svg+xml">
<link rel="apple-touch-icon" href="assets/img/icone-180.png">
<link rel="manifest" href="manifest.webmanifest" crossorigin="use-credentials">
<link rel="stylesheet" href="<?= e($ativo_v('assets/css/estilo.css')) ?>">
<link rel="stylesheet" href="<?= e($ativo_v('assets/css/impressao.css')) ?>" media="print">
<script src="<?= e($ativo_v('assets/js/tema.js')) ?>"></script>
<script src="<?= e($ativo_v('assets/js/app.js')) ?>" defer></script>
</head>
