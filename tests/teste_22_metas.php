<?php
// Metas de economia: criar, guardar (só o saldo livre), retirar, concluir/cancelar, isolamento, alertas e LGPD.

igual(5, meta_meses_restantes('2027-03-31', '2026-11-30'), 'metas: nov→mar são 5 meses contando o atual');
igual(1, meta_meses_restantes('2026-11-30', '2026-11-30'), 'metas: prazo no próprio mês = 1');

$dono = novo_usuario('metas', 100000); // saldo R$ 1.000,00
espera_erro(fn() => meta_criar('x', '100', ''), 'nome da meta', 'metas: nome curto recusado');
espera_erro(fn() => meta_criar('Viagem', '0', ''), 'quanto quer juntar', 'metas: valor zero recusado');
espera_erro(fn() => meta_criar('Viagem', '100', '2020-01-01'), 'passado', 'metas: data no passado recusada');
espera_erro(fn() => meta_criar('Viagem', '100', '31/02/2027'), 'data válida', 'metas: data inválida recusada');

$fim = date('Y-m-t', strtotime(date('Y-m-01') . ' +3 month')); // 4 meses contando este
$viagem = meta_criar('Viagem', '2.000,00', $fim);
$m = meta_obter($viagem);
verificar($m['alvo'] === 200000 && $m['guardado'] === 0 && $m['meses'] === 4 && $m['por_mes'] === 50000,
    'metas: criada com sugestão de R$ 500/mês (R$ 2.000 em 4 meses)');

igual(60000, meta_guardar($viagem, '600'), 'metas: guardar devolve o valor');
igual(60000, metas_reservado(), 'metas: valor guardado fica reservado');
igual(100000, saldo_atual(), 'metas: guardar não muda o saldo');
$m = meta_obter($viagem);
verificar($m['guardado'] === 60000 && $m['pct'] === 30 && $m['por_mes'] === 35000, 'metas: progresso e nova sugestão por mês');

$reserva = meta_criar('Reserva', '5000', '');
espera_erro(fn() => meta_guardar($reserva, '400,01'), 'Saldo livre insuficiente', 'metas: não guarda mais que o saldo livre (R$ 400)');
meta_guardar($reserva, '400');
igual(0, saldo_atual() - metas_reservado(), 'metas: todo o saldo livre reservado');
igual(null, meta_obter($reserva)['por_mes'], 'metas: sem data não há sugestão por mês');

espera_erro(fn() => meta_retirar($viagem, '600,01'), 'só tem', 'metas: não retira mais do que tem');
meta_retirar($viagem, '100');
igual(50000, meta_obter($viagem)['guardado'], 'metas: retirar diminui o guardado');
igual(90000, metas_reservado(), 'metas: retirar libera a reserva');

meta_editar($viagem, 'Viagem de férias', '500', '');
$m = meta_obter($viagem);
verificar($m['nome'] === 'Viagem de férias' && $m['alcancada'] && $m['pct'] === 100 && $m['data_alvo'] === null, 'metas: editar valor e tirar a data');
$al = alertas_usuario($dono);
verificar((bool) array_filter($al, fn($a) => str_starts_with($a['mensagem'], 'Meta alcançada: Viagem de férias')), 'metas: alerta de meta alcançada');

meta_encerrar($viagem, true);
igual('concluida', meta_obter($viagem)['status'], 'metas: concluída');
igual(40000, metas_reservado(), 'metas: concluir libera a reserva da meta');
espera_erro(fn() => meta_guardar($viagem, '1'), 'encerrada', 'metas: meta encerrada não recebe mais');
espera_erro(fn() => meta_encerrar($viagem, false), 'encerrada', 'metas: não encerra duas vezes');
igual(2, count(meta_historico($viagem)), 'metas: histórico mantido (guardar + retirar)');
igual(1, count(metas_listar('ativa')), 'metas: lista só as ativas');
igual(2, count(metas_listar(null)), 'metas: lista todas');

// Saldo menor que o reservado (dinheiro usado em outra coisa): aviso no painel
db_alterar('UPDATE usuarios SET saldo = 100.00 WHERE id = ?', [$dono]);
$al = alertas_usuario($dono);
verificar((bool) array_filter($al, fn($a) => str_contains($a['mensagem'], 'abaixo do que você reservou')), 'metas: aviso de saldo abaixo do reservado');
db_alterar('UPDATE usuarios SET saldo = 1000.00 WHERE id = ?', [$dono]);

// Isolamento entre usuários (RNF05)
novo_usuario('metas-intruso', 500000);
igual(null, meta_obter($reserva), 'metas: outro usuário não vê a meta');
espera_erro(fn() => meta_guardar($reserva, '10'), 'não encontrada', 'metas: outro usuário não guarda na meta');
espera_erro(fn() => meta_retirar($reserva, '10'), 'não encontrada', 'metas: outro usuário não retira da meta');
espera_erro(fn() => meta_encerrar($reserva, false), 'não encontrada', 'metas: outro usuário não cancela a meta');
igual(0, metas_reservado(), 'metas: reserva é por usuário');
$_SESSION = [];
logar_como($dono);
igual(40000, metas_reservado(), 'metas: reserva do dono intacta');

// LGPD: exportação inclui as metas e o encerramento anonimiza o nome
$exp = file_get_contents(__DIR__ . '/../public/exportar_dados.php');
verificar(str_contains($exp, "'metas' =>") && str_contains($exp, "'metas_movimentos' =>"), 'metas: exportação inclui metas e histórico');
conta_anonimizar($dono);
igual(0, (int) db_valor("SELECT COUNT(*) FROM metas WHERE usuario_id = ? AND nome <> 'Meta'", [$dono]), 'metas: encerramento anonimiza os nomes');

// Demonstração traz uma meta com R$ 800 guardados
$_SESSION = [];
db_alterar('UPDATE limites SET contagem = 0, bloqueado_ate = NULL');
$demo = demo_criar();
logar_como($demo);
$dm = metas_listar('ativa');
verificar(count($dm) === 1 && $dm[0]['guardado'] === 80000 && $dm[0]['por_mes'] !== null, 'metas: demonstração com meta em andamento');
verificar(saldo_atual() >= metas_reservado(), 'metas: na demonstração o saldo cobre a reserva');
