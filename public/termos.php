<?php
/** Termos de Uso. Página pública. A versão vigente é config('TERMOS_VERSAO'), gravada no aceite de cada conta. */
require __DIR__ . '/../includes/bootstrap.php';

$titulo = 'Termos de Uso';
$pagina_larga = true;
$documento_atual = 'termos';
require __DIR__ . '/../templates/cabecalho_publico.php';
require __DIR__ . '/../templates/documentos.php';
?>
<article class="cartao pilha documento">
  <h1 class="cartao-titulo">Termos de Uso</h1>
  <p class="versao">Versão <?= e($versao_docs) ?> — vigente desde <?= e($versao_docs_br) ?>.</p>

  <h2>1. O serviço</h2>
  <p>O Somalto é uma ferramenta on-line de controle financeiro pessoal, oferecida por <?= e($controlador['nome']) ?><?= $controlador['cnpj'] !== '' ? ' (CNPJ ' . e($controlador['cnpj']) . ')' : '' ?>. Ele organiza as informações que <strong>você</strong> registra ou importa. O Somalto
    <strong>não é instituição financeira</strong>: não movimenta dinheiro, não acessa sua conta bancária, não dá consultoria de
    investimentos nem análise de crédito. Os cálculos (saldos, juros, simulações) são estimativas a partir dos dados informados por você.</p>

  <h2>2. Quem pode usar</h2>
  <p>Somente pessoas com <strong>18 anos ou mais</strong>. Ao criar a conta você declara ter essa idade. Contas de menores serão
    encerradas quando identificadas.</p>

  <h2>3. Sua conta</h2>
  <ul>
    <li>Use um e-mail seu e uma senha forte e exclusiva; não compartilhe o acesso.</li>
    <li>Você é responsável pelo que é registrado na sua conta. Avise-nos pelo canal de privacidade (<?= $contato_html ?>) se suspeitar de uso indevido.</li>
    <li>Ao importar extratos, envie só arquivos seus. Eles podem conter dados de terceiros (como nomes de quem enviou ou recebeu um Pix),
      que você se compromete a usar apenas para o seu controle financeiro.</li>
  </ul>

  <h2>4. Uso aceitável</h2>
  <p>É proibido: tentar acessar dados de outras pessoas, contornar limites ou medidas de segurança, automatizar acessos em volume,
    enviar arquivos maliciosos ou usar o serviço para atividades ilegais. Pesquisas de segurança de boa-fé seguem as regras da
    <a href="seguranca.php#divulgacao">Política de Segurança</a>.</p>

  <h2>5. Disponibilidade e responsabilidade</h2>
  <p>Trabalhamos para manter o serviço disponível e seguro<?= $infra_compartilhada ? '' : ', com cópias de segurança diárias' ?>, mas podem ocorrer interrupções para
    manutenção ou por falhas.<?= $infra_compartilhada ? ' O Somalto está numa hospedagem gratuita, sem cópias de segurança próprias garantidas:' : '' ?> Recomendamos exportar seus dados periodicamente. Na medida permitida pela lei, não respondemos por
    decisões financeiras tomadas com base nas informações registradas por você; isso não afasta os seus direitos como consumidor.</p>

  <h2>6. Preço</h2>
  <p>O uso é gratuito. Se um dia houver plano pago, ele será informado com antecedência e só valerá para quem aderir.</p>

  <h2>7. Encerramento</h2>
  <p>Você pode encerrar a conta quando quiser em <a href="encerrar_conta.php">Encerrar conta</a>; seus dados pessoais são anonimizados
    como descrito na <a href="privacidade.php#retencao">Política de Privacidade</a>. Podemos suspender contas que violem estes Termos.</p>

  <h2>8. Privacidade</h2>
  <p>O tratamento dos seus dados segue a <a href="privacidade.php">Política de Privacidade</a> e a <a href="cookies.php">Política de Cookies</a>.</p>

  <h2>9. Alterações e lei aplicável</h2>
  <p>Mudanças relevantes nestes Termos são avisadas no site com antecedência; a versão que você aceitou fica registrada na sua conta.
    Aplica-se a lei brasileira, inclusive o Código de Defesa do Consumidor; o foro é o do seu domicílio.</p>
</article>
<?php require __DIR__ . '/../templates/rodape_publico.php'; ?>
