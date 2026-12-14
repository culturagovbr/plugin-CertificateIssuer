<?php

namespace Tests\CertificateIssuer;

use CertificateIssuer\Plugin;
use CertificateIssuer\Services\PdfRenderer;
use MapasCulturais\Entities\File;

/** Cópia reduzida das imagens grandes, como arquivo filho do original, pela transformação de imagem do core. */
class ImageReductionTest extends TestCase
{
    function testArteGrandeGanhaCopiaReduzidaPrivadaReaproveitada()
    {
        $art = $this->cenarioComArte(4200, 2970);

        $this->assertSame(200, $this->baixarComoInscrito()->getStatusCode());
        $this->assertSame(200, $this->baixarComoInscrito()->getStatusCode());

        $copies = $this->copias($art, Plugin::BACKGROUND_TRANSFORMATION);
        $this->assertCount(1, $copies);

        [$width, $height] = getimagesize($copies[0]->getPath());
        $this->assertSame(PdfRenderer::BACKGROUND_MAX_SIDE, max($width, $height));
        $this->assertTrue($copies[0]->private);
    }

    function testArtePequenaNaoGanhaCopia()
    {
        $art = $this->cenarioComArte(800, 560);

        $this->assertSame(200, $this->baixarComoInscrito()->getStatusCode());

        $this->assertCount(0, $this->copias($art, Plugin::BACKGROUND_TRANSFORMATION));
    }

    function testImagemGrandeDoBlocoGanhaCopiaReduzida()
    {
        $this->cenario();
        $image = $this->enviarImagem(Plugin::IMAGES_GROUP, 2600, 400);
        $this->app->disableAccessControl();
        $this->configurar(['blocks' => [['type' => 'image', 'fileId' => $image->id]]]);
        $this->app->enableAccessControl();
        $this->publicar();

        $this->assertSame(200, $this->baixarComoInscrito()->getStatusCode());

        $copies = $this->copias($image, Plugin::IMAGE_TRANSFORMATION);
        $this->assertCount(1, $copies);
        [$width] = getimagesize($copies[0]->getPath());
        $this->assertSame(PdfRenderer::IMAGE_MAX_SIDE, $width);
        $this->assertTrue($copies[0]->private);
    }

    function testCopiaContinuaPrivadaAoPublicarDeNovo()
    {
        $art = $this->cenarioComArte(4200, 2970);
        $this->baixarComoInscrito();

        $this->app->disableAccessControl();
        $opportunity = $this->opportunity->refreshed();
        $opportunity->unpublish(true);
        $opportunity->publish(true);
        $this->app->enableAccessControl();
        $this->app->em->clear();

        $this->assertTrue($this->copias($art, Plugin::BACKGROUND_TRANSFORMATION)[0]->private);
    }

    function testApagarAArteApagaACopia()
    {
        $art = $this->cenarioComArte(4200, 2970);
        $this->baixarComoInscrito();
        $copy = $this->copias($art, Plugin::BACKGROUND_TRANSFORMATION)[0];
        $copy_id = $copy->id;
        $copy_path = $copy->getPath();

        $this->app->disableAccessControl();
        $this->app->repo('File')->find($art->id)->delete(true);
        $this->app->enableAccessControl();

        $this->assertNull($this->app->repo('File')->find($copy_id));
        $this->assertFileDoesNotExist($copy_path);
    }

    function testArteIlegivelVaiParaOLog()
    {
        foreach (['ausente' => null, 'corrompida' => 'não é imagem'] as $case => $content) {
            $art = $this->cenarioComArte(50, 40);
            $path = $this->app->repo('File')->find($art->id)->getPath();
            $content === null ? unlink($path) : file_put_contents($path, $content);
            $log = $this->capturarLog();

            $this->assertSame(200, $this->baixarComoInscrito()->getStatusCode(), $case);

            $this->assertTrue($log->hasErrorThatContains("imagem {$art->id} "), $case);
        }
    }

    function testArteQueNaoFoiReduzidaVaiParaOLog()
    {
        $art = $this->cenarioComArte(4200, 2970);
        $operations = $this->app->getRegisteredImageTransformation(Plugin::BACKGROUND_TRANSFORMATION);
        $log = $this->capturarLog();

        $this->app->registerImageTransformation(Plugin::BACKGROUND_TRANSFORMATION, '');
        try {
            $this->assertSame(200, $this->baixarComoInscrito()->getStatusCode());
        } finally {
            $this->app->registerImageTransformation(Plugin::BACKGROUND_TRANSFORMATION, $operations);
        }

        $this->assertTrue($log->hasWarningThatContains("imagem {$art->id} "));
    }

    function testCopiaReduzidaAusenteUsaAOriginal()
    {
        $art = $this->cenarioComArte(4200, 2970);
        $this->baixarComoInscrito();
        unlink($this->copias($art, Plugin::BACKGROUND_TRANSFORMATION)[0]->getPath());
        $log = $this->capturarLog();

        $response = $this->baixarComoInscrito();

        $this->assertSame(200, $response->getStatusCode());
        $this->assertStringContainsString('/Subtype /Image', (string) $response->getBody());
        $this->assertTrue($log->hasWarningThatContains("imagem {$art->id} "));
    }

    function testArteNormalNaoGeraLog()
    {
        $this->cenarioComArte(4200, 2970);
        $log = $this->capturarLog();

        $this->assertSame(200, $this->baixarComoInscrito()->getStatusCode());

        $messages = array_filter(array_column($log->getRecords(), 'message'), fn($message) => str_contains($message, 'CertificateIssuer'));
        $this->assertSame([], $messages);
    }

    private function cenarioComArte(int $width, int $height): File
    {
        $this->cenario();
        $art = $this->enviarImagem(Plugin::FILE_GROUP, $width, $height);
        $this->publicar();

        return $art;
    }

    private function baixarComoInscrito(): \Psr\Http\Message\ResponseInterface
    {
        $this->login($this->inscrito);

        return $this->executar($this->requestFactory->GET(Plugin::CONTROLLER, 'download', [$this->registration->id]));
    }

    /** @return File[] */
    private function copias(File $original, string $transformation): array
    {
        return $this->app->repo('OpportunityFile')->findBy(['parent' => $original->id, 'group' => "img:{$transformation}"]);
    }
}
