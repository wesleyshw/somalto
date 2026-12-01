<?php
/**
 * Tarefa diária (recorrências do mês, retenção LGPD e e-mails de lembrete).
 * Chamada pelo cron (scripts/cron_diario.php) ou, em hospedagem sem cron (CRON_WEB=1), pelo primeiro
 * acesso de cada dia (tarefa_diaria_pela_web). Idempotente: rodar duas vezes no mesmo dia não duplica nada.
 */

const TAREFA_DIARIA_MARCA = __DIR__ . '/../storage/logs/tarefa_diaria.dia';
const TAREFA_DIARIA_TRAVA = __DIR__ . '/../storage/logs/cron_diario.lock';

/** Executa a tarefa para $data. Devolve ['resumo' => texto, 'falhas' => n]. Não trava: quem chama trava. */
function tarefa_diaria_executar(string $data): array
{
    $inicio = microtime(true);
    $gerados = gerar_recorrencias(null, $data);
    $retencao = retencao_aplicar(); // LGPD: anonimiza IP/navegador antigos e apaga logs de arquivo vencidos
    $trocas = email_pendente_aplicar(); // trocas de e-mail pedidas ao admin cuja carência terminou

    $usuarios = db_linhas(
        "SELECT id, nome, email FROM usuarios
          WHERE status = 'ativo' AND lembrete_email = 1 AND email_confirmado_em IS NOT NULL
          ORDER BY id"
    );
    $enviados = 0;
    $ja_enviados = 0;
    $sem_alertas = 0;
    $falhas = 0;
    $marca_dia = json_encode(['data' => $data]);

    foreach ($usuarios as $u) {
        $id = (int) $u['id'];
        $ja = (int) db_valor(
            "SELECT COUNT(*) FROM auditoria WHERE usuario_id = ? AND acao = 'lembrete_enviado' AND detalhes = ?",
            [$id, $marca_dia]
        );
        if ($ja > 0) {
            $ja_enviados++;
            continue;
        }
        $alertas = alertas_usuario($id, $data);
        if (!$alertas) {
            $sem_alertas++;
            continue;
        }

        $itens_html = '';
        $itens_texto = '';
        $cores = ['erro' => '#B42318', 'aviso' => '#B54708', 'info' => '#1F2933'];
        foreach ($alertas as $a) {
            $url = email_url($a['link']);
            $cor = $cores[$a['tipo']] ?? '#1F2933';
            $itens_html .= '<tr><td style="padding:10px 0;border-bottom:1px solid #E4E7EB;color:' . $cor . ';">'
                . e($a['mensagem']) . '<br><a href="' . e($url) . '" style="color:#0F7B5F;font-size:13px;">Abrir no Somalto</a></td></tr>';
            $itens_texto .= '- ' . $a['mensagem'] . "\n  " . $url . "\n";
        }
        $titulo = 'Seus lembretes de ' . data_br($data);
        $html = email_layout($titulo,
            '<p>Olá, ' . e($u['nome']) . '. Estes itens precisam da sua atenção:</p>'
            . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0">' . $itens_html . '</table>'
            . email_botao(email_url('painel.php'), 'Abrir o painel')
            . '<p style="font-size:13px;color:#52606D;">Você recebe este e-mail porque ativou os lembretes. Para desativar, acesse '
            . '<a href="' . e(email_url('perfil.php')) . '" style="color:#0F7B5F;">Perfil</a>.</p>'
        );
        $texto = "Olá, {$u['nome']}. Estes itens precisam da sua atenção:\n\n" . $itens_texto
            . "\nAbrir o painel: " . email_url('painel.php') . "\n"
            . "Para não receber mais, desative os lembretes em " . email_url('perfil.php') . "\n";

        if (enviar_email($u['email'], 'Somalto: ' . count($alertas) . ' lembrete(s) para hoje', $html, $texto)) {
            auditar('lembrete_enviado', ['data' => $data], $id);
            $enviados++;
        } else {
            $falhas++;
        }
    }

    // Por último (auditoria run-4): a limpeza das demonstrações, que visitantes anônimos conseguem inflar, nunca
    // impede os lembretes dos usuários reais; e tem limite de tempo próprio (o que sobrar fica para o dia seguinte).
    $demos = demo_limpar(10.0);

    $resumo = sprintf(
        'cron_diario %s: recorrências %d dívida(s) e %d recebimento(s); lembretes: %d enviado(s), %d já enviado(s) hoje, %d sem alertas, %d falha(s); retenção: %d acesso(s) anonimizado(s), %d log(s) removido(s), %d temporário(s); trocas de e-mail aplicadas: %d; demonstrações encerradas: %d [%.1fs]',
        $data, $gerados['dividas'], $gerados['recebimentos'], $enviados, $ja_enviados, $sem_alertas, $falhas, $retencao['auditoria'], $retencao['logs'], $retencao['temporarios'] ?? 0, $trocas, $demos, microtime(true) - $inicio
    );
    return ['resumo' => $resumo, 'falhas' => $falhas];
}

/**
 * Hospedagem sem cron (CRON_WEB=1): roda a tarefa uma vez por dia, depois de a página ter sido enviada,
 * no primeiro acesso do dia. Usa trava de arquivo para nunca rodar em paralelo.
 */
function tarefa_diaria_pela_web(): void
{
    if (config('CRON_WEB') !== '1') {
        return;
    }
    $hoje = hoje();
    if (@file_get_contents(TAREFA_DIARIA_MARCA) === $hoje) {
        return;
    }
    register_shutdown_function(function () use ($hoje) {
        $trava = @fopen(TAREFA_DIARIA_TRAVA, 'c');
        if ($trava === false || !flock($trava, LOCK_EX | LOCK_NB)) {
            return;
        }
        try {
            if (@file_get_contents(TAREFA_DIARIA_MARCA) === $hoje) {
                return; // outro acesso terminou enquanto este esperava
            }
            if (function_exists('fastcgi_finish_request')) {
                fastcgi_finish_request(); // o visitante não espera pela tarefa
            } elseif (function_exists('litespeed_finish_request')) {
                litespeed_finish_request();
            }
            ignore_user_abort(true);
            @set_time_limit(25);
            // Marca antes de rodar: se a tarefa falhar, tenta de novo amanhã (não a cada acesso).
            file_put_contents(TAREFA_DIARIA_MARCA, $hoje, LOCK_EX);
            $r = tarefa_diaria_executar($hoje);
            registrar_log('[web] ' . $r['resumo']);
        } catch (Throwable $e) {
            registrar_log('tarefa diária (web) falhou: ' . $e->getMessage());
        } finally {
            flock($trava, LOCK_UN);
            fclose($trava);
        }
    });
}
