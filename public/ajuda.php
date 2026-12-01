<?php
/**
 * Tutorial "Como usar o Somalto". Pública: quem está logado vê com o menu lateral; quem não está,
 * com o layout das páginas públicas.
 */
require __DIR__ . '/../includes/bootstrap.php';

$logado = usuario_atual() !== null;
$titulo = 'Como usar';
if ($logado) {
    $ativo = 'ajuda';
    require __DIR__ . '/../templates/cabecalho.php';
} else {
    $pagina_larga = true;
    require __DIR__ . '/../templates/cabecalho_publico.php';
}

$secoes = [
    'comecar' => 'Primeiros passos', 'painel' => 'Painel', 'despesas' => 'Despesas e dívidas', 'pagar' => 'Pagar uma conta',
    'receber' => 'Recebimentos e fontes de renda', 'corrigir' => 'Corrigir um lançamento (estorno)', 'importar' => 'Importar extrato do banco',
    'extrato' => 'Extrato', 'simulador' => 'Simulador de quitação', 'categorias' => 'Categorias e orçamento', 'metas' => 'Metas de economia', 'conta' => 'Perfil, tema e lembretes',
    'privacidade' => 'Seus dados e privacidade', 'seguranca' => 'Dicas de segurança',
];
?>
<article class="cartao pilha documento ajuda">
  <h1 class="cartao-titulo">Como usar o Somalto</h1>
  <p>O Somalto é o seu caderno de contas: você registra o que tem, o que recebe e o que precisa pagar, e ele calcula o saldo,
    avisa dos vencimentos e mostra para onde o dinheiro vai. Ele <strong>não</strong> mexe na sua conta do banco: tudo o que aparece
    aqui foi digitado ou importado por você.</p>

  <nav aria-label="Conteúdo do tutorial">
    <ol class="ajuda-indice">
      <?php foreach ($secoes as $id => $nome): ?><li><a href="#<?= e($id) ?>"><?= e($nome) ?></a></li><?php endforeach; ?>
    </ol>
  </nav>

  <h2 id="comecar">1. Primeiros passos</h2>
  <p class="ajuda"><strong>Só quer conhecer?</strong> Na tela de entrada, clique em <em>Experimentar sem cadastro</em>: abre uma conta com
    3 meses de dados fictícios. A senha dessa demonstração aparece numa faixa no topo, e a conta é apagada (anonimizada) em 24 horas.</p>
  <ol>
    <li><strong>Crie sua conta</strong> em <a href="cadastro.php">Criar conta</a> com nome, e-mail e uma senha de pelo menos 8 caracteres,
      com letras e números, que não contenha seu nome nem seu e-mail. É preciso ter 18 anos ou mais.</li>
    <li><strong>Confirme seu e-mail</strong> pelo link que chega na sua caixa de entrada (veja também o spam). Sem isso você não recebe
      lembretes nem consegue recuperar a senha.</li>
    <li><strong>Configuração inicial:</strong> informe o <strong>saldo de hoje</strong> (quanto tem na conta) e/ou a sua
      <strong>fonte de renda principal</strong> (salário, por exemplo). Se a conta está no cheque especial, marque
      <em>Estou no negativo</em>.</li>
  </ol>
  <p class="ajuda">Por segurança, a sessão expira depois de 30 minutos sem uso. Algumas ações (pagar, estornar, ver o extrato, importar
    e exportar) pedem sua senha de novo.</p>

  <h2 id="painel">2. Painel</h2>
  <p>É a tela inicial. Mostra o <strong>saldo atual</strong>, o resumo do mês (entradas, saídas, o que falta pagar e receber),
    os <strong>alertas</strong> (contas atrasadas, que vencem hoje ou nos próximos 3 dias e recebimentos esperando confirmação),
    as próximas contas, as últimas movimentações e os gastos por categoria. Clique num alerta para resolver.</p>
  <p>Também mostra o gráfico da <strong>evolução do saldo</strong> nos últimos 6 meses e o <strong>orçamento do mês</strong>: para cada
    categoria com limite, quanto já foi gasto (verde até 80%, amarelo perto do limite, vermelho quando passa).</p>

  <h2 id="despesas">3. Despesas e dívidas</h2>
  <p>Use <strong>+ Nova despesa</strong> (no menu ou no topo) para qualquer conta a pagar: aluguel, cartão, empréstimo, compra parcelada.</p>
  <ul>
    <li><strong>Valor total</strong> e <strong>nº de parcelas</strong>: uma compra de R$ 600 em 3 vezes vira 3 parcelas de R$ 200,
      com vencimento mês a mês a partir da data informada.</li>
    <li><strong>Conta mensal recorrente:</strong> marque para contas que se repetem todo mês (luz, internet). O Somalto cria a
      do mês seguinte sozinho. Em <a href="dividas.php">Dívidas</a> você pode <em>Parar recorrência</em>.</li>
    <li><strong>Multa e juros ao mês (opcional):</strong> se pagar depois do vencimento, o Somalto calcula a multa e os juros
      proporcionais aos dias de atraso e mostra o valor atualizado antes de você confirmar.</li>
    <li><strong>Categoria:</strong> escolha uma ou crie na hora com <em>Nova categoria</em>.</li>
  </ul>
  <p>Enquanto nenhuma parcela foi paga, a despesa pode ser editada ou cancelada. Nada é apagado: o que foi cancelado continua no histórico.</p>

  <h2 id="pagar">4. Pagar uma conta</h2>
  <ol>
    <li>Em <a href="dividas.php">Dívidas</a> (ou num alerta do painel), clique em <strong>Pagar</strong>.</li>
    <li>Escolha a forma: <strong>parcela atual</strong>, <strong>pagamento parcial</strong> (abate uma parte da parcela; ela só conta
      como paga quando zerar) ou <strong>antecipar parcelas</strong> (paga várias de uma vez).</li>
    <li>Clique em <em>Ver prévia</em>, confira o valor (com encargos, se houver atraso) e confirme com sua senha.</li>
  </ol>
  <p>O valor sai do seu saldo. <strong>Sem saldo suficiente o pagamento é recusado</strong>: registre antes o recebimento que vai cobrir a conta.</p>

  <h2 id="receber">5. Recebimentos e fontes de renda</h2>
  <ul>
    <li><strong>Fontes de renda</strong> são de onde vem seu dinheiro (salário, aluguel, bicos). Com <em>Gerar recebimento previsto
      todo mês</em>, o Somalto cria o recebimento esperado no dia informado.</li>
    <li><strong>Registrar recebimento:</strong> com data de hoje ou passada, o valor entra no saldo na hora. Com data futura, fica
      <em>previsto</em> e só entra no saldo quando você clicar em <strong>Confirmar</strong> em
      <a href="recebimentos.php">Recebimentos</a> (lá também dá para cancelar um previsto).</li>
    <li><strong>Inativar uma fonte</strong> (ex.: saiu do emprego): se houver recebimentos previstos dela, o Somalto avisa e
      cancela esses previstos junto. Dá para reativar depois.</li>
  </ul>

  <h2 id="corrigir">6. Encontrar e corrigir um lançamento (estorno)</h2>
  <p>Em <a href="movimentacoes.php">Movimentações</a> você filtra por tipo, situação e período, e pode <strong>buscar</strong> pela
    descrição (ex.: "aluguel", "uber").</p>
  <p>Lançou errado? Em <a href="movimentacoes.php">Movimentações</a>, clique em <strong>Estornar</strong>, escreva o motivo e confirme
    com a senha. O Somalto cria um lançamento contrário e acerta o saldo; o original fica marcado como estornado. Ao estornar um
    pagamento, a parcela volta a ficar em aberto (estorne primeiro o pagamento mais recente daquela dívida). Depois é só lançar de novo do jeito certo.</p>

  <h2 id="importar">7. Importar extrato do banco</h2>
  <p>Em vez de digitar tudo, baixe o extrato no app ou site do banco e envie em <a href="importar.php">Importar extrato</a>.</p>
  <ol>
    <li><strong>Formatos:</strong> OFX (o mais confiável), CSV ou PDF gerado pelo banco (não serve foto nem digitalização).
      Testado com Itaú e Nubank. Até 2 MB e 400 lançamentos por arquivo (cerca de dois meses).</li>
    <li><strong>Revise a prévia.</strong> Nada é gravado antes de você confirmar. Cada linha tem uma situação:
      <ul>
        <li><em>Nova</em>: será importada (já vem marcada);</li>
        <li><em>Parece já lançada</em>: você já tem um lançamento com a mesma data e valor; marque só se não for o mesmo;</li>
        <li><em>Antes do início</em>: é anterior ao seu saldo inicial, que provavelmente já a inclui;</li>
        <li><em>Se anulam</em>: entrada e saída de mesmo valor no mesmo dia (ex.: Pix pago com cartão de crédito);</li>
        <li><em>Já importada</em> e <em>Data futura</em> não podem ser importadas.</li>
      </ul></li>
    <li>Use a caixa no topo da coluna <strong>Importar</strong> ou os botões <strong>Marcar todos / Desmarcar todos</strong> para
      selecionar muitas linhas de uma vez. O resumo embaixo mostra na hora quanto entra, quanto sai e como fica o saldo.</li>
    <li>Confira a <strong>categoria</strong> dos gastos e clique em <strong>Importar marcados</strong>. As categorias já vêm sugeridas:
      o Somalto lembra a que você usou da última vez para o mesmo estabelecimento ou pessoa ("como da última vez") e, na primeira vez,
      tenta adivinhar pela descrição ("sugerida pela descrição"). Quanto mais você usa, mais ele acerta.</li>
  </ol>
  <p class="ajuda">Quer testar sem um extrato seu? Na tela de importação há um <strong>extrato de exemplo</strong> (CSV com dados fictícios).</p>
  <p class="ajuda"><strong>Fatura de cartão em CSV?</strong> Nela as compras costumam vir sem sinal de menos. Se, na prévia, suas compras
    aparecerem como entradas, volte e marque <em>Inverter sinais</em>. Enviar o mesmo arquivo de novo não duplica nada.</p>

  <h2 id="extrato">8. Extrato</h2>
  <p>Em <a href="extrato.php">Extrato</a>, escolha o período (até 1 ano) e confirme a senha. Você vê o saldo anterior, cada entrada e
    saída com o saldo depois dela, e os totais. Use <strong>Imprimir / Salvar PDF</strong> ou baixe em CSV para abrir numa planilha.</p>

  <h2 id="simulador">9. Simulador de quitação</h2>
  <p>Em <a href="simulador.php">Simulador</a>, informe quanto consegue pagar <strong>a mais por mês</strong>. O Somalto compara duas
    estratégias para suas dívidas em aberto:</p>
  <ul>
    <li><strong>Bola de neve:</strong> quita primeiro a menor dívida (motiva ver dívidas sumindo);</li>
    <li><strong>Avalanche:</strong> quita primeiro a de maior juros (costuma pagar menos juros no total).</li>
  </ul>
  <p>Mostra em quantos meses você fica livre, o total de juros e a ordem de quitação. É só uma simulação: nada é gravado.</p>

  <h2 id="categorias">10. Categorias e orçamento</h2>
  <p>Já vêm algumas prontas (Alimentação, Moradia, Transporte…). Em <a href="categorias.php">Categorias</a> você cria, renomeia,
    inativa e reativa. O painel mostra os gastos do mês por categoria.</p>
  <p><strong>Orçamento:</strong> defina um <em>limite por mês</em> nas categorias que quer controlar (ex.: R$ 800 em Alimentação). O
    painel mostra uma barra com quanto já foi usado e um alerta a partir de 80% do limite; se você ligar os lembretes, o aviso vai também por e-mail.</p>

  <h2 id="metas">11. Metas de economia</h2>
  <p>Em <a href="metas.php">Metas</a>, diga para quê, quanto quer juntar e, se quiser, até quando (ex.: “Viagem”, R$ 2.000, março).
    O Somalto calcula quanto guardar por mês para chegar lá.</p>
  <ul>
    <li><strong>Guardar</strong> separa parte do saldo para a meta. O dinheiro continua no saldo, mas aparece como
      <em>reservado</em>; o painel mostra quanto está livre para usar. Só dá para guardar o que está livre.</li>
    <li><strong>Retirar</strong> devolve o valor para a parte livre, se precisar dele antes.</li>
    <li>Quando juntar tudo, o painel avisa. Clique em <strong>Concluir</strong> ao usar o dinheiro; <strong>Cancelar</strong> também
      libera o que estava guardado. As metas encerradas ficam no histórico.</li>
  </ul>

  <h2 id="conta">12. Perfil, tema e lembretes</h2>
  <ul>
    <li>Em <a href="perfil.php">Perfil</a>: trocar nome e senha, reenviar a confirmação de e-mail e ligar os <strong>lembretes por
      e-mail</strong> (um resumo diário quando há contas vencendo; precisa do e-mail confirmado).</li>
    <li><strong>Tema escuro:</strong> botão <em>Tema escuro / Tema claro</em> no menu lateral (ou no rodapé das páginas públicas).
      A escolha fica guardada no seu navegador.</li>
    <li><strong>Esqueceu a senha?</strong> Na tela de entrada, use <a href="esqueci_senha.php">Esqueci minha senha</a>: chega um link válido por 1 hora.</li>
  </ul>

  <h2 id="privacidade">13. Seus dados e privacidade</h2>
  <ul>
    <li><a href="meus_acessos.php">Meus acessos</a>: quando e de onde sua conta foi usada, e o que foi feito.</li>
    <li><a href="exportar_dados.php">Exportar meus dados</a>: baixa tudo em planilhas (CSV) dentro de um ZIP.</li>
    <li><a href="encerrar_conta.php">Encerrar conta</a>: seus dados pessoais são anonimizados na hora. Não dá para desfazer.</li>
    <li>Detalhes em <a href="privacidade.php">Política de Privacidade</a>, <a href="termos.php">Termos de Uso</a> e
      <a href="cookies.php">Política de Cookies</a>.</li>
  </ul>

  <h2 id="seguranca">14. Dicas de segurança</h2>
  <ul>
    <li>Use uma senha só para o Somalto e não compartilhe.</li>
    <li>Saia da conta (<em>Sair</em>, no fim do menu) em computadores de outras pessoas.</li>
    <li>O Somalto nunca pede sua senha por e-mail, mensagem ou telefone.</li>
    <li>Encontrou um problema de segurança? Veja como avisar na <a href="seguranca.php">Política de Segurança</a>.</li>
  </ul>
  <p><a href="#conteudo">↑ Voltar ao início</a></p>
</article>
<?php require __DIR__ . '/../templates/' . ($logado ? 'rodape.php' : 'rodape_publico.php'); ?>
