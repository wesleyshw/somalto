<?php
/**
 * Navegação e dados comuns das páginas de documentos (privacidade, termos, cookies, segurança).
 * Antes de incluir, defina $documento_atual (privacidade | termos | cookies | seguranca).
 */
$documentos = [
    'privacidade' => ['privacidade.php', 'Política de Privacidade'],
    'termos'      => ['termos.php', 'Termos de Uso'],
    'cookies'     => ['cookies.php', 'Política de Cookies'],
    'seguranca'   => ['seguranca.php', 'Política de Segurança'],
];
$controlador = [
    'nome'     => (string) config('CONTROLADOR_NOME'),
    'cnpj'     => (string) config('CONTROLADOR_CNPJ'),
    'endereco' => (string) config('CONTROLADOR_ENDERECO'),
    'contato'  => (string) config('CONTATO_PRIVACIDADE'),
];
/** E-mails do serviço enviados pelo Gmail (Google): a Política de Privacidade precisa dizer isso. */
$email_gmail = config('MAIL_MODO') === 'smtp' && strtolower(trim((string) config('SMTP_PROVEDOR'))) === 'gmail';
/** Hospedagem compartilhada (ex.: InfinityFree): sem triggers, sem usuário de banco separado, sem backup próprio. */
$infra_compartilhada = config('INFRA_COMPARTILHADA') === '1';
$hospedagem_nome = (string) config('HOSPEDAGEM_NOME');
$hospedagem_brasil = config('HOSPEDAGEM_NO_BRASIL') !== '0';
$versao_docs = (string) config('TERMOS_VERSAO');
$versao_docs_br = data_br($versao_docs);
/** Link mailto do canal de privacidade (ou o texto do marcador, se ainda não configurado). */
$contato_html = filter_var($controlador['contato'], FILTER_VALIDATE_EMAIL)
    ? '<a href="mailto:' . e($controlador['contato']) . '">' . e($controlador['contato']) . '</a>'
    : e($controlador['contato']);
?>
<nav class="documentos-nav" aria-label="Documentos">
  <?php foreach ($documentos as $chave => [$href, $rotulo]): ?>
    <a href="<?= e($href) ?>"<?= ($documento_atual ?? '') === $chave ? ' aria-current="page"' : '' ?>><?= e($rotulo) ?></a>
  <?php endforeach; ?>
</nav>
