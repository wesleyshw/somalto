<?php
/** Meus acessos (LGPD): os últimos 100 eventos registrados na conta. */
require __DIR__ . '/../includes/bootstrap.php';
$usuario = exigir_login();

const ACESSOS_LIMITE = 100;
const ACESSOS_POR_PAGINA = 20;

/** Texto amigável para a ação registrada na auditoria. */
function acesso_rotulo(string $acao): string
{
    $mapa = [
        'cadastro' => 'Conta criada',
        'login' => 'Entrada na conta',
        'login_falhou' => 'Tentativa de entrada com senha errada',
        'login_bloqueado' => 'Entrada bloqueada por excesso de tentativas',
        'logout' => 'Saída da conta',
        'senha_alterada' => 'Senha alterada',
        'senha_redefinida' => 'Senha redefinida pelo link de e-mail',
        'senha_conferencia_falhou' => 'Confirmação de senha falhou',
        'csrf_recusado' => 'Formulário expirado recusado',
        'nome_alterado' => 'Nome alterado',
        'lembrete_email' => 'Preferência de lembretes alterada',
        'lembrete_enviado' => 'Lembrete de vencimentos enviado por e-mail',
        'confirmacao_enviada' => 'Link de confirmação de e-mail enviado',
        'confirmacao_falhou' => 'Falha ao enviar confirmação de e-mail',
        'email_confirmado' => 'E-mail confirmado',
        'redefinicao_solicitada' => 'Pedido de redefinição de senha',
        'redefinicao_falhou' => 'Falha ao enviar redefinição de senha',
        'redefinicao_bloqueada' => 'Pedido de redefinição bloqueado',
        'dados_exportados' => 'Dados exportados',
        'conta_encerrada' => 'Conta encerrada',
        'onboarding_concluido' => 'Configuração inicial concluída',
        'divida_criada' => 'Despesa cadastrada',
        'divida_editada' => 'Despesa editada',
        'divida_cancelada' => 'Despesa cancelada',
        'recorrencia_encerrada' => 'Recorrência encerrada',
        'pagamento' => 'Pagamento registrado',
        'estorno' => 'Estorno registrado',
        'importacao_extrato' => 'Extrato do banco importado',
        'fonte_criada' => 'Fonte de renda cadastrada',
        'meta_criada' => 'Meta de economia criada',
        'meta_editada' => 'Meta de economia editada',
        'meta_guardar' => 'Dinheiro guardado numa meta',
        'meta_retirar' => 'Dinheiro retirado de uma meta',
        'meta_concluida' => 'Meta de economia concluída',
        'meta_cancelada' => 'Meta de economia cancelada',
        'fonte_editada' => 'Fonte de renda editada',
        'fonte_inativada' => 'Fonte de renda inativada',
        'fonte_reativada' => 'Fonte de renda reativada',
        'recebimento_confirmado' => 'Recebimento confirmado',
        'previsto_cancelado' => 'Recebimento previsto cancelado',
        'login_suspenso' => 'Tentativa de entrada com a conta suspensa',
        'admin_conta_suspensa' => 'Conta suspensa pelo administrador',
        'admin_conta_reativada' => 'Conta reativada pelo administrador',
        'admin_email_alterado' => 'E-mail alterado pelo administrador (a seu pedido)',
        'admin_email_troca_pedida' => 'Pedido de troca de e-mail registrado pelo administrador',
        'admin_email_troca_cancelada' => 'Troca de e-mail cancelada pelo administrador',
        'email_troca_cancelada' => 'Troca de e-mail cancelada pelo link enviado ao seu e-mail',
        'email_troca_aplicada' => 'Troca de e-mail aplicada (após a carência)',
        'email_troca_descartada' => 'Troca de e-mail descartada (endereço já em uso)',
        'admin_conta_encerrada' => 'Conta encerrada pelo administrador',
        'admin_desbloqueio' => 'Bloqueio de tentativas removido pelo administrador',
        'admin_confirmacao_reenviada' => 'Link de confirmação reenviado pelo administrador',
    ];
    return $mapa[$acao] ?? ucfirst(str_replace('_', ' ', $acao));
}

/** "Chrome no Windows", "Safari no iPhone"... a partir do User-Agent. */
function navegador_resumido(?string $ua): string
{
    $ua = (string) $ua;
    if ($ua === '') {
        return 'Desconhecido';
    }
    if ($ua === 'cli') {
        return 'Sistema (tarefa automática)';
    }
    $navegadores = [
        'Edg/' => 'Edge', 'OPR/' => 'Opera', 'SamsungBrowser' => 'Samsung Internet', 'Firefox/' => 'Firefox',
        'FxiOS' => 'Firefox', 'CriOS' => 'Chrome', 'Chrome/' => 'Chrome', 'Safari/' => 'Safari', 'curl/' => 'curl',
    ];
    $nav = 'Outro navegador';
    foreach ($navegadores as $marca => $nome) {
        if (stripos($ua, $marca) !== false) {
            $nav = $nome;
            break;
        }
    }
    $sistemas = [
        'Android' => 'Android', 'iPhone' => 'iPhone', 'iPad' => 'iPad', 'Windows' => 'Windows',
        'Mac OS X' => 'macOS', 'CrOS' => 'ChromeOS', 'Linux' => 'Linux',
    ];
    foreach ($sistemas as $marca => $nome) {
        if (stripos($ua, $marca) !== false) {
            return $nav . ' no ' . $nome;
        }
    }
    return $nav;
}

$total = min(ACESSOS_LIMITE, (int) db_valor('SELECT COUNT(*) FROM auditoria WHERE usuario_id = ?', [uid()]));
$paginas = max(1, (int) ceil($total / ACESSOS_POR_PAGINA));
$pagina = min(max(1, id_param('pagina')), $paginas);
$deslocamento = ($pagina - 1) * ACESSOS_POR_PAGINA;
$quantos = min(ACESSOS_POR_PAGINA, ACESSOS_LIMITE - $deslocamento);

$eventos = db_linhas(
    'SELECT acao, ip, user_agent, criado_em FROM auditoria WHERE usuario_id = ? ORDER BY id DESC LIMIT ? OFFSET ?',
    [uid(), $quantos, $deslocamento]
);

$titulo = 'Meus acessos';
$ativo = 'perfil';
require __DIR__ . '/../templates/cabecalho.php';
?>
<div class="pagina-titulo"><h1>Meus acessos</h1> <div class="acoes"><a class="botao botao-secundario" href="perfil.php">Voltar ao perfil</a></div></div>
<p>Os últimos <?= ACESSOS_LIMITE ?> eventos registrados na sua conta: entradas, saídas e ações importantes. Se algo parecer estranho, troque sua senha no perfil.</p>

<?php if (!$eventos): ?>
  <section class="cartao vazio"><p>Nenhum evento registrado ainda.</p></section>
<?php else: ?>
  <div class="tabela-wrap">
    <table class="tabela">
      <thead><tr><th scope="col">Data e hora</th><th scope="col">Ação</th><th scope="col">IP</th><th scope="col">Navegador</th></tr></thead>
      <tbody>
      <?php foreach ($eventos as $ev): ?>
        <tr>
          <td data-rotulo="Data e hora"><?= e(data_hora_br($ev['criado_em'])) ?></td>
          <td data-rotulo="Ação"><?= e(acesso_rotulo($ev['acao'])) ?></td>
          <td data-rotulo="IP"><?= e($ev['ip'] === 'cli' ? '—' : (string) $ev['ip']) ?></td>
          <td data-rotulo="Navegador"><?= e(navegador_resumido($ev['user_agent'])) ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <?php if ($paginas > 1): ?>
    <nav class="paginacao" aria-label="Páginas">
      <?php if ($pagina > 1): ?><a class="botao botao-pequeno" href="meus_acessos.php?pagina=<?= $pagina - 1 ?>" rel="prev">Anterior</a><?php endif; ?>
      <span>Página <?= $pagina ?> de <?= $paginas ?></span>
      <?php if ($pagina < $paginas): ?><a class="botao botao-pequeno" href="meus_acessos.php?pagina=<?= $pagina + 1 ?>" rel="next">Próxima</a><?php endif; ?>
    </nav>
  <?php endif; ?>
<?php endif; ?>
<?php require __DIR__ . '/../templates/rodape.php'; ?>
