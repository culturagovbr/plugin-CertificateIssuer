<?php

namespace CertificateIssuer\Services;

use MapasCulturais\i;

/**
 * Formato do zip com o design do certificado.
 *
 * design.json com orientação, nome do arquivo, blocos e a lista de imagens; fundo.png|jpg com a arte de fundo;
 * imagens/NN.png|jpg com as imagens usadas pelos blocos, que as citam pelo nome no zip.
 */
class DesignArchive
{
    const PLUGIN = 'CertificateIssuer';

    /** Versão do formato do design.json. */
    const FORMAT = 1;

    const DESIGN_FILE = 'design.json';

    const IMAGES_DIR = 'imagens/';

    const BACKGROUND_NAME = '/^fundo\.(png|jpg)\z/';

    const IMAGE_NAME = '#^imagens/\d{2}\.(png|jpg)\z#';

    /** Entradas aceitas: o design, a arte, a pasta e as imagens. */
    const MAX_ENTRIES = Layout::MAX_IMAGES + 3;

    const MAX_DESIGN_BYTES = 1024 * 1024;

    const MAX_IMAGE_BYTES = 20 * 1024 * 1024;

    const MAX_TOTAL_BYTES = 100 * 1024 * 1024;

    /** Tipos de imagem aceitos, pela extensão no zip. */
    const IMAGE_TYPES = ['png' => IMAGETYPE_PNG, 'jpg' => IMAGETYPE_JPEG];

    /** Extensão no zip pelo tipo do arquivo. */
    const EXTENSIONS = ['image/png' => 'png', 'image/jpeg' => 'jpg'];

    /**
     * Monta o zip num arquivo temporário e devolve o caminho.
     *
     * @param array $design Conteúdo do design.json, sem as chaves de plugin e formato.
     * @param array $files Caminho de cada arquivo, pelo nome no zip.
     */
    public function write(array $design, array $files): string
    {
        $path = tempnam(sys_get_temp_dir(), 'certificate-issuer-design-');
        $zip = new \ZipArchive();

        try {
            if ($zip->open($path, \ZipArchive::OVERWRITE) !== true) {
                throw new \RuntimeException("CertificateIssuer: não foi possível criar o zip {$path}");
            }

            $zip->addFromString(self::DESIGN_FILE, json_encode(
                ['plugin' => self::PLUGIN, 'format' => self::FORMAT] + $design,
                JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
            ));

            foreach ($files as $name => $file) {
                if (!$zip->addFile($file, $name)) {
                    throw new \RuntimeException("CertificateIssuer: não foi possível pôr {$file} no zip");
                }
            }

            if (!$zip->close()) {
                throw new \RuntimeException("CertificateIssuer: não foi possível gravar o zip {$path}");
            }
        } catch (\Throwable $e) {
            @unlink($path);
            throw $e;
        }

        return $path;
    }

    /** Confere o zip e extrai o design e as imagens numa pasta temporária. */
    public function read(string $path): DesignPackage
    {
        $zip = new \ZipArchive();

        if ($zip->open($path, \ZipArchive::RDONLY) !== true) {
            throw new DesignArchiveException(i::__('O arquivo não é um zip de design do certificado.'));
        }

        $dir = self::makeTempDir();

        try {
            $entries = $this->entries($zip);
            $design = $this->design($zip);
            $budget = self::MAX_TOTAL_BYTES;

            $background = null;
            if ($design['background'] !== null) {
                $background = $this->extractImage($zip, $entries, $design['background'], $dir, $budget);
            }

            $images = [];
            foreach ($design['images'] as $image) {
                $images[$image['file']] = $this->extractImage($zip, $entries, $image['file'], $dir, $budget);
            }

            return new DesignPackage($design, $background, $images, $dir);
        } catch (\Throwable $e) {
            self::removeDir($dir);
            throw $e;
        } finally {
            $zip->close();
        }
    }

    /** Extensão da imagem no zip pelo tipo do arquivo, ou null quando o tipo não é aceito. */
    public static function extension(string $mime_type): ?string
    {
        return self::EXTENSIONS[$mime_type] ?? null;
    }

    /** Apaga a pasta temporária e o que estiver nela. */
    public static function removeDir(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }

        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::CHILD_FIRST) as $item) {
            $item->isDir() ? rmdir($item->getPathname()) : unlink($item->getPathname());
        }

        rmdir($dir);
    }

    /** Nomes das entradas, todos dentro do formato e sem repetição. */
    private function entries(\ZipArchive $zip): array
    {
        if ($zip->numFiles > self::MAX_ENTRIES) {
            throw new DesignArchiveException(i::__('O zip tem arquivos demais para um design do certificado.'));
        }

        $entries = [];
        for ($index = 0; $index < $zip->numFiles; $index++) {
            $name = (string) $zip->getNameIndex($index);

            if (!$this->isExpected($name) || isset($entries[$name])) {
                throw new DesignArchiveException(sprintf(i::__('O zip tem um arquivo fora do formato do design: %s'), $name));
            }

            $entries[$name] = $index;
        }

        if (!isset($entries[self::DESIGN_FILE])) {
            throw new DesignArchiveException(i::__('O zip não tem o arquivo design.json.'));
        }

        return $entries;
    }

    private function isExpected(string $name): bool
    {
        return $name === self::DESIGN_FILE
            || $name === self::IMAGES_DIR
            || preg_match(self::BACKGROUND_NAME, $name)
            || preg_match(self::IMAGE_NAME, $name);
    }

    /** design.json conferido: plugin, formato e imagens citadas pelos blocos. */
    private function design(\ZipArchive $zip): array
    {
        $content = $this->readEntry($zip, $zip->locateName(self::DESIGN_FILE), self::MAX_DESIGN_BYTES);
        $design = json_decode($content, true);

        if (!is_array($design) || ($design['plugin'] ?? null) !== self::PLUGIN) {
            throw new DesignArchiveException(i::__('O design.json não é de um design do certificado.'));
        }

        if (($design['format'] ?? null) !== self::FORMAT) {
            throw new DesignArchiveException(i::__('O design foi exportado numa versão do formato que esta instalação não lê.'));
        }

        foreach (['orientation', 'fileName'] as $key) {
            if (!self::isTextOrNull($design[$key] ?? null)) {
                throw new DesignArchiveException(i::__('O design.json tem um valor inválido.'));
            }
        }

        $background = $design['background'] ?? null;
        if ($background !== null && !(is_string($background) && preg_match(self::BACKGROUND_NAME, $background))) {
            throw new DesignArchiveException(i::__('A arte de fundo do design é inválida.'));
        }

        $images = [];
        foreach (array_slice((array) ($design['images'] ?? []), 0, Layout::MAX_IMAGES + 1) as $image) {
            $file = is_array($image) ? ($image['file'] ?? null) : null;

            if (!is_string($file) || !preg_match(self::IMAGE_NAME, $file) || isset($images[$file])) {
                throw new DesignArchiveException(i::__('A lista de imagens do design é inválida.'));
            }

            $images[$file] = [
                'file' => $file,
                'name' => mb_substr((string) ($image['name'] ?? ''), 0, 255),
                'description' => mb_substr((string) ($image['description'] ?? ''), 0, 255),
            ];
        }

        if (count($images) > Layout::MAX_IMAGES) {
            throw new DesignArchiveException(sprintf(i::__('O design tem mais de %d imagens.'), Layout::MAX_IMAGES));
        }

        $blocks = array_values(array_filter((array) ($design['blocks'] ?? []), 'is_array'));
        if (count($blocks) > Layout::MAX_BLOCKS) {
            throw new DesignArchiveException(sprintf(i::__('O design tem mais de %d blocos.'), Layout::MAX_BLOCKS));
        }

        $used = [];
        foreach ($blocks as $block) {
            if (array_filter($block, fn($value) => !is_scalar($value) && $value !== null)) {
                throw new DesignArchiveException(i::__('Um bloco do design tem um valor inválido.'));
            }

            $image = $block['image'] ?? null;
            if ($image !== null && !(is_string($image) && isset($images[$image]))) {
                throw new DesignArchiveException(i::__('Um bloco do design usa uma imagem que não está no zip.'));
            }

            $used[$image] = true;
        }

        if (array_diff_key($images, $used)) {
            throw new DesignArchiveException(i::__('O design lista uma imagem que nenhum bloco usa.'));
        }

        return [
            'orientation' => $design['orientation'] ?? null,
            'fileName' => $design['fileName'] ?? null,
            'background' => $background,
            'images' => array_values($images),
            'blocks' => $blocks,
        ];
    }

    /** Extrai a imagem para a pasta e confere que é PNG ou JPG de verdade. */
    private function extractImage(\ZipArchive $zip, array $entries, string $name, string $dir, int &$budget): string
    {
        if (!isset($entries[$name])) {
            throw new DesignArchiveException(sprintf(i::__('O zip não tem a imagem %s.'), $name));
        }

        $content = $this->readEntry($zip, $entries[$name], min(self::MAX_IMAGE_BYTES, $budget));
        $budget -= strlen($content);

        $path = $dir . '/' . str_replace('/', '-', $name);
        file_put_contents($path, $content);

        $extension = pathinfo($name, PATHINFO_EXTENSION);
        $size = @getimagesize($path);

        if (!$size || $size[2] !== self::IMAGE_TYPES[$extension]) {
            throw new DesignArchiveException(sprintf(i::__('O arquivo %s não é uma imagem PNG ou JPG válida.'), $name));
        }

        return $path;
    }

    private static function isTextOrNull(mixed $value): bool
    {
        return $value === null || is_string($value);
    }

    /** Conteúdo da entrada, lido até o limite de bytes. */
    private function readEntry(\ZipArchive $zip, int $index, int $limit): string
    {
        $stream = $zip->getStreamIndex($index);

        if (!$stream) {
            throw new DesignArchiveException(i::__('Não foi possível ler o zip do design.'));
        }

        try {
            $content = stream_get_contents($stream, $limit + 1);
        } finally {
            fclose($stream);
        }

        if ($content === false) {
            throw new DesignArchiveException(i::__('Não foi possível ler o zip do design.'));
        }

        if (strlen($content) > $limit) {
            throw new DesignArchiveException(sprintf(i::__('O arquivo %s do zip passa do tamanho aceito.'), (string) $zip->getNameIndex($index)));
        }

        return $content;
    }

    /** Cria uma pasta temporária só do usuário do PHP. */
    public static function makeTempDir(): string
    {
        $dir = sys_get_temp_dir() . '/certificate-issuer-design-' . bin2hex(random_bytes(8));

        if (!mkdir($dir, 0700)) {
            throw new \RuntimeException("CertificateIssuer: não foi possível criar a pasta {$dir}");
        }

        return $dir;
    }
}
