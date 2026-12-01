<?php
/** Criar/editar fonte de renda (RF03, RF04). */
require __DIR__ . '/../includes/bootstrap.php';
$usuario = exigir_usuario_pronto();
$erro = null;

$id = id_param('id');
$fonte = null;
if (isset($_GET['id']) || isset($_POST['id'])) {
    $fonte = $id ? fonte_obter($id) : null;
    if (!$fonte) {
        abortar(404, 'Registro não encontrado.');
    }
    if ($fonte['status'] !== 'ativa') {
        flash('erro', 'Só é possível editar fontes ativas. Reative a fonte antes de editar.');
        redirecionar('fontes.php?status=inativas');
    }
}

$dados = [
    'nome'            => $fonte['nome'] ?? '',
    'tipo'            => $fonte['tipo'] ?? 'salario',
    'valor_previsto'  => $fonte ? centavos_para_campo(db_para_centavos($fonte['valor_previsto'])) : '',
    'dia_recebimento' => $fonte && $fonte['dia_recebimento'] !== null ? (string) $fonte['dia_recebimento'] : '',
    'recorrente'      => $fonte ? (bool) (int) $fonte['recorrente'] : false,
];

if (metodo_post()) {
    $dados = [
        'nome'            => post('nome', 120),
        'tipo'            => post('tipo', 20),
        'valor_previsto'  => post('valor_previsto', 30),
        'dia_recebimento' => post('dia_recebimento', 2),
        'recorrente'      => post('recorrente', 1) === '1',
    ];
    try {
        fonte_salvar($fonte ? $id : null, $dados);
        if ($dados['recorrente']) {
            gerar_recorrencias(uid());
        }
        flash('sucesso', $fonte ? 'Fonte atualizada.' : 'Fonte cadastrada.');
        redirecionar('fontes.php');
    } catch (DomainException $ex) {
        $erro = $ex->getMessage();
    }
}

$titulo = $fonte ? 'Editar fonte de renda' : 'Nova fonte de renda';
$ativo = 'fontes';
require __DIR__ . '/../templates/cabecalho.php';
?>
<div class="pagina-titulo">
  <h1><?= e($titulo) ?></h1>
  <div class="acoes"><a class="botao botao-secundario" href="fontes.php">Voltar</a></div>
</div>
<?php if ($erro): ?><div class="alerta alerta-erro" role="alert"><?= e($erro) ?></div><?php endif; ?>

<section class="cartao">
  <form method="post" action="fonte_form.php<?= $fonte ? '?id=' . (int) $id : '' ?>" class="formulario">
    <?= csrf_campo() ?>
    <?php if ($fonte): ?><input type="hidden" name="id" value="<?= (int) $id ?>"><?php endif; ?>

    <div class="campo">
      <label for="nome" class="obrigatorio">Nome</label>
      <input type="text" id="nome" name="nome" required minlength="2" maxlength="120" value="<?= e($dados['nome']) ?>" aria-describedby="nome-ajuda">
      <p class="ajuda" id="nome-ajuda">Ex.: Salário da empresa, Aluguel do apartamento.</p>
    </div>

    <div class="campo-linha">
      <div class="campo">
        <label for="tipo" class="obrigatorio">Tipo</label>
        <select id="tipo" name="tipo" required>
          <?php foreach (TIPOS_FONTE as $t): ?>
            <option value="<?= e($t) ?>"<?= $dados['tipo'] === $t ? ' selected' : '' ?>><?= e(rotulo('tipo_fonte', $t)) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="campo">
        <label for="valor_previsto">Valor previsto (R$)</label>
        <input type="text" id="valor_previsto" name="valor_previsto" inputmode="decimal" maxlength="30" placeholder="0,00" value="<?= e($dados['valor_previsto']) ?>" aria-describedby="valor-ajuda">
        <p class="ajuda" id="valor-ajuda">Quanto você espera receber por mês. Deixe 0 se variar.</p>
      </div>
      <div class="campo">
        <label for="dia_recebimento">Dia de recebimento</label>
        <input type="number" id="dia_recebimento" name="dia_recebimento" min="1" max="31" step="1" inputmode="numeric" value="<?= e($dados['dia_recebimento']) ?>" aria-describedby="dia-ajuda">
        <p class="ajuda" id="dia-ajuda">De 1 a 31 (opcional). Em meses mais curtos, vale o último dia.</p>
      </div>
    </div>

    <div class="campo-check">
      <input type="checkbox" id="recorrente" name="recorrente" value="1"<?= $dados['recorrente'] ? ' checked' : '' ?> aria-describedby="recorrente-ajuda">
      <label for="recorrente">Gerar recebimento previsto todo mês</label>
      <p class="ajuda" id="recorrente-ajuda">Cria um recebimento "previsto" a cada mês, que você confirma quando o dinheiro cair. Exige valor e dia.</p>
    </div>

    <div class="botoes">
      <button type="submit" class="botao botao-primario"><?= $fonte ? 'Salvar alterações' : 'Cadastrar fonte' ?></button>
      <a class="botao botao-secundario" href="fontes.php">Cancelar</a>
    </div>
  </form>
</section>
<?php require __DIR__ . '/../templates/rodape.php'; ?>
