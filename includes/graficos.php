<?php
/**
 * Gráficos em SVG gerados no servidor (sem bibliotecas nem JavaScript; compatíveis com a CSP:
 * só atributos de apresentação e classes do estilo.css, nenhum style inline).
 */

/** Rótulo curto do mês: "2026-11" -> "nov". */
function mes_curto(string $ym): string
{
    $nomes = ['jan', 'fev', 'mar', 'abr', 'mai', 'jun', 'jul', 'ago', 'set', 'out', 'nov', 'dez'];
    return $nomes[(int) substr($ym, 5, 2) - 1] ?? $ym;
}

/** Valor compacto para eixos: 1234567 centavos -> "R$ 12,3 mil". */
function moeda_curta(int $centavos): string
{
    $reais = $centavos / 100;
    $abs = abs($reais);
    if ($abs >= 1000000) {
        return 'R$ ' . number_format($reais / 1000000, 1, ',', '.') . ' mi';
    }
    if ($abs >= 1000) {
        return 'R$ ' . number_format($reais / 1000, 1, ',', '.') . ' mil';
    }
    return 'R$ ' . number_format($reais, 0, ',', '.');
}

/** Passo "redondo" da escala para uma faixa de valores em centavos: 1, 2, 2,5 ou 5 × 10^n reais, com 2 a 5 divisões. */
function escala_passo(int $faixa): int
{
    $faixa = max($faixa, 100);
    $bruto = $faixa / 4;
    $potencia = 10 ** floor(log10($bruto));
    foreach ([1, 2, 2.5, 5, 10] as $m) {
        if ($m * $potencia >= $bruto) {
            return (int) max(100, round($m * $potencia));
        }
    }
    return (int) (10 * $potencia);
}

/**
 * Linha do saldo no fim de cada mês. $pontos = [['mes' => 'AAAA-MM', 'saldo' => centavos], ...].
 * Acessível: role="img" com título e descrição listando os valores.
 */
function grafico_saldo_svg(array $pontos, string $id = 'grafico-saldo'): string
{
    if (count($pontos) < 2) {
        return '';
    }
    $l = 92; $r = 16; $t = 26; $b = 32; $w = 480; $h = 230; // margens (topo e direita com espaço para os valores dos pontos)
    $valores = array_column($pontos, 'saldo');
    // Escala com números redondos (ex.: 0, 50, 100, 150) em vez de "maior valor + 10%", que dava rótulos como R$ 151.
    $passo = escala_passo(max(0, max($valores)) - min(0, min($valores)));
    $max = (int) (ceil(max(0, max($valores)) / $passo) * $passo);
    $min = (int) (floor(min(0, min($valores)) / $passo) * $passo);
    if ($max === $min) {
        $max = $min + $passo;
    }
    $x = fn(int $i): float => $l + $i * ($w - $l - $r) / (count($pontos) - 1);
    $fundo = $h - $b - 18; // faixa livre embaixo para o valor de um ponto no fundo do gráfico
    $y = fn(int $v): float => $t + ($max - $v) * ($fundo - $t) / ($max - $min);
    $f = fn(float $n): string => number_format($n, 1, '.', '');

    $desc = [];
    foreach ($pontos as $p) {
        $desc[] = mes_curto($p['mes']) . ': ' . moeda($p['saldo']);
    }
    $svg = '<svg class="grafico" viewBox="0 0 ' . $w . ' ' . $h . '" role="img" aria-labelledby="' . e($id) . '-t ' . e($id) . '-d" preserveAspectRatio="xMidYMid meet">'
        . '<title id="' . e($id) . '-t">Saldo no fim de cada mês</title>'
        . '<desc id="' . e($id) . '-d">' . e(implode('; ', $desc)) . '</desc>';
    // Linhas de grade nos valores redondos (no máximo 5); a do zero fica tracejada
    $marcas = range($min, $max, $passo);
    while (count($marcas) > 5) {
        $marcas = array_values(array_filter($marcas, fn($v, $i) => $i % 2 === 0 || $v === 0, ARRAY_FILTER_USE_BOTH));
    }
    foreach (array_unique(array_merge($marcas, [0])) as $v) {
        $svg .= '<line class="' . ($v === 0 ? 'grafico-zero' : 'grafico-grade') . '" x1="' . $l . '" x2="' . ($w - $r) . '" y1="' . $f($y($v)) . '" y2="' . $f($y($v)) . '"/>'
            . '<text class="grafico-rotulo" x="' . ($l - 8) . '" y="' . $f($y($v) + 4) . '" text-anchor="end">' . e(moeda_curta($v)) . '</text>';
    }
    // Área e linha
    $linha = [];
    foreach ($pontos as $i => $p) {
        $linha[] = $f($x($i)) . ',' . $f($y($p['saldo']));
    }
    $svg .= '<polygon class="grafico-area" points="' . $f($x(0)) . ',' . $f($y(0)) . ' ' . implode(' ', $linha) . ' ' . $f($x(count($pontos) - 1)) . ',' . $f($y(0)) . '"/>';
    $svg .= '<polyline class="grafico-linha" points="' . implode(' ', $linha) . '"/>';
    $ultimo = count($pontos) - 1;
    foreach ($pontos as $i => $p) {
        $cy = $y($p['saldo']);
        // Valor escrito junto ao ponto. Fica embaixo quando a linha sobe logo depois, ou desce até o último ponto (o espaço
        // de cima está ocupado por ela), ou quando o ponto encosta no topo; fica em cima se embaixo encostaria no eixo dos meses.
        $sobe_depois = $i < $ultimo && $pontos[$i + 1]['saldo'] > $p['saldo'];
        $desceu_ate = $i === $ultimo && $pontos[$i - 1]['saldo'] > $p['saldo'];
        $embaixo = ($sobe_depois || $desceu_ate || $cy - 12 < 12) && $cy + 20 <= $h - $b + 2;
        $ty = $embaixo ? $cy + 20 : $cy - 9;
        // Primeiro valor alinhado à direita do ponto (não cobre o eixo), último à esquerda (não sai do quadro)
        [$ancora, $tx] = $i === 0 ? ['start', $x($i) - 3] : ($i === $ultimo ? ['end', $x($i) + 3] : ['middle', $x($i)]);
        $svg .= '<circle class="grafico-ponto' . ($p['saldo'] < 0 ? ' negativo' : '') . '" cx="' . $f($x($i)) . '" cy="' . $f($cy) . '" r="4"/>'
            . '<text class="grafico-valor' . ($p['saldo'] < 0 ? ' negativo' : '') . '" x="' . $f($tx) . '" y="' . $f($ty) . '" text-anchor="' . $ancora . '">' . e(moeda_curta($p['saldo'])) . '</text>'
            . '<text class="grafico-rotulo" x="' . $f($x($i)) . '" y="' . ($h - 8) . '" text-anchor="' . ($i === 0 ? 'start' : ($i === $ultimo ? 'end' : 'middle')) . '">' . e(mes_curto($p['mes']) . ($i === $ultimo && $ultimo < 4 ? ' (hoje)' : '')) . '</text>';
    }
    return $svg . '</svg>';
}
