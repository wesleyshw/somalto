<?php
/**
 * Política de Segurança da Informação e divulgação responsável de vulnerabilidades. Página pública.
 * Descreve só controles que existem no código ou no guia de implantação (docs/DEPLOY.md).
 */
require __DIR__ . '/../includes/bootstrap.php';

$titulo = 'Política de Segurança';
$pagina_larga = true;
$documento_atual = 'seguranca';
require __DIR__ . '/../templates/cabecalho_publico.php';
require __DIR__ . '/../templates/documentos.php';
?>
<article class="cartao pilha documento">
  <h1 class="cartao-titulo">Política de Segurança</h1>
  <p class="versao">Versão 1.0 — vigente desde <?= e($versao_docs_br) ?>.</p>
  <p>Proteger seus dados financeiros é parte do serviço (LGPD, Art. 46). Esta página descreve as medidas que adotamos e como
    relatar um problema de segurança.</p>

  <h2>1. Medidas técnicas</h2>
  <ul>
    <li><strong>Conexão protegida:</strong> todo o tráfego usa HTTPS (TLS 1.2 ou 1.3) com HSTS.</li>
    <li><strong>Senhas:</strong> guardadas só como resumo criptográfico forte (bcrypt); ninguém, nem nós, consegue lê-las.</li>
    <li><strong>Acesso à conta:</strong> limite de tentativas de login, sessões que expiram (30 minutos sem uso, 12 horas no total),
      encerramento de todas as sessões ao trocar a senha e nova confirmação de senha para ações sensíveis (pagar, estornar, ver o extrato,
      importar e exportar dados).</li>
    <li><strong>Isolamento:</strong> cada pessoa só acessa os próprios dados; isso é conferido no código e garantido também pelo banco de
      dados, que recusa ligar registros de contas diferentes.</li>
    <li><strong>Administração:</strong> só contas definidas na configuração do servidor; a entrada exige senha e um código enviado por
      e-mail, as ações sensíveis pedem a senha de novo, e a ferramenta não mostra dados financeiros.</li>
    <li><strong>Proteções do navegador:</strong> política de segurança de conteúdo (CSP) estrita, proteção contra envio forjado de
      formulários (CSRF), contra exibição em molduras de outros sites e contra injeção de código.</li>
    <li><strong>Integridade:</strong> registros financeiros não podem ser apagados<?= $infra_compartilhada ? ' pelo sistema' : ' (nem diretamente no banco)' ?>, só corrigidos por estorno;
      ações importantes ficam num registro de auditoria que você consulta em <a href="meus_acessos.php">Meus acessos</a>.</li>
    <?php if ($infra_compartilhada): ?>
    <li><strong>Banco de dados:</strong> aceita conexões só dos servidores da hospedagem, nunca diretamente da internet; as pastas
      internas do sistema (configuração, registros) ficam bloqueadas para acesso pelo navegador.</li>
    <li><strong>Cópias de segurança:</strong> o Somalto está numa hospedagem gratuita, sem cópias de segurança próprias garantidas.
      Recomendamos <a href="exportar_dados.php">exportar seus dados</a> periodicamente.</li>
    <?php else: ?>
    <li><strong>Mínimo privilégio:</strong> a aplicação acessa o banco com um usuário de permissões mínimas, separado do usuário de
      administração e do de backup.</li>
    <li><strong>Cópias de segurança:</strong> diárias, guardadas com acesso restrito por até 5 semanas, com verificação de integridade antes de qualquer restauração.</li>
    <?php endif; ?>
    <li><strong>Arquivos enviados:</strong> extratos importados são lidos na memória e descartados, com limites de tamanho e de conteúdo.</li>
    <li><strong>Sem terceiros no navegador:</strong> nenhum script, fonte ou rastreador de outros sites.</li>
  </ul>

  <h2>2. Medidas administrativas</h2>
  <ul>
    <li>Auditorias de segurança do código com correção dos achados e testes automatizados de regressão.</li>
    <li>Retenção mínima: registros de acesso perdem IP e navegador após 12 meses; contas encerradas são anonimizadas na hora
      (<a href="privacidade.php#retencao">detalhes</a>).</li>
    <li>Plano de resposta a incidentes: em caso de incidente que possa trazer risco ou dano relevante, comunicamos a ANPD e as pessoas
      afetadas nos prazos da Resolução CD/ANPD nº 15/2024, e todo incidente fica registrado internamente por pelo menos 5 anos.</li>
  </ul>

  <h2>3. O que você pode fazer</h2>
  <ul>
    <li>Use uma senha forte e exclusiva para o Somalto e confirme seu e-mail (necessário para recuperar a senha).</li>
    <li>Saia da conta em computadores compartilhados e confira <a href="meus_acessos.php">Meus acessos</a> de vez em quando.</li>
    <li>Nunca pedimos sua senha por e-mail, telefone ou mensagem.</li>
  </ul>

  <h2 id="divulgacao">4. Encontrou uma vulnerabilidade? (divulgação responsável)</h2>
  <p>Agradecemos relatos de pesquisadores. Envie para <?= $contato_html ?> com o assunto “Segurança”, descrevendo o problema e como reproduzi-lo.</p>
  <ul>
    <li>Teste apenas com contas suas; não acesse, altere nem guarde dados de outras pessoas.</li>
    <li>Não faça testes de negação de serviço, envio em massa, engenharia social ou ataques físicos.</li>
    <li>Dê um prazo razoável para corrigirmos antes de divulgar publicamente.</li>
  </ul>
  <p>Respondemos em até 5 dias úteis. Quem seguir estas regras de boa-fé não será alvo de ação nossa por causa da pesquisa.</p>
</article>
<?php require __DIR__ . '/../templates/rodape_publico.php'; ?>
