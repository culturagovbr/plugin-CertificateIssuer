<?php

namespace Tests\CertificateIssuer;

use CertificateIssuer\Plugin;
use Laminas\Diactoros\Response;
use MapasCulturais\App;
use MapasCulturais\Exceptions\Halt;
use MapasCulturais\Entities\Opportunity;
use Tests\Traits\RequestFactory;

/** Cópias da oportunidade (duplicação, modelo e oportunidade a partir de modelo) nascem sem o certificado. */
class OpportunityCopyTest extends TestCase
{
    use RequestFactory;

    /** Ids da última cópia e de todas as fases dela. */
    private array $copyIds = [];

    /** Situação da resposta da última cópia. */
    private int $status;

    const CONFIG = ['blocks' => [['type' => 'text', 'text' => 'Certificado de {razao}']]];

    function testDuplicarComoGestorNaoLevaOCertificado()
    {
        $this->origemCompleta();

        $copy = $this->duplicar();

        $this->assertLessThan(400, $this->status);
        $this->assertCopiaSemCertificado($copy);
        $this->assertOrigemIntacta();
    }

    function testDuplicarComoSaasSuperAdminNaoLevaOCertificado()
    {
        $this->origemCompleta();
        $this->login($this->userDirector->createUser(Plugin::ADMIN_ROLE));

        $copy = $this->duplicar();

        $this->assertLessThan(400, $this->status);
        $this->assertCopiaSemCertificado($copy);
        $this->assertOrigemIntacta();
    }

    function testGerarModeloNaoLevaOCertificado()
    {
        $this->origemCompleta();

        $model = $this->gerar('generatemodel', 'Modelo ' . uniqid());

        $this->assertLessThan(400, $this->status);
        $this->assertCopiaSemCertificado($model);
        $this->assertOrigemIntacta();
    }

    function testGerarOportunidadeAPartirDeModeloNaoLevaOCertificado()
    {
        $this->origemCompleta();

        $generated = $this->gerar('generateopportunity', 'Gerada ' . uniqid(), [
            'objectType' => 'agent',
            'ownerEntity' => $this->gestor->profile->id,
        ]);

        $this->assertLessThan(400, $this->status);
        $this->assertCopiaSemCertificado($generated);
        $this->assertOrigemIntacta();
    }

    function testGestorSemPapelCopiaSemLevarOCertificado()
    {
        foreach (['duplicate', 'generatemodel', 'generateopportunity'] as $action) {
            $this->origemCompleta();
            $this->app->em->getConnection()->executeStatement('DELETE FROM role WHERE usr_id = ?', [$this->gestor->id]);
            $this->recarregarOrigem();
            $this->assertFalse($this->app->user->is('admin'));

            $copy = $this->gerar($action, 'Cópia ' . uniqid(), [
                'objectType' => 'agent',
                'ownerEntity' => $this->gestor->profile->id,
            ]);

            $this->assertLessThan(400, $this->status, $action);
            $this->assertCopiaSemCertificado($copy);
            $this->assertOrigemIntacta();
        }
    }

    function testUsuarioComumUsaModeloPublicoDeOutroSemLevarOCertificado()
    {
        $this->origemCompleta();
        $this->app->em->getConnection()->executeStatement(
            'INSERT INTO opportunity_meta (id, object_id, key, value) VALUES (nextval(\'opportunity_meta_id_seq\'), ?, ?, ?), (nextval(\'opportunity_meta_id_seq\'), ?, ?, ?)',
            [$this->opportunity->id, 'isModel', '1', $this->opportunity->id, 'isModelPublic', '1']
        );
        $this->recarregarOrigem();
        $user = $this->userDirector->createUser();
        $this->login($user);
        $this->assertFalse($this->opportunity->canUser('@control'));

        $generated = $this->gerar('generateopportunity', 'Gerada ' . uniqid(), [
            'objectType' => 'agent',
            'ownerEntity' => $user->profile->id,
        ]);

        $this->assertLessThan(400, $this->status);
        $this->assertSame($user->id, $generated->owner->user->id);
        $this->assertCopiaSemCertificado($generated);
        $this->assertOrigemIntacta();
    }

    function testDepoisDaCopiaOCertificadoContinuaSendoSalvo()
    {
        $this->origemCompleta();
        $this->duplicar();
        $this->recarregarOrigem();

        $this->app->disableAccessControl();
        $this->configurar(['blocks' => [['type' => 'text', 'text' => 'Nova versão']]]);
        $this->app->enableAccessControl();

        $saved = json_decode($this->metas($this->opportunity->id)[Plugin::METADATA] ?? '', true);
        $this->assertSame('Nova versão', $saved['blocks'][0]['text'] ?? null);
    }

    function testDuplicarContinuaLevandoOsOutrosArquivos()
    {
        $this->cenario(self::CONFIG);
        $this->enviarImagem(Plugin::FILE_GROUP);
        $this->enviarImagem(Plugin::IMAGES_GROUP);
        $this->enviarImagem('avatar');
        $this->recarregarOrigem();

        $copy = $this->duplicar();

        $this->assertLessThan(400, $this->status);
        $this->assertCopiaSemCertificado($copy);
        $this->assertOrigemIntacta();

        $avatars = $this->app->repo('OpportunityFile')->findBy(['owner' => $copy->id, 'group' => 'avatar']);
        $this->assertCount(1, $avatars);
        $this->assertFileExists($avatars[0]->getPath());
    }

    function testMetadadoDoCertificadoEmFaseTambemNaoVaiParaACopia()
    {
        foreach (['duplicar' => [], 'gerar' => ['generatemodel', 'Modelo ' . uniqid()]] as $method => $args) {
            $this->cenario(self::CONFIG, fase_intermediaria: true);
            $this->enviarImagem(Plugin::FILE_GROUP);
            $this->enviarImagem(Plugin::IMAGES_GROUP);
            $this->app->em->getConnection()->executeStatement(
                'INSERT INTO opportunity_meta (id, object_id, key, value) SELECT nextval(\'opportunity_meta_id_seq\'), ?, key, value FROM opportunity_meta WHERE object_id = ? AND key IN (?, ?)',
                [$this->middlePhase->id, $this->opportunity->id, Plugin::METADATA, Plugin::ALLOWED_METADATA]
            );
            $this->recarregarOrigem();

            $copy = $this->$method(...$args);

            $this->assertLessThan(400, $this->status, $method);
            $this->assertCopiaSemCertificado($copy);
            $this->assertOrigemIntacta();
            $this->assertCount(2, $this->metas($this->middlePhase->id));
        }
    }

    function testOutraOportunidadeSalvaDuranteACopiaMantemOCertificado()
    {
        $this->origemCompleta();
        $other = $this->opportunity;
        $this->origemCompleta();

        $saved = false;
        $this->app->hook('ALL(opportunity.duplicate):before', function () use ($other, &$saved) {
            if ($saved) {
                return;
            }
            $opportunity = App::i()->repo('Opportunity')->find($other->id);
            $opportunity->shortDescription = 'Salva durante a cópia';
            $opportunity->save(true);
            $saved = true;
        });
        $this->app->disableAccessControl();
        $this->duplicar();
        $this->app->enableAccessControl();

        $this->assertTrue($saved);
        $this->assertOrigemIntacta();
        $this->opportunity = $other;
        $this->assertOrigemIntacta();
    }

    function testCopiaInterrompidaNaoApagaOsArquivosDaOrigem()
    {
        $this->origemCompleta();

        $interrupt = true;
        $this->app->hook('entity(OpportunityFile).save:finish', function () use (&$interrupt) {
            if ($interrupt) {
                throw new \RuntimeException('Cópia interrompida');
            }
        });

        $copy = $this->duplicar();
        $interrupt = false;

        $this->assertSame(500, $this->status);
        $this->assertCopiaSemCertificado($copy);
        $this->recarregarOrigem();
        $this->assertOrigemIntacta();
    }

    function testCopiaSemFimDaRequisicaoNaoFicaLiberada()
    {
        foreach (['duplicate', 'generatemodel', 'generateopportunity'] as $action) {
            $this->origemCompleta();

            $copy = $this->copiar($action, [
                'name' => 'Cópia ' . uniqid(),
                'description' => 'Cópia do teste',
                'objectType' => 'agent',
                'ownerEntity' => $this->gestor->profile->id,
            ], encerrar: false);

            $this->assertSame([], array_filter($this->metas($copy->id)), $action);
            $this->assertFalse($this->plugin()->isAllowed($copy));

            $this->app->applyHook('mapasculturais.run:after');
            $this->app->em->clear();
            $this->assertCopiaSemCertificado($this->app->repo('Opportunity')->find($copy->id));
            $this->assertOrigemIntacta();
        }
    }

    function testDepoisDaCopiaSoOSuperAdminLibera()
    {
        $this->origemCompleta();
        $copy = $this->duplicar();
        $this->recarregarOrigem();

        $copy = $this->app->repo('Opportunity')->find($copy->id);
        $copy->{Plugin::ALLOWED_METADATA} = true;
        $copy->save(true);

        $this->assertSame([], array_filter($this->metas($copy->id)));
    }

    function testFalhaNaLimpezaNaoInterrompeARequisicao()
    {
        $this->origemCompleta();

        $fail = true;
        $this->app->hook('storage.remove:before', function () use (&$fail) {
            if ($fail) {
                throw new \RuntimeException('Falha ao apagar');
            }
        });

        $copy = $this->duplicar();
        $fail = false;

        $this->assertLessThan(400, $this->status);
        $this->assertSame([], $this->metas($copy->id));
        $this->assertFalse($this->plugin()->isAllowed($copy));
        $this->assertSame([], $this->app->repo('OpportunityFile')->findBy([
            'owner' => $copy->id,
            'group' => [Plugin::FILE_GROUP, Plugin::IMAGES_GROUP],
        ]));
        $this->assertOrigemIntacta();
    }

    function testCopiaMantemOsOutrosMetadados()
    {
        $this->origemCompleta();

        $copy = $this->duplicar();

        $keys = fn(int $id) => $this->app->em->getConnection()->fetchFirstColumn(
            "SELECT key FROM opportunity_meta WHERE object_id = ? AND value IS NOT NULL AND value <> '' ORDER BY key",
            [$id]
        );
        $missing = array_diff($keys($this->opportunity->id), $keys($copy->id));
        sort($missing);
        $this->assertSame([Plugin::METADATA, Plugin::ALLOWED_METADATA], $missing);
    }

    /** Origem liberada, configurada e com arte e imagem do certificado, lida de novo do banco. */
    private function origemCompleta(): void
    {
        $this->cenario(self::CONFIG);
        $this->enviarImagem(Plugin::FILE_GROUP);
        $this->enviarImagem(Plugin::IMAGES_GROUP);
        $this->recarregarOrigem();
    }

    /** Limpa o Doctrine e lê de novo a origem e o gestor, como numa nova requisição. */
    private function recarregarOrigem(): void
    {
        $this->app->em->clear();
        $this->opportunity = $this->app->repo('Opportunity')->find($this->opportunity->id);
        $this->gestor = $this->app->repo('User')->find($this->gestor->id);
        $this->login($this->gestor);
    }

    private function duplicar(): Opportunity
    {
        return $this->copiar('duplicate');
    }

    private function gerar(string $action, string $name, array $data = []): Opportunity
    {
        return $this->copiar($action, $data + [
            'name' => $name,
            'description' => 'Cópia do teste',
            'entityId' => $this->opportunity->id,
        ]);
    }

    /** Faz a requisição completa da cópia. */
    private function copiar(string $action, array $data = [], bool $encerrar = true): Opportunity
    {
        $app = App::i();
        $source_id = $this->opportunity->id;
        $before = $this->idsDeOportunidade();
        $request = $this->requestFactory->POST('opportunity', $action, [$source_id], $data);

        $app->reset();
        $controller = $app->controller('opportunity');
        (function () { $this->cachedOwnerEntity = null; })->call($controller);

        if ($encerrar) {
            $app->run($request, false);
            $this->status = $app->response->getStatusCode();
        } else {
            $app->request = $this->requestFactory->mapasPOST('opportunity', $action, [$source_id], ['id' => $source_id], $data);
            $app->response = new Response();
            $controller->setRequestData(['id' => $source_id]);
            $controller->postData = $data;
            try {
                $controller->callAction('POST', $action, []);
            } catch (Halt) {
            }
        }
        $app->em->clear();

        return $this->copiaCriada($before);
    }

    /** Oportunidade principal criada pela cópia. */
    private function copiaCriada(array $before): Opportunity
    {
        $ids = array_diff($this->idsDeOportunidade(), $before);
        $this->assertNotEmpty($ids, 'A cópia não foi criada.');

        $this->copyIds = $ids;

        $first = $this->app->em->getConnection()->fetchOne(
            'SELECT id FROM opportunity WHERE id IN (' . implode(',', $ids) . ') AND parent_id IS NULL'
        );

        return $this->app->repo('Opportunity')->find((int) $first);
    }

    private function assertCopiaSemCertificado(Opportunity $copy): void
    {
        $list = implode(',', $this->copyIds);
        $conn = $this->app->em->getConnection();

        $this->assertSame(0, (int) $conn->fetchOne(
            "SELECT count(*) FROM opportunity_meta WHERE object_id IN ({$list}) AND key IN (?, ?)",
            [Plugin::METADATA, Plugin::ALLOWED_METADATA]
        ), 'A cópia ficou com metadado do certificado.');

        $this->assertSame(0, (int) $conn->fetchOne(
            "SELECT count(*) FROM file WHERE object_type = ? AND object_id IN ({$list}) AND (grp IN (?, ?) OR grp LIKE 'img:certificateIssuer%')",
            [Opportunity::class, Plugin::FILE_GROUP, Plugin::IMAGES_GROUP]
        ), 'A cópia ficou com arquivo do certificado.');

        $this->assertSame([], array_merge(
            glob(PRIVATE_FILES_PATH . "opportunity/{{$list}}/certificateIssuer*", GLOB_BRACE),
            glob(BASE_PATH . "files/opportunity/{{$list}}/certificateIssuer*", GLOB_BRACE)
        ), 'Sobrou arquivo do certificado no disco da cópia.');

        $this->assertFalse($this->plugin()->isAllowed($copy));
    }

    private function assertOrigemIntacta(): void
    {
        $metas = $this->metas($this->opportunity->id);

        $this->assertSame(json_encode(self::CONFIG['blocks'][0]['text']), json_encode(json_decode($metas[Plugin::METADATA], true)['blocks'][0]['text']));
        $this->assertNotEmpty($metas[Plugin::ALLOWED_METADATA]);

        $files = $this->app->repo('OpportunityFile')->findBy([
            'owner' => $this->opportunity->id,
            'group' => [Plugin::FILE_GROUP, Plugin::IMAGES_GROUP],
        ]);
        $this->assertCount(2, $files);
        foreach ($files as $file) {
            $this->assertFileExists($file->getPath());
        }
    }

    private function metas(int $opportunity_id): array
    {
        return $this->app->em->getConnection()->fetchAllKeyValue(
            'SELECT key, value FROM opportunity_meta WHERE object_id = ? AND key IN (?, ?)',
            [$opportunity_id, Plugin::METADATA, Plugin::ALLOWED_METADATA]
        );
    }

    private function idsDeOportunidade(): array
    {
        return array_map('intval', $this->app->em->getConnection()->fetchFirstColumn('SELECT id FROM opportunity'));
    }
}
