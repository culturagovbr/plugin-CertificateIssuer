<?php

namespace CertificateIssuer\Services;

use CertificateIssuer\Plugin;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\ParameterType;
use MapasCulturais\App;
use MapasCulturais\Entities\File;
use MapasCulturais\Entities\Opportunity;

/**
 * Tira o certificado das cópias da oportunidade.
 *
 * Acompanha uma cópia feita pelo core na requisição atual: as oportunidades e fases criadas nela nascem
 * sem a configuração, a liberação e os arquivos do certificado. A origem não é alterada.
 */
class CopyCleaner
{
    const METADATA = [Plugin::METADATA, Plugin::ALLOWED_METADATA];

    const FILE_GROUPS = [Plugin::FILE_GROUP, Plugin::IMAGES_GROUP];

    /** Ids das oportunidades e fases criadas pela cópia em andamento; nulo fora dela. */
    private ?array $ids = null;

    /** Começa a acompanhar a cópia e agenda a limpeza para o fim da requisição. */
    public function start(): void
    {
        $this->ids = [];
        $this->registerHooks();

        // Roda a limpeza também quando a requisição é interrompida.
        register_shutdown_function([$this, 'clean']);
    }

    /** A oportunidade foi criada pela cópia em andamento. */
    public function contains(Opportunity $opportunity): bool
    {
        return isset($this->ids[(int) $opportunity->id]);
    }

    /** Anota a oportunidade criada pela cópia em andamento. */
    public function add(Opportunity $opportunity): void
    {
        if ($this->ids !== null) {
            $id = (int) $opportunity->id;
            $this->ids[$id] = $id;
        }
    }

    /** Descarta da cópia, antes de gravar, a configuração e a liberação que vieram da origem. */
    public function discardMetadata(Opportunity $opportunity): void
    {
        if (!$this->contains($opportunity)) {
            return;
        }

        foreach (array_intersect(self::METADATA, array_keys($opportunity->getChangedMetadata())) as $key) {
            $opportunity->setMetadata($key, null);
        }
    }

    /** Apaga das cópias os metadados e os arquivos do certificado e encerra o acompanhamento; uma falha só vai para o log. */
    public function clean(): void
    {
        $ids = array_values($this->ids ?? []);
        $this->ids = null;

        if (!$ids) {
            return;
        }

        try {
            $this->deleteMetadata($ids);
            $this->deleteFiles($ids);
        } catch (\Throwable $e) {
            $this->logFailure($e, $ids);
        }
    }

    private function registerHooks(): void
    {
        $app = App::i();
        $cleaner = $this;

        $app->hook('entity(<<*>>Opportunity).insert:after', function () use ($cleaner) {
            /** @var Opportunity $this */
            $cleaner->add($this);
        });

        $app->hook('entity(<<*>>Opportunity).save:before', function () use ($cleaner) {
            /** @var Opportunity $this */
            $cleaner->discardMetadata($this);
        });

        $app->hook('mapasculturais.run:after', function () use ($cleaner) {
            $cleaner->clean();
        });
    }

    private function deleteMetadata(array $ids): void
    {
        App::i()->em->getConnection()->executeStatement(
            'DELETE FROM opportunity_meta WHERE object_id IN (?) AND key IN (?)',
            [$ids, self::METADATA],
            [ArrayParameterType::INTEGER, ArrayParameterType::STRING]
        );
    }

    /** Apaga os arquivos das cópias; na falha de um, apaga só o registro dele e segue. */
    private function deleteFiles(array $ids): void
    {
        $app = App::i();
        $files = $app->repo('OpportunityFile')->findBy(['owner' => $ids, 'group' => self::FILE_GROUPS]);

        foreach ($files as $file) {
            try {
                $this->deleteFile($file);
            } catch (\Throwable $e) {
                $this->logFailure($e, $ids);
                $app->em->getConnection()->delete('file', ['id' => $file->id]);
            }
        }
    }

    /** Apaga o registro do arquivo e, quando nenhum outro registro usa o mesmo arquivo, o arquivo do disco. */
    private function deleteFile(File $file): void
    {
        $app = App::i();
        $conn = $app->em->getConnection();

        // Lê do banco o caminho próprio da cópia.
        $app->em->refresh($file);

        $conn->delete('file', ['id' => $file->id]);

        $in_use = $conn->fetchOne(
            'SELECT 1 FROM file WHERE path = ? AND private = ? LIMIT 1',
            [$file->getRelativePath(), $file->private],
            [ParameterType::STRING, ParameterType::BOOLEAN]
        );
        if (!$in_use) {
            $app->storage->remove($file);
        }
    }

    private function logFailure(\Throwable $e, array $ids): void
    {
        App::i()->log->error('CertificateIssuer: falha ao tirar o certificado das cópias ' . implode(', ', $ids) . ': ' . $e->getMessage());
    }
}
