<?php

namespace CertificateIssuer\Services;

use MapasCulturais\Entities\Registration;

/**
 * Configuração do certificado de uma oportunidade: valores padrão e saneamento
 * de tudo o que chega da tela antes de gravar ou de gerar o PDF.
 */
class Layout
{
    /** Fontes, pelo nome exibido na tela: família no dompdf, arquivos do plugin e grupo na tela. */
    const FONTS = [
        'Montserrat' => ['family' => 'Montserrat', 'files' => 'Montserrat', 'group' => 'sans'],
        'Open Sans' => ['family' => 'Open Sans', 'files' => 'OpenSans', 'group' => 'sans'],
        'Roboto' => ['family' => 'Roboto', 'files' => 'Roboto', 'group' => 'sans'],
        'Lato' => ['family' => 'Lato', 'files' => 'Lato', 'group' => 'sans'],
        'TeX Gyre Adventor' => ['family' => 'TeX Gyre Adventor', 'files' => 'TeXGyreAdventor', 'group' => 'sans'],
        'DejaVu Sans' => ['family' => 'DejaVu Sans', 'files' => null, 'group' => 'sans'],
        'Helvetica' => ['family' => 'Helvetica', 'files' => null, 'group' => 'sans'],
        'Lora' => ['family' => 'Lora', 'files' => 'Lora', 'group' => 'serif'],
        'Playfair Display' => ['family' => 'Playfair Display', 'files' => 'PlayfairDisplay', 'group' => 'serif'],
        'DejaVu Serif' => ['family' => 'DejaVu Serif', 'files' => null, 'group' => 'serif'],
        'Times' => ['family' => 'Times-Roman', 'files' => null, 'group' => 'serif'],
        'Great Vibes' => ['family' => 'Great Vibes', 'files' => 'GreatVibes', 'group' => 'script'],
    ];

    /** Variantes de cada fonte do plugin: [peso, estilo, sufixo do arquivo]. */
    const FONT_VARIANTS = [
        ['normal', 'normal', 'Regular'],
        ['bold', 'normal', 'Bold'],
        ['normal', 'italic', 'Italic'],
        ['bold', 'italic', 'BoldItalic'],
    ];

    const BLOCK_TYPES = ['text', 'signature', 'image'];

    const ALIGNS = ['left', 'center', 'right', 'justify'];

    const ORIENTATIONS = ['landscape', 'portrait'];

    /** Status de inscrição aceitos na configuração. */
    const STATUSES = [
        Registration::STATUS_APPROVED,
        Registration::STATUS_WAITLIST,
        Registration::STATUS_NOTAPPROVED,
        Registration::STATUS_INVALID,
        Registration::STATUS_SENT,
    ];

    const MAX_BLOCKS = 30;

    /** Quantidade máxima de imagens enviadas para os blocos. */
    const MAX_IMAGES = 20;

    const MAX_TEXT = 5000;

    /** Tamanho da página A4 em milímetros, por orientação: [largura, altura]. */
    const PAGE_MM = [
        'landscape' => [297, 210],
        'portrait' => [210, 297],
    ];

    public static function defaults(): array
    {
        return [
            'enabled' => false,
            'phase' => null,
            'statuses' => [Registration::STATUS_APPROVED],
            'orientation' => 'landscape',
            'fileName' => 'certificado-{inscricao.numero}',
            'blocks' => [],
        ];
    }

    /** Valores iniciais de um bloco, por tipo. */
    public static function blockDefaults(string $type = 'text'): array
    {
        return match ($type) {
            'signature' => [
                'type' => 'signature',
                'x' => 6.0,
                'y' => 80.0,
                'width' => 24.0,
                'name' => '',
                'role' => '',
                'fontFamily' => 'Montserrat',
                'fontSize' => 10.0,
                'color' => '#000000',
                'align' => 'left',
                'lineColor' => '#333333',
                'lineThickness' => 1.0,
                'fileId' => null,
                'imageHeight' => 15.0,
            ],
            'image' => [
                'type' => 'image',
                'x' => 70.0,
                'y' => 80.0,
                'width' => 20.0,
                'fileId' => null,
                'opacity' => 1.0,
                'keepRatio' => true,
                'height' => 10.0,
            ],
            default => [
                'type' => 'text',
                'text' => '',
                'x' => 10.0,
                'y' => 10.0,
                'width' => 80.0,
                'fontSize' => 16.0,
                'fontFamily' => 'Montserrat',
                'color' => '#000000',
                'bold' => false,
                'italic' => false,
                'align' => 'left',
                'lineHeight' => 1.3,
                'fit' => false,
                'maxLines' => 1,
            ],
        };
    }

    /** Valores iniciais de todos os tipos de bloco. */
    public static function allBlockDefaults(): array
    {
        $defaults = [];
        foreach (self::BLOCK_TYPES as $type) {
            $defaults[$type] = self::blockDefaults($type);
        }

        return $defaults;
    }

    /** Fontes para a tela: nome e grupo. */
    public static function fontOptions(): array
    {
        $options = [];
        foreach (self::FONTS as $name => $font) {
            $options[] = ['name' => $name, 'group' => $font['group']];
        }

        return $options;
    }

    /** Família da fonte no dompdf. */
    public static function fontFamily(string $name): string
    {
        return (self::FONTS[$name] ?? self::FONTS['DejaVu Sans'])['family'];
    }

    /** Pasta dos arquivos de fonte do plugin. */
    public static function fontsDir(): string
    {
        return dirname(__DIR__) . '/assets/fonts';
    }

    /** Variantes da fonte do plugin: [peso, estilo, arquivo]. A Regular atende a variante sem arquivo próprio. */
    public static function fontFiles(string $name): array
    {
        $prefix = self::FONTS[$name]['files'] ?? null;
        if (!$prefix) {
            return [];
        }

        $files = [];
        foreach (self::FONT_VARIANTS as [$weight, $style, $suffix]) {
            $file = "{$prefix}-{$suffix}.ttf";
            $files[] = [$weight, $style, is_readable(self::fontsDir() . "/{$file}") ? $file : "{$prefix}-Regular.ttf"];
        }

        return $files;
    }

    /** Status de inscrição que a tela oferece, com os nomes informados ou os do core. */
    public static function statusOptions(array $labels = []): array
    {
        return array_map(
            fn(int $status) => ['value' => $status, 'label' => $labels[$status] ?? Registration::getStatusNameById($status)],
            self::STATUSES
        );
    }

    /** Configuração completa e dentro dos limites, a partir de qualquer entrada. */
    public static function normalize(mixed $value): array
    {
        $data = self::toArray($value);
        $defaults = self::defaults();

        $statuses = array_values(array_unique(array_filter(
            array_map('intval', (array) ($data['statuses'] ?? $defaults['statuses'])),
            fn($status) => in_array($status, self::STATUSES, true)
        )));

        $orientation = in_array($data['orientation'] ?? null, self::ORIENTATIONS, true)
            ? $data['orientation']
            : $defaults['orientation'];

        $file_name = trim((string) ($data['fileName'] ?? ''));

        $blocks = [];
        foreach (array_slice((array) ($data['blocks'] ?? []), 0, self::MAX_BLOCKS) as $block) {
            $blocks[] = self::normalizeBlock($block);
        }

        return [
            'enabled' => (bool) ($data['enabled'] ?? false),
            'phase' => self::positiveId($data['phase'] ?? null),
            'statuses' => $statuses,
            'orientation' => $orientation,
            'fileName' => mb_substr($file_name !== '' ? $file_name : $defaults['fileName'], 0, 200),
            'blocks' => $blocks,
        ];
    }

    public static function normalizeBlock(mixed $value): array
    {
        $data = self::toArray($value);
        $type = in_array($data['type'] ?? null, self::BLOCK_TYPES, true) ? $data['type'] : 'text';
        $defaults = self::blockDefaults($type);

        $block = [
            'type' => $type,
            'x' => self::clamp($data['x'] ?? null, 0, 100, $defaults['x']),
            'y' => self::clamp($data['y'] ?? null, 0, 100, $defaults['y']),
            'width' => self::clamp($data['width'] ?? null, 1, 100, $defaults['width']),
        ];

        if ($type === 'image') {
            return $block + [
                'fileId' => self::positiveId($data['fileId'] ?? null),
                'opacity' => self::clamp($data['opacity'] ?? null, 0.05, 1, $defaults['opacity']),
                'keepRatio' => (bool) ($data['keepRatio'] ?? true),
                'height' => self::clamp($data['height'] ?? null, 1, 100, $defaults['height']),
            ];
        }

        $block += [
            'fontFamily' => self::font($data['fontFamily'] ?? null, $defaults['fontFamily']),
            'fontSize' => self::clamp($data['fontSize'] ?? null, 4, 120, $defaults['fontSize']),
            'color' => self::color($data['color'] ?? null, $defaults['color']),
            'align' => in_array($data['align'] ?? null, self::ALIGNS, true) ? $data['align'] : $defaults['align'],
        ];

        if ($type === 'signature') {
            return $block + [
                'name' => mb_substr((string) ($data['name'] ?? ''), 0, 300),
                'role' => mb_substr((string) ($data['role'] ?? ''), 0, 1000),
                'lineColor' => self::color($data['lineColor'] ?? null, $defaults['lineColor']),
                'lineThickness' => self::clamp($data['lineThickness'] ?? null, 0, 5, $defaults['lineThickness']),
                'fileId' => self::positiveId($data['fileId'] ?? null),
                'imageHeight' => self::clamp($data['imageHeight'] ?? null, 3, 60, $defaults['imageHeight']),
            ];
        }

        return $block + [
            'text' => mb_substr((string) ($data['text'] ?? ''), 0, self::MAX_TEXT),
            'bold' => (bool) ($data['bold'] ?? false),
            'italic' => (bool) ($data['italic'] ?? false),
            'lineHeight' => self::clamp($data['lineHeight'] ?? null, 0.8, 3, $defaults['lineHeight']),
            'fit' => (bool) ($data['fit'] ?? false),
            'maxLines' => (int) self::clamp($data['maxLines'] ?? null, 1, 10, $defaults['maxLines']),
        ];
    }

    private static function font(mixed $value, string $default): string
    {
        return is_string($value) && array_key_exists($value, self::FONTS) ? $value : $default;
    }

    private static function color(mixed $value, string $default): string
    {
        return is_string($value) && preg_match('/^#[0-9a-fA-F]{6}$/', $value) ? strtolower($value) : $default;
    }

    private static function positiveId(mixed $value): ?int
    {
        return is_numeric($value) && (int) $value > 0 ? (int) $value : null;
    }

    private static function clamp(mixed $value, float $min, float $max, float $default): float
    {
        $number = is_numeric($value) ? (float) $value : $default;

        return round(max($min, min($max, $number)), 2);
    }

    private static function toArray(mixed $value): array
    {
        if (is_string($value)) {
            $value = json_decode($value, true);
        }

        if (is_object($value)) {
            $value = json_decode(json_encode($value), true);
        }

        return is_array($value) ? $value : [];
    }
}
