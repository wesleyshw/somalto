<?php
/**
 * Exportação de dados (LGPD, Art. 18, II e V): CSVs gravados em fluxo, linha a linha, num arquivo
 * temporário. A memória usada não cresce com o tamanho da conta.
 */

/** Neutraliza injeção de fórmula ao abrir o CSV numa planilha (=, +, -, @, tab, CR). */
function csv_celula($valor): string
{
    if ($valor === null) {
        return '';
    }
    $texto = (string) $valor;
    if ($texto !== '' && !is_numeric($texto) && strpbrk($texto[0], "=+-@\t\r") !== false) {
        return "'" . $texto;
    }
    return $texto;
}

/**
 * Grava em $arquivo o CSV (UTF-8 com BOM, separador ;) do resultado de $sql, lendo uma linha por vez.
 * Devolve quantas linhas foram gravadas.
 */
function exportar_csv_arquivo(string $arquivo, string $sql, array $params, array $colunas): int
{
    $h = fopen($arquivo, 'wb');
    if ($h === false) {
        throw new RuntimeException('Não foi possível criar o arquivo temporário da exportação.');
    }
    try {
        fwrite($h, "\xEF\xBB\xBF");
        fputcsv($h, $colunas, ';', '"', '');
        return db_percorrer($sql, $params, function (array $linha) use ($h, $colunas) {
            $saida = [];
            foreach ($colunas as $c) {
                $saida[] = csv_celula($linha[$c] ?? null);
            }
            fputcsv($h, $saida, ';', '"', '');
        });
    } finally {
        fclose($h);
    }
}

/**
 * Pasta para arquivos temporários da exportação: storage/tmp (0700), dentro do projeto. Funciona em
 * hospedagem com open_basedir restrito, onde o /tmp do sistema pode não estar acessível.
 */
function pasta_temporaria(): string
{
    $dir = __DIR__ . '/../storage/tmp';
    if (!is_dir($dir) && !@mkdir($dir, 0700, true) && !is_dir($dir)) {
        // Sem recurso ao /tmp do sistema (compartilhado em hospedagem): melhor falhar a exportação.
        throw new RuntimeException('Pasta temporária indisponível (storage/tmp).');
    }
    return $dir;
}
