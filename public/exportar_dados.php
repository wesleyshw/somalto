<?php
/** Exportar meus dados (LGPD): ZIP com CSVs de tudo que está na conta. Exige senha recente. */
require __DIR__ . '/../includes/bootstrap.php';
$usuario = exigir_login();
exigir_senha_recente();

if (metodo_post()) {
    $id = uid();
    $tabelas = [
        'usuario' => [
            'SELECT id, nome, email, email_pendente, email_pendente_ate, saldo, onboarding_concluido, email_confirmado_em, lembrete_email, demo,
                    termos_versao, termos_aceitos_em, status, criado_em, atualizado_em
               FROM usuarios WHERE id = ?',
            ['id', 'nome', 'email', 'email_pendente', 'email_pendente_ate', 'saldo', 'onboarding_concluido', 'email_confirmado_em', 'lembrete_email', 'demo',
             'termos_versao', 'termos_aceitos_em', 'status', 'criado_em', 'atualizado_em'],
        ],
        'categorias' => [
            'SELECT id, nome, orcamento, status, criado_em, atualizado_em FROM categorias WHERE usuario_id = ? ORDER BY id',
            ['id', 'nome', 'orcamento', 'status', 'criado_em', 'atualizado_em'],
        ],
        'fontes_renda' => [
            'SELECT id, nome, tipo, valor_previsto, dia_recebimento, recorrente, status, inativada_em, criado_em, atualizado_em
               FROM fontes_renda WHERE usuario_id = ? ORDER BY id',
            ['id', 'nome', 'tipo', 'valor_previsto', 'dia_recebimento', 'recorrente', 'status', 'inativada_em', 'criado_em', 'atualizado_em'],
        ],
        'dividas' => [
            'SELECT id, categoria_id, descricao, credor, valor_total, num_parcelas, valor_parcela, parcelas_pagas, pago_parcela_atual,
                    dia_vencimento, vencimento, multa_pct, juros_mes_pct, recorrente, recorrencia_ativa, recorrencia_id, referencia,
                    status, liquidada_em, cancelada_em, criado_em, atualizado_em
               FROM dividas WHERE usuario_id = ? ORDER BY id',
            ['id', 'categoria_id', 'descricao', 'credor', 'valor_total', 'num_parcelas', 'valor_parcela', 'parcelas_pagas', 'pago_parcela_atual',
             'dia_vencimento', 'vencimento', 'multa_pct', 'juros_mes_pct', 'recorrente', 'recorrencia_ativa', 'recorrencia_id', 'referencia',
             'status', 'liquidada_em', 'cancelada_em', 'criado_em', 'atualizado_em'],
        ],
        'movimentacoes' => [
            'SELECT id, tipo, natureza, valor, valor_principal, valor_encargos, descricao, data_movimento, status, fonte_id, divida_id,
                    categoria_id, estorno_de_id, referencia, importacao_id, criado_em, efetivada_em, atualizado_em
               FROM movimentacoes WHERE usuario_id = ? ORDER BY data_movimento, id',
            ['id', 'tipo', 'natureza', 'valor', 'valor_principal', 'valor_encargos', 'descricao', 'data_movimento', 'status', 'fonte_id', 'divida_id',
             'categoria_id', 'estorno_de_id', 'referencia', 'importacao_id', 'criado_em', 'efetivada_em', 'atualizado_em'],
        ],
        'importacoes' => [
            'SELECT id, formato, arquivo_nome, arquivo_hash, qtd_lidas, qtd_importadas, total_entradas, total_saidas, criado_em
               FROM importacoes WHERE usuario_id = ? ORDER BY id',
            ['id', 'formato', 'arquivo_nome', 'arquivo_hash', 'qtd_lidas', 'qtd_importadas', 'total_entradas', 'total_saidas', 'criado_em'],
        ],
        'metas' => [
            'SELECT id, nome, valor_alvo, data_alvo, status, encerrada_em, criado_em, atualizado_em FROM metas WHERE usuario_id = ? ORDER BY id',
            ['id', 'nome', 'valor_alvo', 'data_alvo', 'status', 'encerrada_em', 'criado_em', 'atualizado_em'],
        ],
        'metas_movimentos' => [
            'SELECT id, meta_id, tipo, valor, data, criado_em FROM metas_movimentos WHERE usuario_id = ? ORDER BY data, id',
            ['id', 'meta_id', 'tipo', 'valor', 'data', 'criado_em'],
        ],
        'auditoria' => [
            'SELECT id, acao, detalhes, ip, user_agent, criado_em FROM auditoria WHERE usuario_id = ? ORDER BY id',
            ['id', 'acao', 'detalhes', 'ip', 'user_agent', 'criado_em'],
        ],
    ];

    if (limite_registrar('exportar:' . uid(), 6, 3600, 3600)) {
        flash('erro', 'Limite de exportações atingido. Tente novamente em 1 hora.');
        redirecionar('perfil.php');
    }
    $temporarios = [];
    $tmp = tempnam(pasta_temporaria(), 'somalto-exp-');
    if ($tmp === false) {
        throw new RuntimeException('Não foi possível criar arquivo temporário para a exportação.');
    }
    try {
        $zip = new ZipArchive();
        if ($zip->open($tmp, ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('Não foi possível criar o ZIP da exportação.');
        }
        // Cada tabela vai para um CSV temporário gravado linha a linha (sem montar tudo na memória);
        // o ZIP lê esses arquivos ao fechar.
        foreach ($tabelas as $nome => [$sql, $colunas]) {
            $csv = tempnam(pasta_temporaria(), 'somalto-csv-');
            if ($csv === false) {
                throw new RuntimeException('Não foi possível criar arquivo temporário para a exportação.');
            }
            $temporarios[] = $csv;
            exportar_csv_arquivo($csv, $sql, [$id], $colunas);
            $zip->addFile($csv, $nome . '.csv');
        }
        $zip->addFromString('LEIA-ME.txt',
            "Exportação dos seus dados do Somalto em " . date('d/m/Y H:i') . ".\r\n\r\n"
            . "Arquivos CSV em UTF-8, separados por ponto e vírgula (;). Valores em reais com ponto decimal.\r\n"
            . "Textos que começam com = + - @ recebem um apóstrofo (') na frente para não virarem fórmulas na planilha.\r\n"
            . "A senha não é exportada: no banco existe apenas um resumo criptográfico dela.\r\n");
        $zip->close();

        auditar('dados_exportados');
        $nome_arquivo = 'somalto-meus-dados-' . date('Y-m-d') . '.zip';
        header('Content-Type: application/zip');
        header('Content-Disposition: attachment; filename="' . $nome_arquivo . '"');
        header('Content-Length: ' . filesize($tmp));
        readfile($tmp);
    } finally {
        // Arquivos temporários do sistema operacional (não são registros do banco).
        foreach (array_merge([$tmp], $temporarios) as $t) {
            if (is_file($t)) {
                unlink($t);
            }
        }
    }
    exit;
}

$titulo = 'Exportar meus dados';
$ativo = 'perfil';
require __DIR__ . '/../templates/cabecalho.php';
?>
<div class="pagina-titulo"><h1>Exportar meus dados</h1> <div class="acoes"><a class="botao botao-secundario" href="perfil.php">Voltar ao perfil</a></div></div>
<section class="cartao pilha">
  <p>Baixe um arquivo ZIP com uma cópia de tudo que está na sua conta, em planilhas (CSV) que abrem no Excel, LibreOffice ou Google Planilhas:</p>
  <ul>
    <li>seus dados de cadastro (sem a senha);</li>
    <li>categorias, fontes de renda e despesas;</li>
    <li>todas as movimentações (recebimentos, pagamentos e estornos);</li>
    <li>o registro de acessos e ações da conta.</li>
  </ul>
  <p>Guarde o arquivo em lugar seguro: ele contém informações financeiras pessoais.</p>
  <form method="post" action="exportar_dados.php">
    <?= csrf_campo() ?>
    <div class="botoes"><button type="submit" class="botao botao-primario">Baixar meus dados (ZIP)</button></div>
  </form>
</section>
<?php require __DIR__ . '/../templates/rodape.php'; ?>
