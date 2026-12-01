<?php
/**
 * Cabeçalho das páginas internas (usuário logado): menu lateral.
 * Antes de incluir, defina: $titulo (string) e $ativo (chave do menu: painel, dividas,
 * recebimentos, fontes, movimentacoes, importar, extrato, simulador, categorias, perfil).
 *
 * Computador (>= 1024 px): menu fixo à esquerda. Celular/tablet: barra no topo e o menu vira
 * gaveta aberta pelo botão (checkbox + label, sem JavaScript; compatível com a CSP).
 */
$u = usuario_atual();
$ativo = $ativo ?? '';
$pronto = $u && (int) $u['onboarding_concluido'];

/** Ícones do menu (SVG próprio, traço com currentColor). */
$icones = [
    'painel'        => '<path d="M3 10.5 12 3l9 7.5V21h-6v-6H9v6H3z"/>',
    'dividas'       => '<path d="M6 3h12v18l-3-2-3 2-3-2-3 2z"/><path d="M9 8h6M9 12h6"/>',
    'recebimentos'  => '<path d="M12 3v11m0 0-4-4m4 4 4-4"/><path d="M4 16v4h16v-4"/>',
    'fontes'        => '<rect x="3" y="7" width="18" height="13" rx="2"/><path d="M9 7V5h6v2M3 12h18"/>',
    'movimentacoes' => '<path d="M7 7h13l-3-3M17 17H4l3 3"/>',
    'importar'      => '<path d="M14 3H6v18h12V7z"/><path d="M14 3v4h4M12 18v-6m0 0-3 3m3-3 3 3"/>',
    'extrato'       => '<path d="M6 3h9l4 4v14H6z"/><path d="M9 11h7M9 15h7M9 7h3"/>',
    'simulador'     => '<path d="M4 4v16h16"/><path d="m7 15 4-4 3 3 5-6"/>',
    'categorias'    => '<path d="M3 12V4h8l10 10-8 8z"/><circle cx="7.5" cy="8.5" r="1.5"/>',
    'perfil'        => '<circle cx="12" cy="8" r="4"/><path d="M4 21a8 8 0 0 1 16 0"/>',
    'sair'          => '<path d="M15 4h4v16h-4"/><path d="m10 8-4 4 4 4M6 12h10"/>',
    'ajuda'         => '<circle cx="12" cy="12" r="9"/><path d="M9.5 9a2.5 2.5 0 1 1 3.5 2.3c-.6.3-1 .9-1 1.6V14M12 17.5v.01"/>',
    'metas'         => '<circle cx="12" cy="12" r="9"/><circle cx="12" cy="12" r="5"/><circle cx="12" cy="12" r="1"/>',
    'duvidas'       => '<path d="M4 5h16v11H9l-5 4z"/><path d="M10 9.2a2 2 0 1 1 2.8 1.8c-.5.2-.8.6-.8 1.1M12 14v.01"/>',
    'admin'         => '<path d="M12 3 4 6v6c0 4.5 3.4 8.3 8 9 4.6-.7 8-4.5 8-9V6z"/><path d="m9 12 2 2 4-4"/>',
];
$icone = fn(string $k): string => '<svg class="icone" viewBox="0 0 24 24" aria-hidden="true" focusable="false">' . $icones[$k] . '</svg>';

$itens_menu = [
    'painel'        => ['painel.php', 'Painel'],
    'dividas'       => ['dividas.php', 'Dívidas'],
    'recebimentos'  => ['recebimentos.php', 'Recebimentos'],
    'fontes'        => ['fontes.php', 'Fontes de renda'],
    'movimentacoes' => ['movimentacoes.php', 'Movimentações'],
    'importar'      => ['importar.php', 'Importar extrato'],
    'extrato'       => ['extrato.php', 'Extrato'],
    'simulador'     => ['simulador.php', 'Simulador'],
    'categorias'    => ['categorias.php', 'Categorias'],
    'metas'         => ['metas.php', 'Metas'],
    'ajuda'         => ['ajuda.php', 'Como usar'],
    'duvidas'       => ['duvidas.php', 'Dúvidas'],
];
$saldo_html = $pronto
    ? '<strong class="' . (db_para_centavos($u['saldo']) < 0 ? 'negativo' : '') . '">' . e(moeda($u['saldo'])) . '</strong>'
    : '';
require __DIR__ . '/head.php';
?>
<body class="app">
<a class="pular" href="#conteudo">Pular para o conteúdo</a>
<input type="checkbox" id="menu-alternar" class="menu-alternar" aria-label="Abrir ou fechar o menu" aria-controls="menu-lateral">

<header class="barra-movel">
  <label for="menu-alternar" class="menu-botao" aria-hidden="true"><span></span><span></span><span></span></label>
  <a class="marca" href="painel.php" aria-label="Somalto — painel"><?php require __DIR__ . '/logo.php'; ?></a>
  <?php if ($pronto): ?>
    <span class="saldo-topo" title="Saldo atual"><span class="visualmente-oculto">Saldo </span><?= $saldo_html ?></span>
    <a class="botao botao-primario nova-despesa" href="divida_form.php" aria-label="Nova despesa">+</a>
  <?php endif; ?>
</header>

<label for="menu-alternar" class="lateral-fundo" aria-hidden="true"></label>
<aside class="lateral" id="menu-lateral" aria-label="Menu">
  <a class="marca" href="painel.php"><?php require __DIR__ . '/logo.php'; ?></a>
  <?php if ($pronto): ?>
    <p class="lateral-saldo">Saldo atual <?= $saldo_html ?></p>
    <a class="botao botao-primario lateral-nova" href="divida_form.php">+ Nova despesa</a>
    <nav aria-label="Menu principal">
      <ul class="lateral-menu">
        <?php foreach ($itens_menu as $chave => [$href, $rotulo]): ?>
          <li><a href="<?= e($href) ?>"<?= $ativo === $chave ? ' aria-current="page"' : '' ?>><?= $icone($chave) ?><span><?= e($rotulo) ?></span></a></li>
        <?php endforeach; ?>
      </ul>
    </nav>
  <?php endif; ?>
  <div class="lateral-usuario">
    <a href="perfil.php"<?= $ativo === 'perfil' ? ' aria-current="page"' : '' ?>><?= $icone('perfil') ?><span><?= e(primeiro_nome($u['nome'] ?? '') ?: 'Perfil') ?></span></a>
    <?php if (e_admin($u)): ?>
      <a href="admin.php"<?= $ativo === 'admin' ? ' aria-current="page"' : '' ?>><?= $icone('admin') ?><span>Administração</span></a>
    <?php endif; ?>
    <button type="button" class="link tema-alternar" hidden aria-pressed="false">
      <svg class="icone icone-lua" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M20 14.5A8 8 0 1 1 9.5 4a6.5 6.5 0 0 0 10.5 10.5z"/></svg>
      <svg class="icone icone-sol" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><circle cx="12" cy="12" r="4"/><path d="M12 2v2M12 20v2M4.9 4.9l1.4 1.4M17.7 17.7l1.4 1.4M2 12h2M20 12h2M4.9 19.1l1.4-1.4M17.7 6.3l1.4-1.4"/></svg>
      <span class="tema-rotulo">Tema escuro</span>
    </button>
    <form method="post" action="logout.php"><?= csrf_campo() ?><button type="submit" class="link"><?= $icone('sair') ?><span>Sair</span></button></form>
  </div>
</aside>

<div class="area">
<main id="conteudo" class="conteudo">
<?php if (demo_ativa($u)): ?>
  <div class="alerta alerta-info faixa-demo" role="status">
    <strong>Conta de demonstração</strong> — dados fictícios, encerrada em 24 h.
    <?php if (!empty($_SESSION['demo_senha'])): ?>Senha para confirmar ações: <code><?= e($_SESSION['demo_senha']) ?></code>.<?php endif; ?>
    <a href="cadastro.php">Criar uma conta de verdade</a> (saia da demonstração antes).
  </div>
<?php endif; ?>
<?php if ($u && !$u['email_confirmado_em'] && !demo_ativa($u) && ($ativo ?? '') !== 'perfil'): ?>
  <div class="alerta alerta-aviso" role="status">Confirme seu e-mail para receber lembretes e poder recuperar a senha. <a href="perfil.php#email">Reenviar confirmação</a></div>
<?php endif; ?>
<?php foreach (flash_obter() as $f): ?>
  <div class="alerta alerta-<?= e($f['tipo']) ?>" role="<?= $f['tipo'] === 'erro' ? 'alert' : 'status' ?>"><?= e($f['mensagem']) ?></div>
<?php endforeach; ?>
