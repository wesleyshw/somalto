<?php
/**
 * Perguntas frequentes. Pública: quem está logado vê com o menu lateral; quem não está, com o layout
 * das páginas públicas. Funciona sem JavaScript (<details>); com JavaScript ganha a busca e abre a
 * pergunta do link (#id).
 */
require __DIR__ . '/../includes/bootstrap.php';

$logado = usuario_atual() !== null;
$titulo = 'Perguntas frequentes';
if ($logado) {
    $ativo = 'duvidas';
    require __DIR__ . '/../templates/cabecalho.php';
} else {
    $pagina_larga = true;
    require __DIR__ . '/../templates/cabecalho_publico.php';
}

$contato = (string) config('CONTATO_PRIVACIDADE');
$contato_html = filter_var($contato, FILTER_VALIDATE_EMAIL)
    ? '<a href="mailto:' . e($contato) . '">' . e($contato) . '</a>'
    : 'o canal indicado na <a href="privacidade.php">Política de Privacidade</a>';

// [grupo => [id => [pergunta, resposta em HTML]]]. Textos fixos do sistema; só $contato_html vem da configuração (escapado acima).
$grupos = [
    'Sobre o Somalto' => [
        'o-que-e' => ['O que é o Somalto?',
            '<p>Um caderno de contas on-line: você registra o que tem, o que recebe e o que precisa pagar, e o Somalto calcula o saldo,
             avisa dos vencimentos, calcula multa e juros de atraso e mostra para onde o dinheiro vai. É gratuito.</p>'],
        'banco' => ['O Somalto acessa a minha conta do banco?',
            '<p><strong>Não.</strong> Ele não se conecta ao banco nem movimenta dinheiro. Tudo o que aparece foi digitado por você ou
             importado de um extrato que você mesmo baixou do banco.</p>'],
        'demo' => ['Dá para experimentar sem criar conta?',
            '<p>Sim. Na tela de entrada, clique em <strong>Experimentar sem cadastro</strong>. Abre uma conta com 3 meses de dados
             fictícios; a senha para confirmar ações aparece na faixa do topo. Ela é anonimizada sozinha em 24 horas.</p>'],
        'celular' => ['Funciona no celular? Tem tema escuro?',
            '<p>Sim. O site se ajusta a qualquer tela; no celular o menu abre pelo botão ☰ no topo. O botão de tema (sol/lua), no
             menu ou no rodapé, alterna entre claro e escuro e fica salvo no aparelho.</p>'],
    ],
    'Conta e acesso' => [
        'confirmacao' => ['Não recebi o e-mail de confirmação (ou de nova senha).',
            '<p>Procure na caixa de <strong>spam / lixo eletrônico</strong>: por ser um serviço novo, os e-mails às vezes vão para lá.
             Se encontrar, marque como “não é spam”. Para receber de novo a confirmação, vá em
             <a href="perfil.php#email">Perfil → Reenviar confirmação</a>.</p>'],
        'esqueci' => ['Esqueci minha senha.',
            '<p>Na tela de entrada, clique em <a href="esqueci_senha.php">Esqueci minha senha</a> e informe seu e-mail. O link que chega
             vale por 1 hora e só pode ser usado uma vez.</p>'],
        'bloqueio' => ['Apareceu “Muitas tentativas. Aguarde 15 minutos”.',
            '<p>Depois de várias senhas erradas seguidas, a entrada fica bloqueada por 15 minutos para proteger a conta contra quem tenta
             adivinhar senhas. Espere e tente de novo, ou use <a href="esqueci_senha.php">Esqueci minha senha</a>.</p>'],
        'senha-de-novo' => ['Por que o sistema pede minha senha de novo?',
            '<p>Para ações com dinheiro ou dados sensíveis (pagar, estornar, ver o extrato, importar e exportar), o Somalto confirma que é
             você mesmo. Depois de confirmar, você fica 5 minutos sem precisar digitar de novo.</p>'],
        'idade' => ['Quem pode criar conta?',
            '<p>Pessoas com 18 anos ou mais. O cadastro pede nome, e-mail e senha; depois, na configuração inicial, o saldo atual ou uma
             fonte de renda.</p>'],
    ],
    'Despesas, pagamentos e saldo' => [
        'nova-despesa' => ['Como lanço uma despesa ou conta a pagar?',
            '<p>Use o botão <strong>+ Nova despesa</strong> (no menu ou o <strong>+</strong> no topo do celular). Informe valor,
             vencimento, número de parcelas e, se quiser, a categoria, multa e juros por atraso. Marque “repetir todo mês” para contas
             fixas, como aluguel e internet.</p>'],
        'pagar' => ['Paguei uma conta. Como registro?',
            '<p>Em <a href="dividas.php">Dívidas</a>, clique em <strong>Pagar</strong> na conta, confira a prévia (com multa e juros se
             estiver atrasada) e confirme com a senha. O valor sai do saldo e a parcela fica paga.</p>'],
        'saldo-insuficiente' => ['Apareceu “Saldo insuficiente”.',
            '<p>O Somalto não deixa pagar mais do que o saldo registrado. Registre antes o dinheiro que entrou em
             <a href="recebimentos.php">Recebimentos</a> (ou confirme um recebimento previsto) e tente de novo.</p>'],
        'apagar' => ['Lancei algo errado. Como apago?',
            '<p>Nada é apagado no Somalto, para o histórico ficar confiável. Para desfazer, vá em
             <a href="movimentacoes.php">Movimentações</a> e use <strong>Estornar</strong>: entra um lançamento ao contrário e o saldo
             volta ao que era. Uma despesa ainda não paga pode ser editada ou cancelada em <a href="dividas.php">Dívidas</a>.</p>'],
        'negativo' => ['Estou no negativo. Posso começar assim?',
            '<p>Sim. Na configuração inicial, marque <strong>Estou no negativo</strong> e informe quanto falta. O saldo começa negativo e
             vai subindo conforme você registra os recebimentos.</p>'],
        'previsto' => ['O que é um recebimento “previsto”?',
            '<p>É um dinheiro com data futura (salário do mês que vem, por exemplo). Ele não entra no saldo até você confirmar, em
             <a href="recebimentos.php">Recebimentos</a>, que caiu de fato.</p>'],
    ],
    'Categorias e orçamento' => [
        'orcamento-zerado' => ['Defini um limite na categoria, mas o orçamento do mês aparece zerado.',
            '<p>O orçamento soma, em cada categoria, o que já foi <strong>pago no mês</strong> e as despesas <strong>pendentes que vencem no
             mês</strong>. Confira dois pontos:</p>
             <ul><li>a despesa precisa ter a <strong>categoria</strong> escolhida (despesas e lançamentos sem categoria não entram);</li>
             <li>despesas que vencem em outro mês contam no orçamento daquele mês.</li></ul>
             <p>Uma despesa ainda sem pagamento pode ganhar categoria em <a href="dividas.php">Dívidas → Editar</a>.</p>'],
        'alerta-orcamento' => ['Quando aparece o alerta de orçamento?',
            '<p>A barra fica amarela e aparece um aviso no painel a partir de 80% do limite; fica vermelha quando passa de 100%. O aviso
             também vai no e-mail de lembretes, se estiver ligado no <a href="perfil.php">Perfil</a>.</p>'],
        'categoria-limite' => ['Como defino o limite de uma categoria?',
            '<p>Em <a href="categorias.php">Categorias</a>, preencha o “limite mensal” da categoria e salve. Deixe vazio para tirar o
             limite.</p>'],
    ],
    'Metas de economia' => [
        'metas' => ['Como funcionam as metas de economia?',
            '<p>Em <a href="metas.php">Metas</a>, diga quanto quer juntar e até quando. Cada vez que separar dinheiro, use
             <strong>Guardar</strong>: o valor continua no saldo, mas fica <strong>reservado</strong> para a meta, e o painel mostra
             quanto sobra livre para usar. Com data definida, o Somalto calcula quanto guardar por mês.</p>'],
        'metas-saldo' => ['Guardar numa meta tira dinheiro do saldo?',
            '<p>Não. O saldo continua o mesmo; só uma parte dele passa a ser “reservada”. Por isso só dá para guardar até o que está
             livre. Se precisar do dinheiro, use <strong>Retirar</strong>; ao <strong>Concluir</strong> ou <strong>Cancelar</strong> a
             meta, tudo o que estava guardado volta a ficar livre.</p>'],
    ],
    'Importar extrato' => [
        'formatos' => ['Quais arquivos posso importar?',
            '<p>OFX, CSV ou o PDF do extrato gerado pelo próprio banco (testado com Itaú e Nubank). Se o PDF não for aceito, baixe o
             extrato em OFX ou CSV no aplicativo do banco. Para testar, há um extrato de exemplo na página
             <a href="importar.php">Importar extrato</a>.</p>'],
        'duplicar' => ['Se eu importar o mesmo extrato duas vezes, duplica?',
            '<p>Não. Cada linha do extrato é reconhecida; as que já foram importadas aparecem marcadas e não entram de novo.</p>'],
        'sugestao' => ['A categoria sugerida veio errada.',
            '<p>Troque na tela de revisão antes de importar: nada é gravado antes de você confirmar. O Somalto aprende com as suas escolhas
             e, na próxima vez, sugere a categoria que você usou para aquele estabelecimento.</p>'],
    ],
    'Simulador de quitação' => [
        'simulador' => ['Como funciona o simulador?',
            '<p>Em <a href="simulador.php">Simulador</a>, marque as dívidas, informe os juros ao mês de cada uma e quanto pode pagar a mais
             por mês. Ele compara duas estratégias: <strong>bola de neve</strong> (quita primeiro a menor dívida) e
             <strong>avalanche</strong> (quita primeiro a de maior juros), mostrando em quantos meses quita tudo e quanto paga de juros.</p>'],
        'simulador-grava' => ['O simulador muda alguma coisa nas minhas dívidas?',
            '<p>Não. Ele só faz a conta; nada é gravado. Os juros vêm preenchidos com os da dívida, mas você pode mudar para testar.</p>'],
    ],
    'Privacidade e dados' => [
        'quem-ve' => ['Quem vê os meus dados?',
            '<p>Só você. Cada conta enxerga apenas os próprios registros, e a administração do site não tem acesso a valores, despesas ou
             movimentações: vê só nome, e-mail e situação da conta, para dar suporte.</p>'],
        'exportar' => ['Como baixo os meus dados ou encerro a conta?',
            '<p>No <a href="perfil.php">Perfil</a>: <strong>Exportar meus dados</strong> baixa tudo em planilhas (CSV num ZIP), e
             <strong>Encerrar conta</strong> anonimiza seus dados na hora. <strong>Meus acessos</strong> mostra as entradas e ações na
             conta.</p>'],
        'cookies' => ['O site usa cookies?',
            '<p>Só um, necessário para manter você conectado. Não há propaganda nem rastreadores. Detalhes na
             <a href="cookies.php">Política de Cookies</a>.</p>'],
    ],
];
?>
<article class="cartao pilha documento duvidas">
  <h1 class="cartao-titulo">Perguntas frequentes</h1>
  <p>Respostas rápidas para as dúvidas mais comuns. Para o passo a passo completo, veja <a href="ajuda.php">Como usar</a>.</p>

  <div class="campo duvidas-busca" data-faq-busca hidden>
    <label for="faq-busca">Buscar uma dúvida</label>
    <input type="search" id="faq-busca" placeholder="Ex.: senha, orçamento, extrato" autocomplete="off">
    <p class="ajuda" data-faq-vazio hidden>Nenhuma pergunta encontrada. Tente outra palavra ou fale com a gente (no fim da página).</p>
  </div>

  <?php foreach ($grupos as $grupo => $perguntas): ?>
    <section class="duvidas-grupo" aria-label="<?= e($grupo) ?>">
      <h2><?= e($grupo) ?></h2>
      <?php foreach ($perguntas as $id => [$pergunta, $resposta]): ?>
        <details id="<?= e($id) ?>" class="duvida">
          <summary><?= e($pergunta) ?></summary>
          <div class="pilha"><?= $resposta ?></div>
        </details>
      <?php endforeach; ?>
    </section>
  <?php endforeach; ?>

  <section class="duvidas-grupo" aria-labelledby="faq-contato">
    <h2 id="faq-contato">Não encontrou a resposta?</h2>
    <p>Veja o tutorial <a href="ajuda.php">Como usar</a> ou escreva para <?= $contato_html ?>.</p>
  </section>
</article>
<?php require __DIR__ . '/../templates/' . ($logado ? 'rodape.php' : 'rodape_publico.php'); ?>
