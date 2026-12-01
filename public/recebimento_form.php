<?php
/** Registrar recebimento (RF09). Data futura => fica "prevista" e não soma ao saldo. */
require __DIR__ . '/../includes/bootstrap.php';
$usuario = exigir_usuario_pronto();
$erro = null;

$fontes = fontes_listar('ativa');
$ids_fontes = array_map('intval', array_column($fontes, 'id'));

$dados = [
    'valor'     => '',
    'data'      => hoje(),
    'descricao' => '',
    'fonte_id'  => 0,
];

// Pré-seleção vinda de fontes.php (recebimento_form.php?fonte_id=N)
$pre = id_param('fonte_id');
if (!metodo_post() && $pre) {
    $f = fonte_obter($pre);
    if (!$f) {
        abortar(404, 'Registro não encontrado.');
    }
    if ($f['status'] === 'ativa') {
        $dados['fonte_id'] = $pre;
        if (db_para_centavos($f['valor_previsto']) > 0) {
            $dados['valor'] = centavos_para_campo(db_para_centavos($f['valor_previsto']));
        }
    } else {
        $erro = 'Essa fonte está inativa. Escolha outra ou registre sem fonte.';
    }
}

if (metodo_post()) {
    $dados = [
        'valor'     => post('valor', 30),
        'data'      => post('data', 10),
        'descricao' => post('descricao', 160),
        'fonte_id'  => id_param('fonte_id'),
    ];
    try {
        $valor = validar_valor($dados['valor'], 'o valor recebido');
        $data = validar_data($dados['data']);
        if ($data === null) {
            throw new DomainException('Informe uma data válida.');
        }
        $fonte_id = $dados['fonte_id'] ?: null;
        if ($fonte_id !== null && !in_array($fonte_id, $ids_fontes, true)) {
            throw new DomainException('Fonte de renda inválida ou inativa.');
        }
        registrar_recebimento($valor, $data, $dados['descricao'], $fonte_id);
        if ($data > hoje()) {
            flash('info', 'Recebimento registrado como previsto para ' . data_br($data) . '. Ele não soma ao saldo até ser confirmado.');
            redirecionar('recebimentos.php?status=prevista');
        }
        flash('sucesso', 'Recebimento de ' . moeda($valor) . ' registrado e somado ao saldo.');
        redirecionar('recebimentos.php');
    } catch (DomainException $ex) {
        $erro = $ex->getMessage();
    }
}

$titulo = 'Registrar recebimento';
$ativo = 'recebimentos';
require __DIR__ . '/../templates/cabecalho.php';
?>
<div class="pagina-titulo">
  <h1>Registrar recebimento</h1>
  <div class="acoes"><a class="botao botao-secundario" href="recebimentos.php">Voltar</a></div>
</div>
<?php if ($erro): ?><div class="alerta alerta-erro" role="alert"><?= e($erro) ?></div><?php endif; ?>

<section class="cartao">
  <form method="post" action="recebimento_form.php" class="formulario">
    <?= csrf_campo() ?>
    <div class="campo-linha">
      <div class="campo">
        <label for="valor" class="obrigatorio">Valor (R$)</label>
        <input type="text" id="valor" name="valor" inputmode="decimal" maxlength="30" required placeholder="0,00" value="<?= e($dados['valor']) ?>">
      </div>
      <div class="campo">
        <label for="data" class="obrigatorio">Data</label>
        <input type="date" id="data" name="data" required value="<?= e($dados['data']) ?>" aria-describedby="data-ajuda">
        <p class="ajuda" id="data-ajuda">Se a data for futura, o recebimento fica como "previsto" e não soma ao saldo até você confirmá-lo.</p>
      </div>
    </div>

    <div class="campo">
      <label for="fonte_id">Fonte de renda</label>
      <select id="fonte_id" name="fonte_id" aria-describedby="fonte-ajuda">
        <option value="">Sem fonte</option>
        <?php foreach ($fontes as $f): ?>
          <option value="<?= (int) $f['id'] ?>"<?= (int) $f['id'] === (int) $dados['fonte_id'] ? ' selected' : '' ?>><?= e($f['nome']) ?></option>
        <?php endforeach; ?>
      </select>
      <p class="ajuda" id="fonte-ajuda">Opcional. Só aparecem fontes ativas.</p>
    </div>

    <div class="campo">
      <label for="descricao">Descrição</label>
      <input type="text" id="descricao" name="descricao" maxlength="160" value="<?= e($dados['descricao']) ?>" aria-describedby="descricao-ajuda">
      <p class="ajuda" id="descricao-ajuda">Se ficar em branco, usamos o nome da fonte. Sem fonte, a descrição é obrigatória.</p>
    </div>

    <div class="botoes">
      <button type="submit" class="botao botao-primario">Registrar</button>
      <a class="botao botao-secundario" href="recebimentos.php">Cancelar</a>
    </div>
  </form>
</section>
<?php require __DIR__ . '/../templates/rodape.php'; ?>
