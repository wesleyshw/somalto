<?php
// Regressões da auditoria de segurança run-3.

/** Mede o tempo (ms) de $f, devolvendo [ms, exceção ou null]. */
function run3_medir(callable $f): array
{
    $t = microtime(true);
    $erro = null;
    try {
        $f();
    } catch (Throwable $e) {
        $erro = $e;
    }
    return [(microtime(true) - $t) * 1000, $erro];
}

/** PDF mínimo com uma fonte cujo ToUnicode é $cmap (sem compressão). */
function run3_pdf_cmap(string $cmap): string
{
    $objs = [
        1 => '<</Type /Catalog /Pages 2 0 R>>',
        2 => '<</Type /Pages /Kids [3 0 R] /Count 1>>',
        3 => '<</Type /Page /Parent 2 0 R /Resources <</Font <</F1 5 0 R>>>> /Contents 4 0 R>>',
        4 => "<</Length 32>>\nstream\nBT /F1 12 Tf 10 700 Td (A) Tj ET\nendstream",
        5 => '<</Type /Font /ToUnicode 6 0 R>>',
        6 => '<</Length ' . strlen($cmap) . ">>\nstream\n" . $cmap . "\nendstream",
    ];
    $pdf = "%PDF-1.4\n";
    foreach ($objs as $n => $o) {
        $pdf .= "$n 0 obj\n$o\nendobj\n";
    }
    return $pdf . "trailer\n<</Root 1 0 R>>\n%%EOF\n";
}

// --- Médio: pdf_cmap com código hex largo (float em hexdec) entrava em laço sem fim
[$ms, $e] = run3_medir(fn() => pdf_cmap("1 beginbfrange\n<FFFFFFFFFFFFFFFFFFFF><FFFFFFFFFFFFFFFFFFFF><0041>\nendbfrange\n"));
verificar($e instanceof DomainException && $ms < 500, 'run3 cmap recusa código de origem com mais de 4 dígitos hex');
[$ms, $e] = run3_medir(fn() => importacao_ler(run3_pdf_cmap("1 beginbfrange\n<FFFFFFFFFFFFFFFFFFFF><FFFFFFFFFFFFFFFFFFFF><0041>\nendbfrange\n")));
verificar($e instanceof DomainException && $ms < 500, 'run3 PDF de 500 bytes com cmap malicioso falha rápido');
espera_erro(fn() => pdf_cmap("1 beginbfchar\n<0102030405><0041>\nendbfchar\n"), 'fonte inválida', 'run3 bfchar com código largo é recusado');

// --- Médio: cmap com muitas faixas (custo linear sem teto) agora tem orçamento por documento
$faixas = "128 beginbfrange\n" . str_repeat("<0000><FFFF><0041>\n", 128) . "endbfrange\n";
[$ms, $e] = run3_medir(fn() => pdf_cmap($faixas));
verificar($e instanceof DomainException && $ms < 500, 'run3 cmap com 128 faixas cheias estoura o orçamento rápido');
$orc = PDF_MAX_CODIGOS;
pdf_cmap("1 beginbfrange\n<0000><7FFF><0041>\nendbfrange\n", $orc);
espera_erro(fn() => pdf_cmap("1 beginbfrange\n<0000><8000><0041>\nendbfrange\n", $orc), 'fonte grande demais', 'run3 orçamento de códigos é somado entre fontes');
espera_erro(fn() => pdf_cmap(str_repeat(' ', PDF_MAX_CMAP + 1)), 'fonte grande demais', 'run3 cmap acima do teto de bytes é recusado');
$ok = pdf_cmap("begincodespacerange <0000> <FFFF> endcodespacerange\n2 beginbfchar\n<0003><0020>\n<0024><0041>\nendbfchar\n1 beginbfrange\n<0044><0046><0061>\nendbfrange\n");
verificar($ok['bytes'] === 2 && $ok['mapa'][0x24] === 'A' && $ok['mapa'][0x46] === 'c', 'run3 cmap normal continua sendo lido');

// --- Médio: pdf_objetos era quadrático com muitos cabeçalhos sem endobj
$lixo = "%PDF-1.4\n" . str_repeat("1 0 obj\n", 40000);
[$ms, $e] = run3_medir(fn() => pdf_objetos($lixo));
verificar($e instanceof DomainException && $ms < 1000, 'run3 cabeçalhos sem endobj não travam a CPU');
$sem_fim = "%PDF-1.4\n1 0 obj\n<</A 1>>\n" . str_repeat('x', 300000);
[$ms, $e] = run3_medir(fn() => pdf_objetos($sem_fim . str_repeat(" 2 0 obj ", 4000)));
verificar($ms < 1000, 'run3 objeto sem endobj seguido de muitos cabeçalhos é linear');
$objs = pdf_objetos("%PDF-1.4\n1 0 obj\n<</Type /Catalog>>\nendobj\n12 0 obj\n(sendobj endobjeto)\nendobj\n");
verificar(count($objs) === 2 && str_contains($objs[12], 'sendobj endobjeto'), 'run3 endobj só conta como palavra inteira');

// --- Baixo: pdf_paginas quadrático com /Kids enorme; ordem das páginas preservada
$kids = implode(' ', array_map(fn($i) => ($i + 10) . ' 0 R', range(0, 4000)));
$objs_k = [1 => '<</Type /Catalog /Pages 2 0 R>>', 2 => "<</Type /Pages /Kids [$kids]>>"];
[$ms, $e] = run3_medir(fn() => pdf_paginas($objs_k));
verificar($e instanceof DomainException && $ms < 500, 'run3 /Kids enorme falha rápido');
$repetidos = [1 => '<</Type /Catalog /Pages 2 0 R>>', 2 => '<</Type /Pages /Kids [' . str_repeat('2 0 R ', 30000) . ']>>'];
[$ms, $e] = run3_medir(fn() => pdf_paginas($repetidos));
verificar($e instanceof DomainException && $ms < 500, 'run3 /Kids com referências repetidas não explode');
$arvore = [
    1 => '<</Type /Catalog /Pages 2 0 R>>', 2 => '<</Type /Pages /Kids [3 0 R 6 0 R]>>',
    3 => '<</Type /Pages /Kids [4 0 R 5 0 R]>>', 4 => '<</Type /Page>>', 5 => '<</Type /Page>>', 6 => '<</Type /Page>>',
];
igual([4, 5, 6], pdf_paginas($arvore), 'run3 páginas continuam na ordem do documento');

// --- Baixo: renomear categorias no encerramento colidia com nomes "Categoria N" do próprio usuário
$id = novo_usuario('run3cat', 1000);
$c1 = categoria_criar('Temporária A');
$c2 = categoria_criar('Categoria ' . $c1);         // nome final de $c1
db_alterar('UPDATE categorias SET nome = ? WHERE id = ?', ['Categoria ' . $c2, $c1]); // e $c1 com o nome final de $c2
verificar(conta_anonimizar($id), 'run3 encerramento com nomes "Categoria N" trocados não aborta');
igual(['Categoria ' . $c1, 'Categoria ' . $c2], array_column(db_linhas('SELECT nome FROM categorias WHERE id IN (?, ?) ORDER BY id', [$c1, $c2]), 'nome'), 'run3 categorias anonimizadas com o nome final');

// --- Baixo: tombstone por id anonimizava conta nova com id reutilizado
$arq = tempnam(sys_get_temp_dir(), 'enc');
$alvo = novo_usuario('run3tomb', 0);
conta_anonimizar($alvo);
encerramento_registrar($alvo, $arq);
$reg = encerramentos_registrados($arq);
$criado = db_valor('SELECT criado_em FROM usuarios WHERE id = ?', [$alvo]);
verificar(count($reg) === 1 && $reg[0]['id'] === $alvo && $reg[0]['criado'] === $criado, 'run3 tombstone guarda a data de criação da conta');
$restaurada = ['status' => 'ativo', 'email' => 'volta@teste.local', 'criado_em' => $criado];
verificar(encerramento_deve_reaplicar($reg[0], $restaurada), 'run3 mesma conta restaurada é reanonimizada');
$outra = ['status' => 'ativo', 'email' => 'nova@teste.local', 'criado_em' => date('Y-m-d H:i:s', strtotime('+1 day'))];
verificar(!encerramento_deve_reaplicar($reg[0], $outra), 'run3 id reutilizado por outra conta NÃO é anonimizado');
verificar(!encerramento_deve_reaplicar($reg[0], null), 'run3 id inexistente é ignorado');
file_put_contents($arq, "77;2026-01-10T12:00:00-03:00\n");
$legado = encerramentos_registrados($arq)[0];
verificar($legado['criado'] === null && encerramento_deve_reaplicar($legado, ['status' => 'ativo', 'email' => 'a@b.c', 'criado_em' => '2025-05-01 00:00:00']), 'run3 registro antigo: conta criada antes do encerramento é reanonimizada');
verificar(!encerramento_deve_reaplicar($legado, ['status' => 'ativo', 'email' => 'a@b.c', 'criado_em' => '2026-02-01 00:00:00']), 'run3 registro antigo: conta criada depois do encerramento é preservada');
unlink($arq);

// --- Baixo: restauração como root seguia symlink em storage/logs
$fonte_reaplicar = file_get_contents(__DIR__ . '/../scripts/reaplicar_encerramentos.php');
verificar(str_contains($fonte_reaplicar, 'posix_geteuid() === 0') && str_contains($fonte_reaplicar, 'exit($falhas > 0 ? 1 : 0)'), 'run3 reaplicar recusa root e sinaliza falha no código de saída');
$fonte_restaurar = file_get_contents(__DIR__ . '/../scripts/restaurar_backup.sh');
verificar(str_contains($fonte_restaurar, 'runuser -u "$DONO_STORAGE"') && str_contains($fonte_restaurar, '|| falha "a reanonimização'), 'run3 restauro roda a reaplicação como dono de storage/ e trata falha como erro');
$log = __DIR__ . '/../storage/logs/app-' . date('Y-m') . '.log';
if (!file_exists($log) || is_link($log)) {
    $destino = tempnam(sys_get_temp_dir(), 'alvo');
    $criou = !file_exists($log) && @symlink($destino, $log);
    if ($criou) {
        registrar_log('não deve aparecer');
        verificar(filesize($destino) === 0, 'run3 registrar_log não escreve por link simbólico');
        unlink($log);
    }
    @unlink($destino);
} else {
    verificar(str_contains(file_get_contents(__DIR__ . '/../includes/helpers.php'), 'if (is_link($arquivo))'), 'run3 registrar_log não escreve por link simbólico');
}
