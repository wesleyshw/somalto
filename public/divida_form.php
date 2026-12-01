<?php
/**
 * Cadastro (RF07) e edição (RF08) de dívida/despesa.
 * Extend "manter categorias": permite criar uma categoria nova no próprio formulário.
 */
require __DIR__ . '/../includes/bootstrap.php';
$usuario = exigir_usuario_pronto();

$id = id_param('id');
$divida = null;
if ($id > 0) {
    $divida = divida_obter($id);
    if (!$divida) {
        abortar(404, 'Registro não encontrado.');
    }
    if ($divida['status'] !== 'pendente' || (int) $divida['parcelas_pagas'] > 0 || db_para_centavos($divida['pago_parcela_atual']) > 0) {
        flash('aviso', 'Só é possível editar dívidas pendentes que ainda não receberam pagamento.');
        redirecionar('dividas.php');
    }
} elseif (isset($_GET['id']) || isset($_POST['id'])) {
    abortar(404, 'Registro não encontrado.');
}

$v = [
    'descricao'      => $divida['descricao'] ?? '',
    'credor'         => $divida['credor'] ?? '',
    'categoria_id'   => (string) ($divida['categoria_id'] ?? ''),
    'nova_categoria' => '',
    'valor_total'    => $divida ? centavos_para_campo(db_para_centavos($divida['valor_total'])) : '',
    'num_parcelas'   => (string) ($divida['num_parcelas'] ?? '1'),
    'vencimento'     => $divida['vencimento'] ?? hoje(),
    'multa_pct'      => $divida && pct_para_bp($divida['multa_pct']) > 0 ? centavos_para_campo(pct_para_bp($divida['multa_pct'])) : '',
    'juros_mes_pct'  => $divida && pct_para_bp($divida['juros_mes_pct']) > 0 ? centavos_para_campo(pct_para_bp($divida['juros_mes_pct'])) : '',
    'recorrente'     => $divida ? (bool) (int) $divida['recorrente'] : false,
];
$erro = null;

if (metodo_post()) {
    $v = [
        'descricao'      => post('descricao', 160),
        'credor'         => post('credor', 120),
        'categoria_id'   => post('categoria_id', 12),
        'nova_categoria' => post('nova_categoria', 60),
        'valor_total'    => post('valor_total', 30),
        'num_parcelas'   => post('num_parcelas', 5),
        'vencimento'     => post('vencimento', 10),
        'multa_pct'      => post('multa_pct', 10),
        'juros_mes_pct'  => post('juros_mes_pct', 10),
        'recorrente'     => $divida ? (bool) (int) $divida['recorrente'] : post('recorrente', 1) === '1',
    ];
    if ($v['num_parcelas'] === '') {
        $v['num_parcelas'] = '1';
    }
    try {
        // Categoria nova + dívida na mesma transação: se a dívida falhar, a categoria não fica criada.
        $salvo = db_transacao(function () use ($v, $id) {
            $dados = $v;
            if ($v['nova_categoria'] !== '' || $v['categoria_id'] === '__nova') {
                if ($v['nova_categoria'] === '') {
                    throw new DomainException('Digite o nome da nova categoria.');
                }
                // Extend "manter categorias": reaproveita a categoria ativa de mesmo nome ou cria uma nova.
                $nome_cat = validar_nome_categoria($v['nova_categoria']);
                $dados['categoria_id'] = '';
                foreach (categorias_listar() as $c) {
                    if (mb_strtolower($c['nome']) === mb_strtolower($nome_cat)) {
                        $dados['categoria_id'] = (string) $c['id'];
                    }
                }
                if ($dados['categoria_id'] === '') {
                    $dados['categoria_id'] = (string) categoria_criar($nome_cat);
                }
            }
            return divida_salvar($id > 0 ? $id : null, $dados);
        });
        if ($id === 0 && $v['recorrente']) {
            gerar_recorrencias(uid());
        }
        $d = divida_obter($salvo);
        $parcela = divida_valor_parcela($d, 1);
        $msg = $id > 0 ? 'Dívida atualizada.' : 'Dívida cadastrada.';
        if ((int) $d['num_parcelas'] > 1) {
            $msg .= ' ' . $d['num_parcelas'] . ' parcelas de ' . moeda($parcela)
                . ($parcela !== divida_valor_parcela($d, (int) $d['num_parcelas']) ? ' (última de ' . moeda(divida_valor_parcela($d, (int) $d['num_parcelas'])) . ')' : '') . '.';
        }
        flash('sucesso', $msg);
        redirecionar('dividas.php');
    } catch (DomainException $ex) {
        $erro = $ex->getMessage();
    }
}

$categorias = categorias_listar();
$titulo = $divida ? 'Editar dívida' : 'Nova dívida';
$ativo = 'dividas';
require __DIR__ . '/../templates/cabecalho.php';
?>
<div class="pagina-titulo">
  <h1><?= e($titulo) ?></h1>
  <div class="acoes"><a class="botao botao-secundario" href="dividas.php">Voltar</a></div>
</div>

<?php if ($erro): ?><div class="alerta alerta-erro" role="alert"><?= e($erro) ?></div><?php endif; ?>

<form method="post" action="divida_form.php<?= $divida ? '?id=' . e($divida['id']) : '' ?>" class="formulario cartao" novalidate>
  <?= csrf_campo() ?>
  <?php if ($divida): ?><input type="hidden" name="id" value="<?= e($divida['id']) ?>"><?php endif; ?>

  <div class="campo">
    <label for="descricao" class="obrigatorio">Descrição</label>
    <input type="text" id="descricao" name="descricao" maxlength="160" required autofocus value="<?= e($v['descricao']) ?>" placeholder="Ex.: Conta de luz, Notebook">
  </div>

  <div class="campo">
    <label for="credor" class="obrigatorio">Credor</label>
    <input type="text" id="credor" name="credor" maxlength="120" required value="<?= e($v['credor']) ?>" placeholder="A quem você deve">
  </div>

  <div class="campo-linha">
    <div class="campo">
      <label for="categoria_id">Categoria</label>
      <select id="categoria_id" name="categoria_id">
        <option value="">Sem categoria</option>
        <?php foreach ($categorias as $c): ?>
          <option value="<?= e($c['id']) ?>"<?= $v['categoria_id'] === (string) $c['id'] ? ' selected' : '' ?>><?= e($c['nome']) ?></option>
        <?php endforeach; ?>
        <option value="__nova"<?= $v['categoria_id'] === '__nova' ? ' selected' : '' ?>>+ Nova categoria</option>
      </select>
    </div>
    <div class="campo" id="campo-nova-categoria">
      <label for="nova_categoria">Nova categoria</label>
      <input type="text" id="nova_categoria" name="nova_categoria" maxlength="60" value="<?= e($v['nova_categoria']) ?>" aria-describedby="nova_categoria_ajuda">
      <p class="ajuda" id="nova_categoria_ajuda">Preencha só se quiser criar uma categoria agora.</p>
    </div>
  </div>

  <div class="campo-linha">
    <div class="campo">
      <label for="valor_total" class="obrigatorio">Valor total (R$)</label>
      <input type="text" id="valor_total" name="valor_total" inputmode="decimal" required value="<?= e($v['valor_total']) ?>" placeholder="0,00">
    </div>
    <div class="campo">
      <label for="num_parcelas">Nº de parcelas</label>
      <input type="number" id="num_parcelas" name="num_parcelas" min="1" max="360" step="1" value="<?= e($v['num_parcelas']) ?>">
    </div>
    <div class="campo">
      <label for="vencimento" class="obrigatorio">Vencimento<?= (int) $v['num_parcelas'] > 1 || !$divida ? ' (1ª parcela)' : '' ?></label>
      <input type="date" id="vencimento" name="vencimento" required value="<?= e($v['vencimento']) ?>">
    </div>
  </div>

  <details class="cartao"<?= $v['multa_pct'] !== '' || $v['juros_mes_pct'] !== '' ? ' open' : '' ?>>
    <summary>Encargos por atraso (opcional)</summary>
    <div class="campo-linha">
      <div class="campo">
        <label for="multa_pct">Multa (%)</label>
        <input type="text" id="multa_pct" name="multa_pct" inputmode="decimal" value="<?= e($v['multa_pct']) ?>" placeholder="Ex.: 2" aria-describedby="multa_ajuda">
        <p class="ajuda" id="multa_ajuda">Cobrada uma vez sobre a parcela paga em atraso.</p>
      </div>
      <div class="campo">
        <label for="juros_mes_pct">Juros ao mês (%)</label>
        <input type="text" id="juros_mes_pct" name="juros_mes_pct" inputmode="decimal" value="<?= e($v['juros_mes_pct']) ?>" placeholder="Ex.: 1" aria-describedby="juros_ajuda">
        <p class="ajuda" id="juros_ajuda">Proporcional aos dias de atraso.</p>
      </div>
    </div>
  </details>

  <?php if (!$divida): ?>
    <div class="campo-check">
      <input type="checkbox" id="recorrente" name="recorrente" value="1"<?= $v['recorrente'] ? ' checked' : '' ?> aria-describedby="recorrente_ajuda">
      <label for="recorrente">Conta mensal recorrente (repete todo mês)</label>
      <p class="ajuda" id="recorrente_ajuda">Só para contas de 1 parcela, como luz, água ou internet.</p>
    </div>
  <?php elseif ($v['recorrente']): ?>
    <p class="ajuda">Conta mensal recorrente. Para parar de gerar, use "Parar recorrência" na lista.</p>
  <?php endif; ?>

  <div class="botoes">
    <button type="submit" class="botao botao-primario"><?= $divida ? 'Salvar alterações' : 'Cadastrar dívida' ?></button>
    <a class="botao botao-secundario" href="dividas.php">Cancelar</a>
  </div>
</form>
<?php require __DIR__ . '/../templates/rodape.php'; ?>
