<?php
/**
 * Política de Cookies (Guia Orientativo de Cookies da ANPD). Página pública.
 * O site usa só o cookie de sessão (includes/seguranca.php, iniciar_sessao) — estritamente necessário,
 * por isso não há banner de consentimento. Se algum cookie não necessário for adicionado, será preciso
 * consentimento prévio e granular, e esta página e .lgpd/data-map.md devem ser atualizados.
 */
require __DIR__ . '/../includes/bootstrap.php';

$titulo = 'Política de Cookies';
$pagina_larga = true;
$documento_atual = 'cookies';
require __DIR__ . '/../templates/cabecalho_publico.php';
require __DIR__ . '/../templates/documentos.php';
?>
<article class="cartao pilha documento">
  <h1 class="cartao-titulo">Política de Cookies</h1>
  <p class="versao">Versão 1.0 — vigente desde <?= e($versao_docs_br) ?>.</p>
  <p>Cookies são pequenos arquivos que o site guarda no seu navegador. O Somalto usa <strong>o mínimo possível: um único cookie,
    estritamente necessário</strong> para o funcionamento do serviço, e guarda localmente a sua preferência de tema, se você escolher uma.</p>

  <h2>Cookies que usamos</h2>
  <div class="tabela-wrap">
    <table class="tabela">
      <thead><tr><th scope="col">Nome</th><th scope="col">Para que serve</th><th scope="col">Duração</th><th scope="col">Tipo</th></tr></thead>
      <tbody>
        <tr>
          <td data-rotulo="Nome"><code>__Host-somalto</code> (ou <code>somalto</code> em conexões sem HTTPS)</td>
          <td data-rotulo="Para que serve">Manter você conectado e proteger os formulários contra envios forjados (CSRF). Guarda só um identificador aleatório de sessão; seus dados ficam no servidor.</td>
          <td data-rotulo="Duração">Até fechar o navegador; a sessão expira após 30 minutos sem uso ou 12 horas no total</td>
          <td data-rotulo="Tipo">Próprio, estritamente necessário, <code>HttpOnly</code>, <code>Secure</code> (em HTTPS) e <code>SameSite=Lax</code></td>
        </tr>
      </tbody>
    </table>
  </div>

  <h2>Preferência de tema (armazenamento local)</h2>
  <p>Se você usar o botão <strong>Tema escuro/Tema claro</strong>, a escolha fica guardada só no seu navegador
    (armazenamento local, chave <code>somalto-tema</code>, valor <code>claro</code> ou <code>escuro</code>). Ela não é enviada
    ao servidor, não identifica você e não expira; para apagar, limpe os dados do site no navegador. Como é uma
    funcionalidade que você mesmo aciona, não depende de consentimento.</p>

  <h2>O que não usamos</h2>
  <ul>
    <li>Cookies de publicidade, de redes sociais ou de terceiros.</li>
    <li>Ferramentas de análise de navegação (como Google Analytics), pixels ou gravação de sessão.</li>
    <li>Armazenamento no navegador para rastrear você (o único item guardado é a preferência de tema, descrita acima).</li>
    <li>Fontes, scripts ou imagens carregados de outros sites.</li>
  </ul>

  <h2>Consentimento</h2>
  <p>Cookies estritamente necessários não dependem de consentimento, porque sem eles não é possível entrar na sua conta
    (Guia Orientativo de Cookies da ANPD). Por isso o Somalto não exibe aviso de aceite de cookies. Se um dia passarmos a usar
    algum cookie não necessário, ele só será ativado depois do seu consentimento, com opção de recusar.</p>

  <h2>Como controlar</h2>
  <p>Você pode apagar ou bloquear cookies nas configurações do navegador. Se bloquear o cookie de sessão, não será possível entrar no Somalto.</p>
</article>
<?php require __DIR__ . '/../templates/rodape_publico.php'; ?>
