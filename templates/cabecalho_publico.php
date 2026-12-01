<?php
/** Cabeçalho das páginas públicas (login, cadastro, recuperação). Espera $titulo. */
require __DIR__ . '/head.php';
?>
<body class="publico">
<main id="conteudo" class="publico-conteudo<?= !empty($pagina_larga) ? ' largo' : '' ?>">
  <a class="marca marca-publica" href="index.php"><?php require __DIR__ . '/logo.php'; ?></a>
  <p class="slogan">Suas contas somando para o alto.</p>
  <nav class="publico-links" aria-label="Ajuda"><a href="duvidas.php">Perguntas frequentes</a> · <a href="ajuda.php">Como usar</a></nav>
<?php foreach (flash_obter() as $f): ?>
  <div class="alerta alerta-<?= e($f['tipo']) ?>" role="<?= $f['tipo'] === 'erro' ? 'alert' : 'status' ?>"><?= e($f['mensagem']) ?></div>
<?php endforeach; ?>
