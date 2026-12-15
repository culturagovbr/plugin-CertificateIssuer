<?php

namespace Tests\CertificateIssuer;

use CertificateIssuer\Plugin;
use CertificateIssuer\Services\DesignArchive;
use CertificateIssuer\Services\DesignPackage;
use CertificateIssuer\Services\Layout;
use Laminas\Diactoros\UploadedFile;
use MapasCulturais\Entities\File;
use MapasCulturais\Entities\Opportunity;
use MapasCulturais\Entities\Registration;
use MapasCulturais\Entities\User;
use Psr\Http\Message\ResponseInterface;

/** Exportação do design de uma oportunidade e importação em outra. */
class DesignTransferTest extends TestCase
{
    private Opportunity $origem;

    private User $gestorOrigem;

    /** Imagens da origem: arte, logo usado nos blocos e imagem fora dos blocos. */
    private array $arquivosOrigem = [];

    /** Ids da arte e da galeria do destino antes da importação. */
    private array $arquivosDestino = [];

    function testImportaODesignNoDestinoComImagensNovas()
    {
        $this->origemEDestino();

        $this->importar($this->exportar());

        $config = $this->config($this->opportunity);
        $galeria = $this->arquivos($this->opportunity, Plugin::IMAGES_GROUP);
        $arte = $this->arquivos($this->opportunity, Plugin::FILE_GROUP);

        $this->assertSame('portrait', $config['orientation']);
        $this->assertSame('cert-{inscricao.numero}', $config['fileName']);
        $this->assertCount(1, $galeria);
        $this->assertCount(1, $arte);
        $this->assertNotContains($galeria[0]->id, $this->arquivosDestino);
        $this->assertSame('Logo', $galeria[0]->description);
        $this->assertStringEndsWith('.png', $galeria[0]->name);
        $this->assertSame([null, $galeria[0]->id, $galeria[0]->id], array_map(fn($block) => $block['fileId'] ?? null, $config['blocks']));
        $this->assertFileEquals($this->arquivosOrigem['logo']->getPath(), $galeria[0]->getPath());
        $this->assertFileEquals($this->arquivosOrigem['arte']->getPath(), $arte[0]->getPath());
        $this->assertTrue($galeria[0]->private);
        $this->assertTrue($arte[0]->private);
    }

    function testBlocosChegamIguaisAosDaOrigem()
    {
        $this->origemEDestino();

        $this->importar($this->exportar());

        $sem_imagem = fn(array $blocks) => array_map(fn($block) => array_diff_key($block, ['fileId' => 0]), $blocks);
        $this->assertSame($sem_imagem($this->config($this->origem)['blocks']), $sem_imagem($this->config($this->opportunity)['blocks']));
    }

    function testDestinoMantemAsRegrasDeEmissao()
    {
        $this->origemEDestino();

        $this->importar($this->exportar());

        $config = $this->config($this->opportunity);
        $this->assertFalse($config['enabled']);
        $this->assertSame([Registration::STATUS_WAITLIST], $config['statuses']);
    }

    function testApagaAArteEAGaleriaAntigasDoDestino()
    {
        $this->origemEDestino();

        $this->importar($this->exportar());

        $this->assertSame([], $this->app->repo('OpportunityFile')->findBy(['id' => $this->arquivosDestino]));
    }

    function testOrigemContinuaIntacta()
    {
        $this->origemEDestino();
        $antes = $this->config($this->origem);

        $this->importar($this->exportar());

        $this->assertSame($antes, $this->config($this->origem));
        $this->assertCount(2, $this->arquivos($this->origem, Plugin::IMAGES_GROUP));
    }

    function testZipLevaSoAsImagensUsadasPelosBlocos()
    {
        $this->origemEDestino();

        $zip = new \ZipArchive();
        $zip->open($this->exportar());
        $names = [];
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $names[] = $zip->getNameIndex($i);
        }
        $design = json_decode($zip->getFromName('design.json'), true);
        $zip->close();

        sort($names);
        $this->assertSame(['design.json', 'fundo.png', 'imagens/01.png'], $names);
        $this->assertArrayNotHasKey('enabled', $design);
        $this->assertArrayNotHasKey('statuses', $design);
        $this->assertSame('imagens/01.png', $design['blocks'][1]['image']);
        $this->assertArrayNotHasKey('fileId', $design['blocks'][1]);
    }

    function testResumoMostraOQueAImportacaoMuda()
    {
        $this->origemEDestino(['blocks' => [['text' => 'Para {field_999999} e {agente.nome}']]]);

        $resumo = $this->comPacote($this->exportar(), fn(DesignPackage $package) => $this->plugin()->designTransfer()->summary($this->opportunity, $package));

        $this->assertSame([
            'blocks' => 1,
            'images' => 0,
            'background' => true,
            'replacesBackground' => true,
            'removedImages' => 2,
            'missingFields' => ['field_999999'],
        ], $resumo);
    }

    function testResumoNaoGravaNada()
    {
        $this->origemEDestino();
        $antes = $this->config($this->opportunity);

        $this->comPacote($this->exportar(), fn(DesignPackage $package) => $this->plugin()->designTransfer()->summary($this->opportunity, $package));

        $this->assertSame($antes, $this->config($this->opportunity));
        $this->assertCount(2, $this->app->repo('OpportunityFile')->findBy(['id' => $this->arquivosDestino, 'group' => Plugin::IMAGES_GROUP]));
    }

    function testFalhaAoGravarMantemODesignAntigoEApagaAsImagensNovas()
    {
        $this->origemEDestino();
        $antes = $this->config($this->opportunity);
        $zip = $this->exportar();

        $fail = true;
        $this->app->hook('entity(<<*>>Opportunity).save:before', function () use (&$fail) {
            if ($fail) {
                throw new \RuntimeException('Falha ao gravar');
            }
        });

        try {
            $this->importar($zip);
            $this->fail('A importação deveria falhar.');
        } catch (\RuntimeException $e) {
            $this->assertSame('Falha ao gravar', $e->getMessage());
        } finally {
            $fail = false;
        }

        $this->assertSame($antes, $this->config($this->opportunity));
        $ids = array_map(fn(File $file) => $file->id, $this->app->repo('OpportunityFile')->findBy([
            'owner' => $this->opportunity->id,
            'group' => [Plugin::FILE_GROUP, Plugin::IMAGES_GROUP],
        ]));
        sort($ids);
        $this->assertSame($this->arquivosDestino, $ids);
    }

    function testImportarDesignSemArteApagaAArteDoDestino()
    {
        $this->origemEDestino(arte: false);

        $this->importar($this->exportar());

        $this->assertSame([], $this->arquivos($this->opportunity, Plugin::FILE_GROUP));
    }

    function testNomeDeImagemComPastasFicaNaPastaDaOportunidade()
    {
        $this->origemEDestino();
        $fora = sys_get_temp_dir() . '/certificate-issuer-fora.png';
        @unlink($fora);

        $zip = $this->temporario((new DesignArchive())->write([
            'orientation' => 'landscape',
            'fileName' => 'certificado',
            'background' => null,
            'images' => [['file' => 'imagens/01.png', 'name' => '../../../../../../../..' . $fora, 'description' => '']],
            'blocks' => [['type' => 'image', 'image' => 'imagens/01.png']],
        ], ['imagens/01.png' => $this->imagemTemporaria(2, 2)]));

        $this->importar($zip);

        $galeria = $this->arquivos($this->opportunity, Plugin::IMAGES_GROUP);
        $this->assertCount(1, $galeria);
        $this->assertSame('certificate-issuer-fora.png', $galeria[0]->name);
        $this->assertSame((string) $this->opportunity->id, basename(dirname($galeria[0]->getPath())));
        $this->assertFileDoesNotExist($fora);
    }

    function testExportaSemAImagemQueSumiuDoDisco()
    {
        $this->origemEDestino();
        unlink($this->arquivosOrigem['logo']->getPath());
        $log = $this->capturarLog();

        $package = $this->plugin()->designTransfer()->read($this->exportar());
        try {
            $this->assertSame([], $package->images);
            $this->assertNull($package->design['blocks'][1]['image']);
        } finally {
            $package->cleanup();
        }
        $this->assertTrue($log->hasWarningThatContains("imagem {$this->arquivosOrigem['logo']->id} fora do design exportado"));
    }

    function testBlocoComImagemQueNaoEstaNaGaleriaSaiSemImagem()
    {
        $this->origemEDestino(['blocks' => [['type' => 'image', 'fileId' => 999999999]]]);

        $package = $this->plugin()->designTransfer()->read($this->exportar());
        try {
            $this->assertSame([], $package->images);
            $this->assertNull($package->design['blocks'][0]['image']);
        } finally {
            $package->cleanup();
        }
    }

    function testFalhaAoCriarUmaImagemApagaAsJaCriadasEMantemODesign()
    {
        $this->origemEDestino();
        $antes = $this->config($this->opportunity);
        $zip = $this->exportar();

        $criados = 0;
        $fail = true;
        $this->app->hook('entity(<<*>>Opportunity).file(<<certificateIssuer*>>).insert:before', function () use (&$criados, &$fail) {
            if ($fail && ++$criados === 2) {
                throw new \RuntimeException('Falha ao criar a imagem');
            }
        });

        try {
            $this->importar($zip);
            $this->fail('A importação deveria falhar.');
        } catch (\RuntimeException $e) {
            $this->assertSame('Falha ao criar a imagem', $e->getMessage());
        } finally {
            $fail = false;
        }

        $this->assertSame($antes, $this->config($this->opportunity));
        $ids = array_map(fn(File $file) => $file->id, $this->app->repo('OpportunityFile')->findBy([
            'owner' => $this->opportunity->id,
            'group' => [Plugin::FILE_GROUP, Plugin::IMAGES_GROUP],
        ]));
        sort($ids);
        $this->assertSame($this->arquivosDestino, $ids);
    }

    function testRotaComOIdDeUmaFaseUsaAOportunidadePrincipal()
    {
        $this->origemEDestino();

        $this->login($this->gestorOrigem);
        $response = $this->executar($this->requestFactory->GET(Plugin::DESIGN_CONTROLLER, 'export', [$this->origem->lastPhase->id]));

        $this->assertSame(200, $response->getStatusCode());
        $this->assertStringContainsString("certificado-design-{$this->origem->id}.zip", $response->getHeaderLine('Content-Disposition'));
    }

    function testExportarSemLiberacaoRecebe403()
    {
        $this->origemEDestino();

        $this->app->disableAccessControl();
        $this->plugin()->access()->setAllowed($this->origem, false);
        $this->app->enableAccessControl();
        $this->login($this->gestorOrigem);

        $this->assertSame(403, $this->executar($this->requestFactory->GET(Plugin::DESIGN_CONTROLLER, 'export', [$this->origem->id]))->getStatusCode());
    }

    function testRotasRespondemAoGestor()
    {
        $this->origemEDestino();
        $zip = $this->exportarPelaRota();

        $this->login($this->gestor);
        $resumo = $this->enviar('check', $zip);
        $this->assertSame(200, $resumo->getStatusCode());
        $this->assertSame(2, json_decode((string) $resumo->getBody(), true)['removedImages']);

        $importacao = $this->enviar('import', $zip);
        $this->assertSame(200, $importacao->getStatusCode());
        $this->assertSame('portrait', $this->config($this->opportunity)['orientation']);
    }

    function testExportarPelaRotaBaixaOZip()
    {
        $this->origemEDestino();

        $this->login($this->gestorOrigem);
        $response = $this->executar($this->requestFactory->GET(Plugin::DESIGN_CONTROLLER, 'export', [$this->origem->id]));

        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame('application/zip', $response->getHeaderLine('Content-Type'));
        $this->assertStringContainsString("certificado-design-{$this->origem->id}.zip", $response->getHeaderLine('Content-Disposition'));
        $this->assertStringStartsWith("PK", (string) $response->getBody());
    }

    function testVisitanteNaoUsaAsRotas()
    {
        $this->origemEDestino();
        $zip = $this->exportar();

        $this->logout();

        $this->assertSame(401, $this->executar($this->requestFactory->GET(Plugin::DESIGN_CONTROLLER, 'export', [$this->origem->id]))->getStatusCode());
        $this->assertSame(401, $this->enviar('check', $zip)->getStatusCode());
        $this->assertSame(401, $this->enviar('import', $zip)->getStatusCode());
    }

    function testOutroUsuarioRecebe403()
    {
        $this->origemEDestino();
        $zip = $this->exportar();

        $this->login($this->userDirector->createUser());

        $this->assertSame(403, $this->executar($this->requestFactory->GET(Plugin::DESIGN_CONTROLLER, 'export', [$this->origem->id]))->getStatusCode());
        $this->assertSame(403, $this->enviar('check', $zip)->getStatusCode());
        $this->assertSame(403, $this->enviar('import', $zip)->getStatusCode());
    }

    function testGestorSemLiberacaoRecebe403()
    {
        $this->origemEDestino();
        $zip = $this->exportar();

        $this->app->disableAccessControl();
        $this->plugin()->access()->setAllowed($this->opportunity, false);
        $this->app->enableAccessControl();
        $this->login($this->gestor);

        $this->assertSame(403, $this->enviar('check', $zip)->getStatusCode());
        $this->assertSame(403, $this->enviar('import', $zip)->getStatusCode());
        $this->assertCount(2, $this->arquivos($this->opportunity, Plugin::IMAGES_GROUP));
    }

    function testPedidoForaDaTelaRecebe400()
    {
        $this->origemEDestino();
        $zip = $this->exportar();

        $this->login($this->gestor);

        $this->assertSame(400, $this->enviar('import', $zip, ajax: false)->getStatusCode());
        $this->assertCount(2, $this->arquivos($this->opportunity, Plugin::IMAGES_GROUP));
    }

    function testZipInvalidoRecebe400ComAMensagem()
    {
        $this->origemEDestino();
        $zip = $this->zipTemporario(['design.json' => '{}', '../fora.png' => 'x']);

        $this->login($this->gestor);
        $response = $this->enviar('import', $zip);

        $this->assertSame(400, $response->getStatusCode());
        $this->assertStringContainsString('../fora.png', json_decode((string) $response->getBody(), true)['error']);
        $this->assertCount(2, $this->arquivos($this->opportunity, Plugin::IMAGES_GROUP));
    }

    function testSemArquivoRecebe400()
    {
        $this->origemEDestino();

        $this->login($this->gestor);
        $request = $this->requestFactory->POST(Plugin::DESIGN_CONTROLLER, 'check', [$this->opportunity->id]);

        $this->assertSame(400, $this->executar($request)->getStatusCode());
    }

    /**
     * Origem configurada, com arte, logo usado em dois blocos e imagem fora dos blocos;
     * destino com outras regras de emissão, arte e duas imagens na galeria. Termina logado no gestor do destino.
     */
    private function origemEDestino(array $config = [], bool $arte = true): void
    {
        $this->cenario();
        if ($arte) {
            $this->arquivosOrigem['arte'] = $this->enviarImagem(Plugin::FILE_GROUP, 30, 20);
        }
        $this->arquivosOrigem['logo'] = $this->descrever($this->enviarImagem(Plugin::IMAGES_GROUP, 4, 2), 'Logo');
        $this->arquivosOrigem['fora'] = $this->enviarImagem(Plugin::IMAGES_GROUP, 3, 3);
        $this->configurar(array_replace([
            'orientation' => 'portrait',
            'fileName' => 'cert-{inscricao.numero}',
            'blocks' => [
                ['type' => 'text', 'text' => "Certificado de {{$this->fieldRazao}}", 'fontFamily' => 'TeX Gyre Adventor', 'fontSize' => 17.03],
                ['type' => 'image', 'fileId' => $this->arquivosOrigem['logo']->id, 'x' => 71.42, 'keepRatio' => false],
                ['type' => 'signature', 'name' => 'Fulana', 'fileId' => $this->arquivosOrigem['logo']->id],
            ],
        ], $config));
        $this->liberar();
        $this->origem = $this->opportunity;
        $this->gestorOrigem = $this->gestor;

        $this->cenario(['enabled' => false, 'statuses' => [Registration::STATUS_WAITLIST], 'blocks' => [['text' => 'antigo']]]);
        $this->arquivosDestino = [
            $this->enviarImagem(Plugin::FILE_GROUP)->id,
            $this->enviarImagem(Plugin::IMAGES_GROUP)->id,
            $this->enviarImagem(Plugin::IMAGES_GROUP)->id,
        ];
        sort($this->arquivosDestino);
    }

    /** Libera a oportunidade atual, depois de configurada, como no cenario(). */
    private function liberar(): void
    {
        $this->app->disableAccessControl();
        $this->plugin()->access()->setAllowed($this->opportunity, true);
        $this->app->enableAccessControl();
    }

    private function descrever(File $file, string $description): File
    {
        $file->description = $description;
        $file->save(true);

        return $file;
    }

    /** Zip exportado da origem pelo gestor dela; termina logado no gestor do destino. */
    private function exportar(): string
    {
        $this->login($this->gestorOrigem);
        $zip = $this->temporario($this->plugin()->designTransfer()->export($this->origem->refreshed()));
        $this->login($this->gestor);

        return $zip;
    }

    /** Zip baixado pela rota de exportação; termina logado no gestor do destino. */
    private function exportarPelaRota(): string
    {
        $this->login($this->gestorOrigem);
        $response = $this->executar($this->requestFactory->GET(Plugin::DESIGN_CONTROLLER, 'export', [$this->origem->id]));
        $zip = $this->temporario(sys_get_temp_dir() . '/certificate-issuer-' . uniqid() . '.zip');
        file_put_contents($zip, (string) $response->getBody());
        $this->login($this->gestor);

        return $zip;
    }

    private function importar(string $zip): void
    {
        $this->comPacote($zip, fn(DesignPackage $package) => $this->plugin()->designTransfer()->import($this->opportunity->refreshed(), $package));
    }

    private function comPacote(string $zip, callable $action): mixed
    {
        $package = $this->plugin()->designTransfer()->read($zip);

        try {
            return $action($package);
        } finally {
            $package->cleanup();
        }
    }

    /** Envia uma cópia do zip para a rota de conferência ou de importação do destino. */
    private function enviar(string $action, string $zip, bool $ajax = true): ResponseInterface
    {
        $copia = $this->temporario(sys_get_temp_dir() . '/certificate-issuer-' . uniqid() . '.zip');
        copy($zip, $copia);

        $request = $this->requestFactory->POST(Plugin::DESIGN_CONTROLLER, $action, [$this->opportunity->id], ajax: $ajax)
            ->withUploadedFiles(['design' => new UploadedFile($copia, filesize($copia), UPLOAD_ERR_OK, 'design.zip', 'application/zip')]);

        return $this->executar($request);
    }

    /** Configuração gravada no banco. */
    private function config(Opportunity $opportunity): array
    {
        return Layout::normalize($this->app->em->getConnection()->fetchOne(
            'SELECT value FROM opportunity_meta WHERE object_id = ? AND key = ?',
            [$opportunity->id, Plugin::METADATA]
        ) ?: null);
    }

    private function arquivos(Opportunity $opportunity, string $group): array
    {
        return $this->app->repo('OpportunityFile')->findBy(['owner' => $opportunity->id, 'group' => $group], ['id' => 'ASC']);
    }
}
