<?php
// RNF02: nenhuma instrução DELETE no código e trigger bloqueando DELETE no banco
$codigo = '';
foreach (array_merge(glob(__DIR__ . '/../includes/*.php'), glob(__DIR__ . '/../public/*.php'), glob(__DIR__ . '/../scripts/*.php')) as $arq) {
    $codigo .= file_get_contents($arq);
}
verificar(!preg_match('/\bDELETE\s+FROM\b/i', $codigo), 'nenhum DELETE FROM no código');
verificar(!preg_match('/\bTRUNCATE\b/i', $codigo), 'nenhum TRUNCATE no código');
verificar(!preg_match('/^\s*(final\s+|abstract\s+)?class\s+\w+/mi', $codigo), 'nenhuma classe própria (procedural)');
novo_usuario('trigger', 1000);
$alvo = (int) db_valor('SELECT MAX(id) FROM movimentacoes');
$bloqueou = false;
try {
    db_executar('DELETE FROM movimentacoes WHERE id = ?', [$alvo]);
} catch (mysqli_sql_exception $e) {
    $bloqueou = str_contains($e->getMessage(), 'RNF02');
}
verificar($bloqueou, 'trigger impede DELETE em movimentacoes');

// Login: bloqueio após 5 falhas, mensagem genérica
cadastrar_usuario('Login Teste', 'login-teste@teste.local', 'Cofre2026segura');
$_SERVER['REMOTE_ADDR'] = '203.0.113.9';
igual('E-mail ou senha incorretos.', fazer_login('naoexiste@teste.local', 'qualquer1'), 'mensagem genérica para e-mail inexistente');
for ($i = 0; $i < 5; $i++) {
    fazer_login('login-teste@teste.local', 'errada123');
}
verificar(str_contains((string) fazer_login('login-teste@teste.local', 'Cofre2026segura'), 'Muitas tentativas'), 'bloqueio após 5 falhas mesmo com senha certa');
igual(null, validar_nova_senha('Boa senha 2026'), 'senha forte aceita');
verificar(validar_nova_senha('curta1') !== null, 'senha curta recusada');
verificar(validar_nova_senha('somenteletras') !== null, 'senha sem número recusada');
