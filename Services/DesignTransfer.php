<?php

namespace CertificateIssuer\Services;

use CertificateIssuer\Plugin;
use MapasCulturais\App;
use MapasCulturais\Entities\File;
use MapasCulturais\Entities\Opportunity;

/**
 * Exporta o design do certificado de uma oportunidade para um zip e o importa em outra.
 *
 * O design é a orientação, o nome do arquivo, os blocos, a arte de fundo e as imagens usadas pelos blocos.
 * As regras de emissão ficam na oportunidade. A importação substitui o design, a arte e a galeria do destino.
 */
class DesignTransfer
{
    public function __construct(
        private readonly Eligibility $eligibility,
        private readonly DesignArchive $archive = new DesignArchive(),
    ) {
    }

    /** Monta o zip com o design da oportunidade e devolve o caminho do arquivo temporário. */
    public function export(Opportunity $opportunity): string
    {
        $opportunity = $opportunity->firstPhase;
        $config = $this->eligibility->config($opportunity);
        $gallery = $this->gallery($opportunity);

        $files = [];
        $background = null;
        $background_file = $opportunity->getFile(Plugin::FILE_GROUP);
        $extension = $this->exportableExtension($background_file);
        if ($extension) {
            $background = "fundo.{$extension}";
            $files[$background] = $background_file->getPath();
        }

        $names = [];
        $images = [];
        foreach ($this->usedImageIds($config['blocks']) as $id) {
            $file = $gallery[$id] ?? null;
            $extension = $this->exportableExtension($file);

            if (!$extension) {
                continue;
            }

            $name = sprintf('%s%02d.%s', DesignArchive::IMAGES_DIR, count($images) + 1, $extension);
            $names[$id] = $name;
            $files[$name] = $file->getPath();
            $images[] = ['file' => $name, 'name' => (string) $file->name, 'description' => (string) $file->description];
        }

        return $this->archive->write([
            'orientation' => $config['orientation'],
            'fileName' => $config['fileName'],
            'background' => $background,
            'images' => $images,
            'blocks' => array_map(fn(array $block) => $this->toArchiveBlock($block, $names), $config['blocks']),
        ], $files);
    }

    /** Confere o zip e extrai o design; o chamador apaga os temporários com cleanup(). */
    public function read(string $path): DesignPackage
    {
        return $this->archive->read($path);
    }

    /** O que a importação do pacote muda na oportunidade, sem gravar nada. */
    public function summary(Opportunity $opportunity, DesignPackage $package): array
    {
        $opportunity = $opportunity->firstPhase;

        return [
            'blocks' => count($package->design['blocks']),
            'images' => count($package->images),
            'background' => $package->background !== null,
            'replacesBackground' => (bool) $opportunity->getFile(Plugin::FILE_GROUP),
            'removedImages' => count($this->gallery($opportunity)),
            'missingFields' => $this->missingFields($opportunity, $package->design),
        ];
    }

    /**
     * Substitui o design, a arte e a galeria da oportunidade pelos do pacote.
     *
     * Cria as imagens novas, grava a configuração e só então apaga as antigas; numa falha antes disso,
     * apaga as novas e mantém o design anterior.
     */
    public function import(Opportunity $opportunity, DesignPackage $package): void
    {
        $opportunity = $opportunity->firstPhase;
        $old_ids = $this->fileIds($opportunity);
        $created = [];

        try {
            if ($package->background !== null) {
                $created[] = $this->createFile($opportunity, Plugin::FILE_GROUP, $package->background, $package->design['background'], '');
            }

            $ids = [];
            foreach ($package->design['images'] as $image) {
                $file = $this->createFile($opportunity, Plugin::IMAGES_GROUP, $package->images[$image['file']], $image['name'], $image['description']);
                $created[] = $file;
                $ids[$image['file']] = (int) $file->id;
            }

            $this->saveConfig($opportunity, $package->design, $ids);
        } catch (\Throwable $e) {
            $this->discardFiles($created, $opportunity);
            throw $e;
        }

        if ($old_ids) {
            $this->deleteFiles(App::i()->repo('OpportunityFile')->findBy(['id' => $old_ids]), $opportunity);
        }
    }

    /** Extensão do arquivo no zip, ou null quando ele não vai para o zip; arquivo sem conteúdo no disco vai para o log. */
    private function exportableExtension(?File $file): ?string
    {
        $extension = $file ? DesignArchive::extension((string) $file->mimeType) : null;

        if ($extension && !is_readable($file->getPath())) {
            App::i()->log->warning("CertificateIssuer: imagem {$file->id} fora do design exportado, sem o arquivo no disco: {$file->getPath()}");
            return null;
        }

        return $extension;
    }

    /** Imagens da galeria da oportunidade, pelo id. */
    private function gallery(Opportunity $opportunity): array
    {
        $files = [];
        foreach ((array) $opportunity->getFiles(Plugin::IMAGES_GROUP) as $file) {
            $files[(int) $file->id] = $file;
        }

        return $files;
    }

    /** Ids da arte e das imagens da galeria, sem as cópias reduzidas. */
    private function fileIds(Opportunity $opportunity): array
    {
        $files = App::i()->repo('OpportunityFile')->findBy([
            'owner' => $opportunity,
            'group' => [Plugin::FILE_GROUP, Plugin::IMAGES_GROUP],
        ]);

        return array_map(fn(File $file) => (int) $file->id, $files);
    }

    /** Ids das imagens usadas pelos blocos, na ordem em que aparecem. */
    private function usedImageIds(array $blocks): array
    {
        return array_values(array_unique(array_filter(array_map(fn(array $block) => $block['fileId'] ?? null, $blocks))));
    }

    /** Bloco do zip: a imagem citada pelo nome no zip, no lugar do id. */
    private function toArchiveBlock(array $block, array $names): array
    {
        if (!array_key_exists('fileId', $block)) {
            return $block;
        }

        $block['image'] = $names[$block['fileId']] ?? null;
        unset($block['fileId']);

        return $block;
    }

    /** Bloco da oportunidade: o id da imagem criada, no lugar do nome no zip. */
    private function fromArchiveBlock(array $block, array $ids): array
    {
        $block['fileId'] = $ids[$block['image'] ?? ''] ?? null;
        unset($block['image']);

        return $block;
    }

    /** Placeholders dos textos que não existem nos campos da oportunidade. */
    private function missingFields(Opportunity $opportunity, array $design): array
    {
        $known = array_column(array_merge(RegistrationData::availableFields($opportunity), RegistrationData::fixedPlaceholders()), 'key');

        $texts = [(string) $design['fileName']];
        foreach ($design['blocks'] as $block) {
            foreach (['text', 'name', 'role'] as $key) {
                $texts[] = is_string($block[$key] ?? null) ? $block[$key] : '';
            }
        }

        preg_match_all(Template::PLACEHOLDER, implode("\n", $texts), $matches);

        return array_values(array_diff(array_unique($matches[1]), $known));
    }

    /** Cria o arquivo na oportunidade, com as mesmas conferências do envio pela tela. */
    private function createFile(Opportunity $opportunity, string $group, string $path, string $name, string $description): File
    {
        $app = App::i();
        $class = $opportunity->getFileClassName();
        $mime_type = (string) mime_content_type($path);

        $file = new $class([
            'error' => UPLOAD_ERR_OK,
            'name' => $this->fileName($name, $path),
            'type' => $mime_type,
            'tmp_name' => $path,
            'size' => filesize($path),
        ]);
        $file->group = $group;
        $file->description = $description;

        $definition = $app->getRegisteredFileGroup($opportunity->controllerId, $group);
        $error = $definition->getExtensionError($file) ?: $definition->getError($file);
        if ($error) {
            throw new DesignArchiveException($error);
        }

        $file->owner = $opportunity;
        $file->save(true);

        return $file;
    }

    /** Nome do arquivo sem pastas: o nome original em slug, com a extensão da imagem no zip. */
    private function fileName(string $name, string $path): string
    {
        $slug = App::i()->slugify(pathinfo(basename(str_replace('\\', '/', $name)), PATHINFO_FILENAME));

        return ($slug !== '' ? $slug : 'imagem') . '.' . pathinfo($path, PATHINFO_EXTENSION);
    }

    /** Grava o design na configuração, com as regras de emissão da oportunidade; numa falha, devolve a configuração anterior. */
    private function saveConfig(Opportunity $opportunity, array $design, array $ids): void
    {
        $previous = $opportunity->{Plugin::METADATA};
        $current = $this->eligibility->config($opportunity);

        $opportunity->{Plugin::METADATA} = Layout::normalize([
            'enabled' => $current['enabled'],
            'phase' => $current['phase'],
            'statuses' => $current['statuses'],
            'orientation' => $design['orientation'],
            'fileName' => $design['fileName'],
            'blocks' => array_map(fn(array $block) => $this->fromArchiveBlock($block, $ids), $design['blocks']),
        ]);

        try {
            $opportunity->save(true);
        } catch (\Throwable $e) {
            $opportunity->{Plugin::METADATA} = $previous;
            throw $e;
        }
    }

    /** Apaga os arquivos criados pela importação; sem o Doctrine, apaga o registro e o arquivo direto. */
    private function discardFiles(array $files, Opportunity $opportunity): void
    {
        $app = App::i();

        foreach ($files as $file) {
            try {
                if ($app->em->isOpen()) {
                    $file->delete(true);
                    continue;
                }

                $app->em->getConnection()->delete('file', ['id' => $file->id]);
                $app->storage->remove($file);
            } catch (\Throwable $e) {
                $app->log->error("CertificateIssuer: falha ao apagar a imagem {$file->id} da importação na oportunidade {$opportunity->id}: {$e->getMessage()}");
            }
        }
    }

    /** Apaga os arquivos; uma falha só vai para o log. */
    private function deleteFiles(array $files, Opportunity $opportunity): void
    {
        foreach ($files as $file) {
            try {
                $file->delete(true);
            } catch (\Throwable $e) {
                App::i()->log->error("CertificateIssuer: falha ao apagar a imagem {$file->id} do design da oportunidade {$opportunity->id}: {$e->getMessage()}");
            }
        }
    }
}
