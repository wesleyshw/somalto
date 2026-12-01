<?php
/**
 * Gera os ícones PNG/ICO do Somalto a partir do desenho de public/assets/img/favicon.svg (viewBox 48).
 * Uso: /opt/lampp/bin/php scripts/gerar_icones.php
 * Requer a extensão GD. Antialiasing: desenha em 4x e reduz com imagecopyresampled.
 *
 * Saídas:
 *   public/assets/img/icone-192.png   (PWA)
 *   public/assets/img/icone-512.png   (PWA)
 *   public/assets/img/icone-180.png   (apple-touch-icon: quadrado opaco, o iOS arredonda sozinho)
 *   public/favicon.ico                (PNGs 16, 32 e 48 embutidos)
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
if (!function_exists('imagecreatetruecolor')) {
    fwrite(STDERR, "Extensão GD não disponível.\n");
    exit(1);
}

const SUPERAMOSTRAGEM = 4;

/** Converte "#RRGGBB" em cor alocada na imagem. */
function cor_hex($img, string $hex): int
{
    $hex = ltrim($hex, '#');
    return imagecolorallocatealpha($img, hexdec(substr($hex, 0, 2)), hexdec(substr($hex, 2, 2)), hexdec(substr($hex, 4, 2)), 0);
}

/** Retângulo arredondado preenchido (coordenadas em pixels, raio em pixels). */
function retangulo_arredondado($img, float $x, float $y, float $w, float $h, float $r, int $cor): void
{
    $x1 = (int) round($x);
    $y1 = (int) round($y);
    $x2 = (int) round($x + $w) - 1;
    $y2 = (int) round($y + $h) - 1;
    $r = (int) round(min($r, ($x2 - $x1 + 1) / 2, ($y2 - $y1 + 1) / 2));
    if ($r <= 0) {
        imagefilledrectangle($img, $x1, $y1, $x2, $y2, $cor);
        return;
    }
    imagefilledrectangle($img, $x1 + $r, $y1, $x2 - $r, $y2, $cor);
    imagefilledrectangle($img, $x1, $y1 + $r, $x2, $y2 - $r, $cor);
    $d = 2 * $r;
    imagefilledellipse($img, $x1 + $r, $y1 + $r, $d, $d, $cor);
    imagefilledellipse($img, $x2 - $r + 1, $y1 + $r, $d, $d, $cor);
    imagefilledellipse($img, $x1 + $r, $y2 - $r + 1, $d, $d, $cor);
    imagefilledellipse($img, $x2 - $r + 1, $y2 - $r + 1, $d, $d, $cor);
}

/**
 * Desenha o ícone em $tamanho px.
 * $arredondado=false gera o fundo quadrado opaco (apple-touch-icon).
 */
function desenhar_icone(int $tamanho, bool $arredondado = true)
{
    $grande = $tamanho * SUPERAMOSTRAGEM;
    $k = $grande / 48; // escala do viewBox 48

    $img = imagecreatetruecolor($grande, $grande);
    imagealphablending($img, false);
    imagesavealpha($img, true);
    imagefill($img, 0, 0, imagecolorallocatealpha($img, 0, 0, 0, 127));
    imagealphablending($img, true);

    $verde = cor_hex($img, '#0F7B5F');
    $branco = cor_hex($img, '#FFFFFF');
    $ambar = cor_hex($img, '#D99A00');

    // Fundo: <rect width="48" height="48" rx="12">
    retangulo_arredondado($img, 0, 0, 48 * $k, 48 * $k, $arredondado ? 12 * $k : 0, $verde);
    // Barras: <rect x y width height rx="2">
    foreach ([[11, 26, 7, 11], [20.5, 19, 7, 18], [30, 11, 7, 26]] as [$x, $y, $w, $h]) {
        retangulo_arredondado($img, $x * $k, $y * $k, $w * $k, $h * $k, 2 * $k, $branco);
    }
    // Base: <rect x="8" y="38.5" width="32" height="3" rx="1.5">
    retangulo_arredondado($img, 8 * $k, 38.5 * $k, 32 * $k, 3 * $k, 1.5 * $k, $ambar);

    $final = imagecreatetruecolor($tamanho, $tamanho);
    imagealphablending($final, false);
    imagesavealpha($final, true);
    imagefill($final, 0, 0, imagecolorallocatealpha($final, 0, 0, 0, 127));
    imagecopyresampled($final, $img, 0, 0, 0, 0, $tamanho, $tamanho, $grande, $grande);
    imagedestroy($img);
    return $final;
}

function png_bytes($img): string
{
    ob_start();
    imagepng($img, null, 9);
    return (string) ob_get_clean();
}

function salvar(string $caminho, string $dados): void
{
    if (file_put_contents($caminho, $dados) === false) {
        fwrite(STDERR, "Falha ao gravar $caminho\n");
        exit(1);
    }
    echo str_pad(basename($caminho), 18) . ' ' . strlen($dados) . " bytes\n";
}

/** Monta um .ico com PNGs embutidos (suportado desde o Windows Vista e por todos os navegadores). */
function montar_ico(array $pngs): string
{
    $n = count($pngs);
    $cabecalho = pack('vvv', 0, 1, $n);
    $diretorio = '';
    $dados = '';
    $offset = 6 + 16 * $n;
    foreach ($pngs as $tamanho => $png) {
        $lado = $tamanho >= 256 ? 0 : $tamanho;
        $diretorio .= pack('CCCCvvVV', $lado, $lado, 0, 0, 1, 32, strlen($png), $offset);
        $dados .= $png;
        $offset += strlen($png);
    }
    return $cabecalho . $diretorio . $dados;
}

$raiz = dirname(__DIR__);
$dir_img = $raiz . '/public/assets/img';

foreach ([192, 512] as $t) {
    $img = desenhar_icone($t);
    salvar("$dir_img/icone-$t.png", png_bytes($img));
    imagedestroy($img);
}

$img = desenhar_icone(180, false);
salvar("$dir_img/icone-180.png", png_bytes($img));
imagedestroy($img);

$pngs = [];
foreach ([16, 32, 48] as $t) {
    $img = desenhar_icone($t);
    $pngs[$t] = png_bytes($img);
    imagedestroy($img);
}
salvar($raiz . '/public/favicon.ico', montar_ico($pngs));

echo "Ícones gerados.\n";
