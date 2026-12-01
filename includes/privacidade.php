<?php
/**
 * Privacidade (LGPD): encerramento de conta com anonimização e retenção de dados.
 *
 * Regra do projeto: nada é apagado (RNF02). Por isso, no encerramento, os dados pessoais são
 * ANONIMIZADOS no lugar (Art. 5º, XI; Art. 16, IV): ficam só valores, datas e tipos dos lançamentos,
 * sem nome, e-mail, textos livres (que podem citar terceiros, ex.: nomes de Pix) nem IP/navegador.
 */

/** Hash que nunca confere com senha nenhuma (password_verify devolve false): conta encerrada não entra. Barato,
 * ao contrário de gerar um bcrypt por conta (auditoria run-4: a limpeza em lote estourava o tempo). */
const SENHA_INUTILIZAVEL = '!encerrada';

const ARQUIVO_ENCERRAMENTOS = __DIR__ . '/../storage/encerramentos.txt';

/**
 * Encerra e anonimiza a conta $id (sem depender de sessão: usado pela página e pela reaplicação
 * após restaurar backup). Devolve true se havia o que anonimizar.
 */
function conta_anonimizar(int $id): bool
{
    return db_transacao(function () use ($id) {
        $u = db_linha('SELECT id, status FROM usuarios WHERE id = ? FOR UPDATE', [$id]);
        if (!$u) {
            return false;
        }
        // E-mail anonimizado com sufixo aleatório: não previsível e não ocupável por cadastro (.invalid é recusado).
        db_alterar(
            "UPDATE usuarios
                SET status = 'encerrado', encerrado_em = COALESCE(encerrado_em, NOW()), nome = 'Conta encerrada',
                    email = CONCAT('encerrada-', id, '-', ?, '@anonimo.invalid'), senha_hash = ?,
                    lembrete_email = 0, email_pendente = NULL, email_pendente_ate = NULL, versao_sessao = versao_sessao + 1
              WHERE id = ?",
            [bin2hex(random_bytes(8)), SENHA_INUTILIZAVEL, $id]
        );
        // Links pendentes (confirmação/redefinição) deixam de valer.
        db_alterar('UPDATE tokens_email SET usado_em = NOW() WHERE usuario_id = ? AND usado_em IS NULL', [$id]);
        // Textos livres: podem conter nomes, CPF ou dados de terceiros.
        db_alterar("UPDATE movimentacoes SET descricao = CASE tipo
                        WHEN 'saldo_inicial' THEN 'Saldo inicial' WHEN 'recebimento' THEN 'Recebimento'
                        WHEN 'pagamento' THEN 'Pagamento' ELSE 'Estorno' END
                     WHERE usuario_id = ?", [$id]);
        db_alterar("UPDATE dividas SET descricao = 'Despesa', credor = 'Anonimizado' WHERE usuario_id = ?", [$id]);
        db_alterar("UPDATE fontes_renda SET nome = 'Fonte de renda' WHERE usuario_id = ?", [$id]);
        // Em duas etapas: o nome é único por usuário, e numa só etapa "Categoria 7" (nome digitado) poderia
        // colidir com o nome final de outra categoria e abortar o encerramento.
        db_alterar("UPDATE categorias SET nome = CONCAT('~anon-', ?, '-', id) WHERE usuario_id = ?", [bin2hex(random_bytes(6)), $id]);
        db_alterar("UPDATE categorias SET nome = CONCAT('Categoria ', id) WHERE usuario_id = ?", [$id]);
        db_alterar("UPDATE importacoes SET arquivo_nome = 'arquivo removido' WHERE usuario_id = ?", [$id]);
        db_alterar("UPDATE metas SET nome = 'Meta' WHERE usuario_id = ?", [$id]);
        // Registros de acesso: sem IP, navegador nem textos digitados (ex.: motivo do estorno).
        db_alterar("UPDATE auditoria SET ip = NULL, user_agent = NULL,
                           detalhes = IF(JSON_VALID(detalhes) AND JSON_CONTAINS_PATH(detalhes, 'one', '$.motivo'), JSON_REMOVE(detalhes, '$.motivo'), detalhes)
                     WHERE usuario_id = ?", [$id]);
        return true;
    });
}

/**
 * Registro do encerramento FORA do banco (sem dado pessoal): "id;data do encerramento;criado=data de
 * criação da conta". Se um backup anterior ao encerramento for restaurado,
 * scripts/reaplicar_encerramentos.php anonimiza de novo. A data de criação identifica a conta: depois
 * de restaurar um backup antigo o id pode ser reutilizado por outra pessoa, que não deve ser anonimizada.
 */
function encerramento_registrar(int $id, string $arquivo = ARQUIVO_ENCERRAMENTOS): void
{
    $criado = (string) db_valor('SELECT criado_em FROM usuarios WHERE id = ?', [$id]);
    $linha = $id . ';' . date('c') . ';criado=' . str_replace(' ', 'T', $criado) . "\n";
    if (@file_put_contents($arquivo, $linha, FILE_APPEND | LOCK_EX) === false) {
        registrar_log('ATENÇÃO: não foi possível registrar o encerramento da conta ' . $id . ' em ' . $arquivo);
    }
}

/**
 * Encerramentos registrados fora do banco: lista de ['id' => int, 'encerrado' => 'AAAA-MM-DD HH:MM:SS'|null,
 * 'criado' => 'AAAA-MM-DD HH:MM:SS'|null]. Linhas antigas (sem "criado=") têm 'criado' null.
 */
function encerramentos_registrados(string $arquivo = ARQUIVO_ENCERRAMENTOS): array
{
    if (!is_file($arquivo)) {
        return [];
    }
    $lista = [];
    foreach (file($arquivo, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $linha) {
        if (!preg_match('/^(\d{1,10});([^;]*)(?:;criado=(\d{4}-\d{2}-\d{2})T(\d{2}:\d{2}:\d{2}))?/', $linha, $m)) {
            continue;
        }
        $t = strtotime($m[2]);
        $lista[] = [
            'id' => (int) $m[1],
            'encerrado' => $t ? date('Y-m-d H:i:s', $t) : null,
            'criado' => isset($m[3]) && $m[3] !== '' ? $m[3] . ' ' . $m[4] : null,
        ];
    }
    return $lista;
}

/**
 * A conta do registro deve ser anonimizada de novo? Só se for a MESMA conta (mesma data de criação;
 * em registros antigos, criada antes do encerramento) e ainda não estiver anonimizada.
 */
function encerramento_deve_reaplicar(array $registro, ?array $usuario): bool
{
    if (!$usuario) {
        return false;
    }
    if ($usuario['status'] === 'encerrado' && str_ends_with((string) $usuario['email'], '@anonimo.invalid')) {
        return false;
    }
    if ($registro['criado'] !== null) {
        return $usuario['criado_em'] === $registro['criado'];
    }
    return $registro['encerrado'] !== null && $usuario['criado_em'] <= $registro['encerrado'];
}

/**
 * Retenção (rodada pelo cron diário):
 *  - registros de acesso (auditoria): IP e navegador anonimizados após 12 meses (o Marco Civil,
 *    Art. 15, exige guardar por 6 meses; mais 6 meses por legítimo interesse de segurança — LIA em .lgpd/lia/);
 *  - logs de arquivo da aplicação (storage/logs/app-AAAA-MM.log) apagados após 6 meses.
 * Devolve ['auditoria' => linhas anonimizadas, 'logs' => arquivos removidos].
 */
function retencao_aplicar(?string $agora = null): array
{
    $agora = $agora ?? date('Y-m-d H:i:s');
    $n = db_alterar(
        "UPDATE auditoria SET ip = NULL, user_agent = NULL
          WHERE criado_em < DATE_SUB(?, INTERVAL 12 MONTH) AND (ip IS NOT NULL OR user_agent IS NOT NULL)",
        [$agora]
    );
    $limite = date('Y-m', strtotime($agora . ' -6 months'));
    $removidos = 0;
    foreach (glob(__DIR__ . '/../storage/logs/app-*.log') ?: [] as $arq) {
        if (preg_match('/app-(\d{4}-\d{2})\.log$/', $arq, $m) && $m[1] < $limite && is_file($arq) && !is_link($arq)) {
            $removidos += (int) @unlink($arq); // arquivo de log em disco (não é registro do banco)
        }
    }
    // Temporários da exportação esquecidos por uma requisição que morreu no meio (o finally não roda em erro fatal).
    $temporarios = 0;
    foreach (glob(__DIR__ . '/../storage/tmp/somalto-*') ?: [] as $arq) {
        if (is_file($arq) && !is_link($arq) && filemtime($arq) < time() - 3600) {
            $temporarios += (int) @unlink($arq); // arquivo temporário em disco (não é registro do banco)
        }
    }
    return ['auditoria' => $n, 'logs' => $removidos, 'temporarios' => $temporarios];
}
