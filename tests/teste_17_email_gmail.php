<?php
// SMTP: preset do Gmail (SMTP_PROVEDOR=gmail) e remetente efetivo. Não conecta em servidor nenhum.

// config() guarda os valores em cache estático; os testes usam smtp_parametros_de() com um leitor injetado.
$ler = fn(array $cfg) => fn(string $k) => $cfg[$k] ?? '';

$base = ['MAIL_MODO' => 'smtp', 'MAIL_DE' => 'nao-responda@somalto.local', 'SMTP_HOST' => 'smtp.exemplo.com', 'SMTP_PORTA' => '465',
         'SMTP_SEGURANCA' => 'ssl', 'SMTP_USUARIO' => 'conta@gmail.com', 'SMTP_SENHA' => 'abcd efgh ijkl mnop'];

$g = smtp_parametros_de($ler($base + ['SMTP_PROVEDOR' => 'gmail']));
verificar($g['host'] === 'smtp.gmail.com' && $g['porta'] === 587 && $g['seguranca'] === 'tls', 'gmail: host, porta e STARTTLS automáticos');
igual('abcdefghijklmnop', $g['senha'], 'gmail: espaços da senha de app removidos');
igual('conta@gmail.com', $g['de'], 'gmail: remetente é a própria conta');
$g2 = smtp_parametros_de($ler($base + ['SMTP_PROVEDOR' => ' Gmail ']));
igual('smtp.gmail.com', $g2['host'], 'gmail: valor aceita maiúsculas e espaços');

$p = smtp_parametros_de($ler($base + ['SMTP_PROVEDOR' => '']));
verificar($p['host'] === 'smtp.exemplo.com' && $p['porta'] === 465 && $p['seguranca'] === 'ssl' && $p['senha'] === 'abcd efgh ijkl mnop' && $p['de'] === 'nao-responda@somalto.local',
    'servidor próprio: campos usados como configurados');
try {
    smtp_parametros_de($ler($base + ['SMTP_PROVEDOR' => 'hotmail']));
    verificar(false, 'provedor desconhecido é recusado');
} catch (RuntimeException $e) {
    verificar(str_contains($e->getMessage(), 'SMTP_PROVEDOR desconhecido'), 'provedor desconhecido é recusado');
}
