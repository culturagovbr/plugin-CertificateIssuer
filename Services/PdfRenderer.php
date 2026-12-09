<?php

namespace CertificateIssuer\Services;

use Dompdf\Dompdf;
use Dompdf\Options;

/**
 * Gera o PDF do certificado em A4: a arte de fundo em página inteira e cada
 * bloco (texto, assinatura ou imagem) posicionado em milímetros a partir das porcentagens configuradas.
 */
class PdfRenderer
{
    /** Menor tamanho de fonte ao reduzir um bloco. */
    const MIN_FIT_SIZE = 6.0;

    /** Maior lado da arte usada no PDF, em pixels (A4 a 300 dpi). */
    const BACKGROUND_MAX_SIDE = 3508;

    /** Maior lado das imagens dos blocos, em pixels. */
    const IMAGE_MAX_SIDE = 2000;

    /**
     * @param array $config configuração normalizada por Layout::normalize
     * @param array $values valores dos placeholders
     * @param string|null $background caminho local da arte de fundo
     * @param array<int, string> $images caminho local de cada imagem dos blocos, pelo id do arquivo
     */
    public function render(array $config, array $values, ?string $background = null, array $images = []): string
    {
        $dompdf = $this->dompdf();
        $dompdf->setPaper('A4', $config['orientation']);
        $dompdf->loadHtml($this->html($config, $values, $background, $dompdf, $images));
        $dompdf->render();

        return $dompdf->output();
    }

    public function html(array $config, array $values, ?string $background = null, ?Dompdf $dompdf = null, array $images = []): string
    {
        $dompdf = $dompdf ?: $this->dompdf();
        [$page_width, $page_height] = Layout::PAGE_MM[$config['orientation']];

        $this->registerFonts($dompdf, $config);

        $image = '';
        if ($background && is_readable($background)) {
            $image = '<img class="bg" src="' . $this->dataUri($this->reducedImage($background, self::BACKGROUND_MAX_SIDE)) . '">';
        }

        $blocks = '';
        foreach ($config['blocks'] as $block) {
            $blocks .= match ($block['type'] ?? 'text') {
                'signature' => $this->signatureBlock($block, $values, $page_width, $page_height, $images, $dompdf),
                'image' => $this->imageBlock($block, $page_width, $page_height, $images),
                default => $this->block($block, $values, $page_width, $page_height, $dompdf),
            };
        }

        // Mantém o certificado em uma única folha.
        $height = $page_height - 0.5;

        return <<<HTML
<!DOCTYPE html>
<html>
<head>
<meta charset="utf-8">
<style>
@page { margin: 0; }
html, body { margin: 0; padding: 0; }
.page { position: relative; width: {$page_width}mm; height: {$height}mm; overflow: hidden; }
.bg { position: absolute; left: 0; top: 0; width: {$page_width}mm; height: {$page_height}mm; }
.block { position: absolute; }
.signature__image { overflow: visible; line-height: 0; }
.signature__line { padding-top: 1.5mm; }
.signature__name { font-weight: bold; }
</style>
</head>
<body><div class="page">{$image}{$blocks}</div></body>
</html>
HTML;
    }

    private function block(array $block, array $values, float $page_width, float $page_height, Dompdf $dompdf): string
    {
        $left = round($block['x'] * $page_width / 100, 2);
        $top = round($block['y'] * $page_height / 100, 2);
        $width = round($block['width'] * $page_width / 100, 2);

        $font_size = $block['fontSize'];
        if ($block['fit']) {
            $font_size = $this->fitFontSize(Template::plain($block['text'], $values), $block, $width, $dompdf);
        }

        $family = Layout::fontFamily($block['fontFamily']);

        $style = implode(' ', [
            "left: {$left}mm;",
            "top: {$top}mm;",
            "width: {$width}mm;",
            "font-family: '{$family}';",
            "font-size: {$font_size}pt;",
            'line-height: ' . $this->lineHeight($dompdf, $family, $font_size, $block['lineHeight']) . ';',
            "color: {$block['color']};",
            "text-align: {$block['align']};",
            'font-weight: ' . ($block['bold'] ? 'bold' : 'normal') . ';',
            'font-style: ' . ($block['italic'] ? 'italic' : 'normal') . ';',
        ]);

        return "<div class=\"block\" style=\"{$style}\">" . Template::render($block['text'], $values) . '</div>';
    }

    /** Altura de linha em pt que dá ao PDF a mesma distância entre linhas do navegador (fator × tamanho da fonte). */
    private function lineHeight(Dompdf $dompdf, string $family, float $font_size, float $factor): string
    {
        $metrics = $dompdf->getFontMetrics();
        $font_height = $metrics->getFontHeight($metrics->getFont($family, 'normal'), $font_size);
        if ($font_height <= 0) {
            return (string) $factor;
        }

        return round($factor * $font_size * $font_size / $font_height, 3) . 'pt';
    }

    /** Assinatura: imagem opcional, linha, nome em negrito e cargo. */
    private function signatureBlock(array $block, array $values, float $page_width, float $page_height, array $images, Dompdf $dompdf): string
    {
        $left = round($block['x'] * $page_width / 100, 2);
        $top = round($block['y'] * $page_height / 100, 2);
        $width = round($block['width'] * $page_width / 100, 2);
        $family = Layout::fontFamily($block['fontFamily']);

        $style = "left: {$left}mm; top: {$top}mm; width: {$width}mm; font-family: '{$family}'; "
            . "font-size: {$block['fontSize']}pt; line-height: " . $this->lineHeight($dompdf, $family, $block['fontSize'], 1.2) . "; color: {$block['color']}; text-align: {$block['align']};";

        // Área da imagem com altura fixa.
        $image = '';
        $path = $images[$block['fileId'] ?? 0] ?? null;
        if ($path && is_readable($path)) {
            $image = '<img style="height: ' . $block['imageHeight'] . 'mm;" src="'
                . $this->dataUri($this->reducedImage($path, self::IMAGE_MAX_SIDE)) . '">';
        }
        $area_height = round($block['imageHeight'] - 2, 2);
        $image = "<div class=\"signature__image\" style=\"height: {$area_height}mm;\">{$image}</div>";

        $border = $block['lineThickness'] > 0 ? "border-top: {$block['lineThickness']}pt solid {$block['lineColor']};" : '';

        return "<div class=\"block\" style=\"{$style}\">{$image}"
            . "<div class=\"signature__line\" style=\"{$border}\">"
            . '<div class="signature__name">' . Template::render($block['name'], $values) . '</div>'
            . '<div class="signature__role">' . Template::render($block['role'], $values) . '</div>'
            . '</div></div>';
    }

    /** Imagem posicionada, com altura proporcional à largura. */
    private function imageBlock(array $block, float $page_width, float $page_height, array $images): string
    {
        $path = $images[$block['fileId'] ?? 0] ?? null;
        if (!$path || !is_readable($path)) {
            return '';
        }

        $left = round($block['x'] * $page_width / 100, 2);
        $top = round($block['y'] * $page_height / 100, 2);
        $width = round($block['width'] * $page_width / 100, 2);
        $opacity = $block['opacity'] < 1 ? " opacity: {$block['opacity']};" : '';
        $height = $block['keepRatio'] ? '' : ' height: ' . round($block['height'] * $page_height / 100, 2) . 'mm;';

        return "<img class=\"block\" style=\"left: {$left}mm; top: {$top}mm; width: {$width}mm;{$height}{$opacity}\" src=\""
            . $this->dataUri($this->reducedImage($path, self::IMAGE_MAX_SIDE)) . '">';
    }

    private function dataUri(string $path): string
    {
        $mime = mime_content_type($path) ?: 'image/png';

        return "data:{$mime};base64," . base64_encode((string) file_get_contents($path));
    }

    /** Registra no dompdf as fontes do plugin usadas pelos blocos. */
    private function registerFonts(Dompdf $dompdf, array $config): void
    {
        $metrics = $dompdf->getFontMetrics();
        $used = array_unique(array_filter(array_map(fn($block) => $block['fontFamily'] ?? null, $config['blocks'])));

        foreach ($used as $name) {
            $font = Layout::FONTS[$name] ?? null;
            if (!$font || !$font['files']) {
                continue;
            }

            foreach (Layout::FONT_VARIANTS as [$weight, $style, $suffix]) {
                $file = self::fontsDir() . "/{$font['files']}-{$suffix}.ttf";
                if (!is_readable($file)) {
                    $file = self::fontsDir() . "/{$font['files']}-Regular.ttf";
                }

                $metrics->registerFont(['family' => $font['family'], 'weight' => $weight, 'style' => $style], $file);
            }
        }
    }

    public static function fontsDir(): string
    {
        return dirname(__DIR__) . '/assets/fonts';
    }

    /** Pasta gravável com o cache das fontes processadas pelo dompdf. */
    private static function fontCacheDir(): string
    {
        $dir = sys_get_temp_dir() . '/certificate-issuer-fonts';
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }

        return $dir;
    }

    /** Maior tamanho, até o configurado, em que o texto cabe no número de linhas do bloco. */
    public function fitFontSize(string $text, array $block, float $width_mm, Dompdf $dompdf): float
    {
        $metrics = $dompdf->getFontMetrics();
        $variant = match (true) {
            $block['bold'] && $block['italic'] => 'bold_italic',
            $block['bold'] => 'bold',
            $block['italic'] => 'italic',
            default => 'normal',
        };
        $font = $metrics->getFont(Layout::fontFamily($block['fontFamily']), $variant);

        $width_pt = $width_mm * 72 / 25.4;
        $size = $block['fontSize'];

        if (!$font) {
            return $size;
        }

        // Reserva 10% da largura para a quebra entre palavras.
        $available = $width_pt * $block['maxLines'] * ($block['maxLines'] > 1 ? 0.9 : 1);

        while ($size > self::MIN_FIT_SIZE && $metrics->getTextWidth($text, $font, $size) > $available) {
            $size = round($size - 0.5, 2);
        }

        return max($size, self::MIN_FIT_SIZE);
    }

    private function dompdf(): Dompdf
    {
        $options = new Options();
        $options->set('isRemoteEnabled', false);
        $options->set('isHtml5ParserEnabled', true);
        $options->set('defaultFont', 'DejaVu Sans');
        $options->setFontDir(self::fontCacheDir());
        $options->setFontCache(self::fontCacheDir());
        $options->setChroot([$options->getRootDir(), self::fontsDir()]);

        return new Dompdf($options);
    }

    /**
     * Cópia da imagem limitada a $max_side pixels, guardada no diretório temporário
     * enquanto o arquivo original não muda. Sem GD, devolve o original.
     */
    public function reducedImage(string $path, int $max_side = self::BACKGROUND_MAX_SIDE): string
    {
        $size = @getimagesize($path);
        if (!$size || max($size[0], $size[1]) <= $max_side || !function_exists('imagecreatefromstring')) {
            return $path;
        }

        $png = $size[2] === IMAGETYPE_PNG;
        $key = md5($path . '|' . filemtime($path) . '|' . filesize($path) . '|' . $max_side);
        $target = sys_get_temp_dir() . "/certificate-issuer-{$key}." . ($png ? 'png' : 'jpg');

        if (is_readable($target)) {
            return $target;
        }

        $source = @imagecreatefromstring((string) file_get_contents($path));
        if (!$source) {
            return $path;
        }

        $ratio = $max_side / max($size[0], $size[1]);
        $reduced = imagescale($source, (int) round($size[0] * $ratio), (int) round($size[1] * $ratio), IMG_BICUBIC);
        imagedestroy($source);

        if (!$reduced) {
            return $path;
        }

        $temporary = $target . '.' . uniqid() . '.tmp';
        if ($png) {
            imagesavealpha($reduced, true);
            $saved = imagepng($reduced, $temporary, 6);
        } else {
            $saved = imagejpeg($reduced, $temporary, 90);
        }
        imagedestroy($reduced);

        if (!$saved || !rename($temporary, $target)) {
            @unlink($temporary);
            return $path;
        }

        return $target;
    }
}
