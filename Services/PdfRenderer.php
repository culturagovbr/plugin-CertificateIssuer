<?php

namespace CertificateIssuer\Services;

use Dompdf\Dompdf;
use Dompdf\Options;
use MapasCulturais\App;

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

    // Medidas repetidas na prévia do editor (certificate-issuer-preview/script.js).

    const MM_PER_INCH = 25.4;

    /** Altura de linha do nome e do cargo da assinatura. */
    const SIGNATURE_LINE_HEIGHT = 1.2;

    /** Quanto a imagem da assinatura avança sobre a linha, em mm. */
    const SIGNATURE_IMAGE_OVERLAP = 2;

    /** Espaço entre a linha da assinatura e o nome, em mm. */
    const SIGNATURE_LINE_GAP = 1.5;

    /** Redução da fonte a cada tentativa de caber no bloco, em pt. */
    const FIT_STEP = 0.5;

    /** Parte da largura usada no ajuste de várias linhas; o resto fica para a quebra entre palavras. */
    const FIT_WIDTH_RATIO = 0.9;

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
        $dompdf->loadHtml($this->html($config, $values, $background, $images, $dompdf));
        $dompdf->render();

        return $dompdf->output();
    }

    /** HTML do certificado, com os mesmos parâmetros de render() e o dompdf que mede as fontes. */
    public function html(array $config, array $values, ?string $background = null, array $images = [], ?Dompdf $dompdf = null): string
    {
        $dompdf = $dompdf ?: $this->dompdf();
        [$page_width, $page_height] = Layout::PAGE_MM[$config['orientation']];

        $this->registerFonts($dompdf, $config);

        $image = '';
        if ($background && is_readable($background)) {
            $image = '<img class="bg" src="' . $this->dataUri($background) . '">';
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
        $line_gap = self::SIGNATURE_LINE_GAP;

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
.signature__line { padding-top: {$line_gap}mm; }
.signature__name { font-weight: bold; }
</style>
</head>
<body><div class="page">{$image}{$blocks}</div></body>
</html>
HTML;
    }

    private function block(array $block, array $values, float $page_width, float $page_height, Dompdf $dompdf): string
    {
        $font_size = $block['fontSize'];
        if ($block['fit']) {
            $font_size = $this->fitFontSize(Template::plain($block['text'], $values), $block, $this->toMm($block['width'], $page_width), $dompdf);
        }

        $family = Layout::fontFamily($block['fontFamily']);

        $style = implode(' ', [
            $this->position($block, $page_width, $page_height),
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
        $family = Layout::fontFamily($block['fontFamily']);

        $style = implode(' ', [
            $this->position($block, $page_width, $page_height),
            "font-family: '{$family}';",
            "font-size: {$block['fontSize']}pt;",
            'line-height: ' . $this->lineHeight($dompdf, $family, $block['fontSize'], self::SIGNATURE_LINE_HEIGHT) . ';',
            "color: {$block['color']};",
            "text-align: {$block['align']};",
        ]);

        // Área da imagem com altura fixa.
        $image = '';
        $path = $images[$block['fileId'] ?? 0] ?? null;
        if ($path && is_readable($path)) {
            $image = '<img style="height: ' . $block['imageHeight'] . 'mm;" src="'
                . $this->dataUri($path) . '">';
        }
        $area_height = round($block['imageHeight'] - self::SIGNATURE_IMAGE_OVERLAP, 2);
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

        $style = implode(' ', array_filter([
            $this->position($block, $page_width, $page_height),
            $block['keepRatio'] ? '' : 'height: ' . $this->toMm($block['height'], $page_height) . 'mm;',
            $block['opacity'] < 1 ? "opacity: {$block['opacity']};" : '',
        ]));

        return "<img class=\"block\" style=\"{$style}\" src=\"" . $this->dataUri($path) . '">';
    }

    /** Posição e largura do bloco na página, em CSS. */
    private function position(array $block, float $page_width, float $page_height): string
    {
        return "left: {$this->toMm($block['x'], $page_width)}mm;"
            . " top: {$this->toMm($block['y'], $page_height)}mm;"
            . " width: {$this->toMm($block['width'], $page_width)}mm;";
    }

    /** Porcentagem de um lado da página em milímetros. */
    private function toMm(float $percent, float $side): float
    {
        return round($percent * $side / 100, 2);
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
            foreach (Layout::fontFiles($name) as [$weight, $style, $file]) {
                $metrics->registerFont(
                    ['family' => Layout::fontFamily($name), 'weight' => $weight, 'style' => $style],
                    Layout::fontsDir() . "/{$file}"
                );
            }
        }
    }

    /** Pasta privada com o cache das fontes processadas pelo dompdf. */
    public static function fontCacheDir(): string
    {
        $dir = PRIVATE_FILES_PATH . 'certificate-issuer/fonts';
        if (!is_dir($dir) && !@mkdir($dir, 0700, true) && !is_dir($dir)) {
            App::i()->log->error("CertificateIssuer: falha ao criar a pasta de fontes do PDF: {$dir}");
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

        $width_pt = $width_mm * 72 / self::MM_PER_INCH;
        $size = $block['fontSize'];

        if (!$font) {
            return $size;
        }

        $available = $width_pt * $block['maxLines'] * ($block['maxLines'] > 1 ? self::FIT_WIDTH_RATIO : 1);

        while ($size > self::MIN_FIT_SIZE && $metrics->getTextWidth($text, $font, $size) > $available) {
            $size = round($size - self::FIT_STEP, 2);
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
        $options->setChroot([$options->getRootDir(), Layout::fontsDir()]);

        return new Dompdf($options);
    }
}
