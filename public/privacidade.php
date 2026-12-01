<?php
/**
 * Política de Privacidade (LGPD, Art. 9º). Página pública.
 * Espelha .lgpd/ROPA.md e .lgpd/policies/privacy-policy-v1.md — mude os três juntos.
 */
require __DIR__ . '/../includes/bootstrap.php';

$titulo = 'Política de Privacidade';
$pagina_larga = true;
$documento_atual = 'privacidade';
require __DIR__ . '/../templates/cabecalho_publico.php';
require __DIR__ . '/../templates/documentos.php';
?>
<article class="cartao pilha documento">
  <h1 class="cartao-titulo">Política de Privacidade</h1>
  <p class="versao">Versão 1.0 — vigente desde <?= e($versao_docs_br) ?>. Versões anteriores ficam disponíveis mediante pedido pelo canal de privacidade.</p>
  <p>Esta política explica, de forma direta, quais dados pessoais o Somalto trata, por quê, por quanto tempo e como você
    exerce seus direitos, conforme a Lei Geral de Proteção de Dados (Lei nº 13.709/2018 — LGPD).</p>

  <h2 id="controlador">1. Quem é o controlador e como falar conosco</h2>
  <ul>
    <li><strong>Controlador:</strong> <?= e($controlador['nome']) ?><?= $controlador['cnpj'] !== '' ? ' — CNPJ ' . e($controlador['cnpj']) : '' ?><?= $controlador['endereco'] !== '' ? ' — ' . e($controlador['endereco']) : '' ?>.</li>
    <li><strong>Canal de privacidade</strong> (pedidos de titulares e comunicações da ANPD): <?= $contato_html ?>.</li>
    <li>Somos Agente de Tratamento de Pequeno Porte (Resolução CD/ANPD nº 2/2022) e não realizamos tratamento de alto risco;
      por isso mantemos este canal dedicado em vez de um encarregado formal (Art. 11 da Resolução).</li>
  </ul>

  <h2 id="o-que">2. O que é o Somalto</h2>
  <p>Uma ferramenta de controle financeiro pessoal: você registra saldo, fontes de renda, despesas, pagamentos e recebimentos,
    e o sistema calcula saldos, alertas e simulações. O Somalto <strong>não</strong> movimenta dinheiro, não se conecta ao seu
    banco, não concede crédito e não faz análise de crédito.</p>

  <h2 id="dados">3. Quais dados tratamos, para quê e com qual base legal</h2>
  <div class="tabela-wrap">
    <table class="tabela">
      <thead><tr><th scope="col">Atividade</th><th scope="col">Dados</th><th scope="col">Finalidade</th><th scope="col">Base legal (LGPD)</th></tr></thead>
      <tbody>
        <tr><td data-rotulo="Atividade">Conta e acesso</td><td data-rotulo="Dados">Nome, e-mail, senha (só o resumo criptográfico), versão e data do aceite dos Termos</td>
          <td data-rotulo="Finalidade">Criar sua conta, identificar você e manter o acesso seguro</td><td data-rotulo="Base legal">Execução de contrato (Art. 7º, V)</td></tr>
        <tr><td data-rotulo="Atividade">Controle financeiro</td><td data-rotulo="Dados">Saldo, fontes de renda, despesas, categorias, pagamentos, recebimentos, estornos</td>
          <td data-rotulo="Finalidade">Prestar o serviço que você contratou: registrar e calcular suas finanças</td><td data-rotulo="Base legal">Execução de contrato (Art. 7º, V)</td></tr>
        <tr><td data-rotulo="Atividade">Importação de extrato</td><td data-rotulo="Dados">Lançamentos do arquivo OFX/CSV/PDF que você escolher importar (podem conter nomes de terceiros, como pagadores de Pix), nome do arquivo e uma impressão digital dele</td>
          <td data-rotulo="Finalidade">Evitar a digitação manual e reconhecer reenvios do mesmo arquivo</td><td data-rotulo="Base legal">Execução de contrato (Art. 7º, V)</td></tr>
        <tr><td data-rotulo="Atividade">E-mails do serviço</td><td data-rotulo="Dados">E-mail, nome, alertas de vencimento</td>
          <td data-rotulo="Finalidade">Confirmar o e-mail, recuperar a senha e, se você ativar, enviar lembretes</td><td data-rotulo="Base legal">Execução de contrato (Art. 7º, V)</td></tr>
        <tr><td data-rotulo="Atividade">Segurança e registros de acesso</td><td data-rotulo="Dados">Data e hora de ações, endereço IP, identificação do navegador</td>
          <td data-rotulo="Finalidade">Cumprir o Marco Civil da Internet, prevenir fraudes e invasões e mostrar seus acessos</td><td data-rotulo="Base legal">Obrigação legal (Art. 7º, II — Lei 12.965/2014, Art. 15) e legítimo interesse em segurança (Art. 7º, IX)</td></tr>
      </tbody>
    </table>
  </div>
  <p>Não tratamos dados sensíveis (Art. 5º, II), não fazemos publicidade, perfilamento nem decisões automatizadas sobre você,
    e não vendemos nem alugamos dados.</p>

  <h2 id="compartilhamento">4. Com quem compartilhamos</h2>
  <ul>
    <li><strong>Provedor de hospedagem</strong><?= $hospedagem_nome !== '' ? ' (' . e($hospedagem_nome) . ')' : '' ?> (servidor e banco de dados)<?= $email_gmail ? '' : ' e <strong>provedor de envio de e-mail</strong>' ?>: atua<?= $email_gmail ? '' : 'm' ?> como
      <em>operador<?= $email_gmail ? '' : 'es' ?></em> (Art. 39), tratando os dados só para nos prestar o serviço, conforme nossas instruções.</li>
    <?php if ($email_gmail): ?>
    <li><strong>Google (Gmail)</strong>: os e-mails do serviço (confirmação de e-mail, recuperação de senha e lembretes que você ativar)
      são enviados por uma conta do Gmail. Para isso o Google recebe seu nome, seu e-mail e o conteúdo dessas mensagens, e os trata
      também conforme a <a href="https://policies.google.com/privacy?hl=pt-BR" rel="noopener noreferrer">Política de Privacidade do Google</a>.
      Nenhum dado financeiro é enviado por e-mail.</li>
    <?php endif; ?>
    <li><strong>Autoridades</strong>: somente quando a lei ou uma ordem judicial exigir.</li>
    <li><strong>Administração do Somalto</strong> (o controlador): para suporte e para atender pedidos feitos pelo canal de privacidade,
      a ferramenta de administração mostra só <strong>nome, e-mail, situação da conta e datas de cadastro e de acesso</strong>, e permite
      trocar o e-mail a seu pedido (a troca só vale 7 dias depois, e o e-mail atual recebe um link para cancelá-la), suspender contas que violem os Termos, remover bloqueios de tentativas e encerrar a conta. Ela
      <strong>não mostra seus dados financeiros</strong>. Toda ação aparece em <a href="meus_acessos.php">Meus acessos</a>. O acesso
      direto ao servidor e ao banco de dados fica restrito a manutenção e segurança.</li>
    <li>Não usamos ferramentas de análise, anúncios, redes sociais nem conteúdo de terceiros no site.</li>
  </ul>

  <h2 id="internacional">5. Transferência internacional</h2>
  <?php if ($email_gmail): ?>
  <p>O banco de dados com suas informações financeiras fica em servidores <?= $hospedagem_brasil ? 'no Brasil' : 'do provedor de hospedagem' . ($hospedagem_nome !== '' ? ' ' . e($hospedagem_nome) : '') . ', fora do Brasil (mesma base legal descrita a seguir)' ?>. Os <strong>e-mails do serviço</strong>, porém, passam
    pelos servidores do Google, que podem estar fora do Brasil (principalmente nos Estados Unidos). Nessa transferência vão só nome,
    e-mail e o texto da mensagem, necessários para entregar o e-mail que você pediu ou ativou (LGPD, Art. 33, IX, combinado com o
    Art. 7º, V — execução do contrato). Você pode desativar os lembretes em <a href="perfil.php">Perfil</a>.</p>
  <?php elseif (!$hospedagem_brasil): ?>
  <p>Os dados ficam em servidores do provedor de hospedagem<?= $hospedagem_nome !== '' ? ' ' . e($hospedagem_nome) : '' ?>, <strong>fora do Brasil</strong>.
    A transferência é necessária para prestar o serviço que você contratou (LGPD, Art. 33, IX, combinado com o Art. 7º, V).</p>
  <?php else: ?>
  <p>Os dados ficam em servidores no Brasil. Se algum operador passar a tratá-los fora do país, esta política será atualizada
    antes, com o país e o mecanismo usado (decisão de adequação da ANPD ou cláusulas-padrão — Resoluções CD/ANPD nº 19/2024 e nº 32/2026).</p>
  <?php endif; ?>

  <h2 id="retencao">6. Por quanto tempo guardamos</h2>
  <ul>
    <li><strong>Conta ativa:</strong> os dados ficam enquanto você usar o serviço.</li>
    <li><strong>Registros de acesso (IP, navegador, data e hora):</strong> guardados por 6 meses por obrigação legal (Marco Civil, Art. 15)
      e por mais 6 meses por segurança; depois de 12 meses o IP e o navegador são apagados automaticamente.</li>
    <li><strong>Encerramento da conta:</strong> seus dados pessoais são <strong>anonimizados na hora</strong> — nome, e-mail, senha,
      descrições, credores, fontes, categorias, nomes de arquivos importados, IPs e navegadores. Por regra de integridade do sistema
      os lançamentos não são apagados, mas ficam só com valores, datas e tipos, sem como identificar você (Art. 16, IV).</li>
    <li><strong>Conta de demonstração</strong> ("Experimentar sem cadastro"): só tem dados fictícios; é encerrada e anonimizada
      automaticamente 24 horas depois de criada. Os registros de acesso dela seguem as mesmas regras acima.</li>
    <?php if ($infra_compartilhada): ?>
    <li><strong>Cópias de segurança:</strong> não mantemos cópias próprias (hospedagem gratuita); por isso, depois do encerramento,
      não sobra cópia com seus dados sob nosso controle.</li>
    <?php else: ?>
    <li><strong>Cópias de segurança:</strong> mantidas por até 5 semanas e depois descartadas. Se uma cópia antiga precisar ser restaurada,
      as contas encerradas depois dela são anonimizadas de novo antes de o site voltar.</li>
    <?php endif; ?>
  </ul>

  <h2 id="direitos">7. Seus direitos e como exercê-los</h2>
  <p>Você pode, gratuitamente, a qualquer momento (LGPD, Art. 18):</p>
  <ul>
    <li><strong>confirmar e acessar</strong> seus dados e <strong>levar para outro serviço</strong> (portabilidade):
      em <a href="exportar_dados.php">Exportar meus dados</a> você baixa tudo em arquivos CSV;</li>
    <li><strong>corrigir</strong> dados: nome e preferências em <a href="perfil.php">Perfil</a>; os lançamentos podem ser corrigidos por estorno;
      para trocar o e-mail, use o canal de privacidade;</li>
    <li><strong>eliminar/anonimizar</strong> seus dados: em <a href="encerrar_conta.php">Encerrar conta</a>;</li>
    <li><strong>ver seus acessos</strong> em <a href="meus_acessos.php">Meus acessos</a>;</li>
    <li>pedir <strong>informações sobre compartilhamento</strong>, opor-se a tratamento irregular e <strong>reclamar à ANPD</strong>
      (<a href="https://www.gov.br/anpd" rel="noopener noreferrer">gov.br/anpd</a>).</li>
  </ul>
  <p>Pedidos pelo canal de privacidade (<?= $contato_html ?>) são respondidos em até <strong>15 dias</strong> no formato simplificado e em até
    <strong>30 dias</strong> na declaração completa (Resolução CD/ANPD nº 2/2022, Art. 14). Para sua segurança, confirmamos a identidade pelo
    e-mail já cadastrado, sem pedir documentos.</p>

  <h2 id="seguranca">8. Segurança</h2>
  <p>Usamos medidas técnicas e administrativas para proteger os dados, descritas na <a href="seguranca.php">Política de Segurança</a>.
    Em caso de incidente com risco relevante, avisamos você e a ANPD nos prazos da Resolução CD/ANPD nº 15/2024.</p>

  <h2 id="cookies">9. Cookies</h2>
  <p>Usamos <strong>um único cookie, estritamente necessário</strong>, para manter você conectado. Não há cookies de publicidade
    nem de análise. Detalhes na <a href="cookies.php">Política de Cookies</a>.</p>

  <h2 id="menores">10. Menores de idade</h2>
  <p>O Somalto é destinado a <strong>maiores de 18 anos</strong>: o cadastro exige essa declaração e o serviço não é direcionado a
    crianças e adolescentes. Se você é responsável e identificou uma conta de menor, avise pelo canal de privacidade.</p>

  <h2 id="alteracoes">11. Alterações desta política</h2>
  <p>Mudanças relevantes são avisadas no site e, se mudarem a finalidade dos dados, você será informado antes. A versão e a data
    ficam no topo desta página; a data em que você aceitou os Termos fica registrada na sua conta.</p>
</article>
<?php require __DIR__ . '/../templates/rodape_publico.php'; ?>
