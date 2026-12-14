<?php

namespace Tests\CertificateIssuer;

use CertificateIssuer\Plugin;
use CertificateIssuer\Services\Layout;
use CertificateIssuer\Services\PdfRenderer;
use CertificateIssuer\Services\RegistrationData;
use MapasCulturais\App;
use Tests\Traits\RequestFactory;

/** Rotas de download e prévia do certificado. */
class DownloadEndpointTest extends TestCase
{
    use RequestFactory;

    protected function baixar(string $action, int $id): \Psr\Http\Message\ResponseInterface
    {
        $app = App::i();
        $app->reset();

        $app->run($this->requestFactory->GET(Plugin::CONTROLLER, $action, [$id]), false);

        return $app->response;
    }

    function testInscritoBaixaOPdf()
    {
        $this->cenario(['fileName' => 'certificado-{inscricao.numero}']);
        $this->publicar();

        $this->login($this->inscrito);
        $response = $this->baixar('download', $this->registration->id);

        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame('application/pdf', $response->getHeaderLine('Content-Type'));
        $this->assertStringContainsString("certificado-{$this->registration->number}.pdf", $response->getHeaderLine('Content-Disposition'));
        $this->assertStringStartsWith('%PDF', (string) $response->getBody());
    }

    function testOutroUsuarioRecebe403()
    {
        $this->cenario();
        $this->publicar();

        $this->login($this->userDirector->createUser());

        $this->assertSame(403, $this->baixar('download', $this->registration->id)->getStatusCode());
    }

    function testVisitanteNaoBaixa()
    {
        $this->cenario();
        $this->publicar();

        $this->logout();

        $this->assertNotSame(200, $this->baixar('download', $this->registration->id)->getStatusCode());
    }

    function testInscricaoInexistenteRecebe404()
    {
        $this->cenario();

        $this->login($this->gestor);

        $this->assertSame(404, $this->baixar('download', 999999999)->getStatusCode());
    }

    function testPreviaSoParaOGestor()
    {
        $this->cenario();

        $this->login($this->gestor);
        $this->assertSame(200, $this->baixar('preview', $this->opportunity->id)->getStatusCode());

        $this->login($this->inscrito);
        $this->assertSame(403, $this->baixar('preview', $this->opportunity->id)->getStatusCode());
    }

    function testGestorBaixaAntesDaPublicacao()
    {
        $this->cenario();

        $this->login($this->gestor);
        $this->assertFalse($this->gestor->is('admin'));

        $response = $this->baixar('download', $this->registration->id);

        $this->assertSame(200, $response->getStatusCode());
        $this->assertStringStartsWith('%PDF', (string) $response->getBody());
    }

    function testGestorDeOutraOportunidadeRecebe403()
    {
        $this->cenario();
        $other = $this->gestor;
        $other_opportunity = $this->opportunity;

        $this->cenario();
        $this->publicar();

        $this->login($other);
        $this->assertSame(200, $this->baixar('preview', $other_opportunity->id)->getStatusCode());
        $this->assertSame(403, $this->baixar('preview', $this->opportunity->id)->getStatusCode());
        $this->assertSame(403, $this->baixar('download', $this->registration->id)->getStatusCode());
    }

    function testHtmlDoPdfTrazOsDadosDaInscricao()
    {
        $this->cenario();

        $config = Layout::normalize($this->opportunity->getMetadata(Plugin::METADATA));
        $html = (new PdfRenderer())->html($config, RegistrationData::values($this->finalRegistration->refreshed()));

        $this->assertStringContainsString(self::RAZAO_SOCIAL . ' - CNPJ 11.222.333/0001-81', $html);
    }

    function testMaisLinhasPermitemFonteMaior()
    {
        $texto = str_repeat('Razão social muito longa ', 8);

        $this->assertGreaterThan(
            $this->tamanhoDaFonte(['text' => $texto, 'fontSize' => 30, 'fit' => true, 'maxLines' => 1]),
            $this->tamanhoDaFonte(['text' => $texto, 'fontSize' => 30, 'fit' => true, 'maxLines' => 2])
        );
    }

    function testTextoLongoQuebraDentroDoBloco()
    {
        $html = (new PdfRenderer())->html(
            Layout::normalize(['blocks' => [['text' => '{x}', 'fit' => true, 'maxLines' => 2]]]),
            ['x' => str_repeat('palavra ', 60)]
        );

        $this->assertStringNotContainsString('nowrap', $html);
    }

    function testFonteReduzParaCaberEmUmaLinha()
    {
        $curto = $this->tamanhoDaFonte(['text' => 'Curto', 'fontSize' => 30, 'fit' => true]);
        $longo = $this->tamanhoDaFonte(['text' => str_repeat('Razão social muito longa ', 8), 'fontSize' => 30, 'fit' => true]);

        $this->assertSame(30.0, $curto);
        $this->assertLessThan(30.0, $longo);
        $this->assertGreaterThanOrEqual(PdfRenderer::MIN_FIT_SIZE, $longo);
    }

    function testAbaDeDownloadNaPaginaDaInscricao()
    {
        $this->cenario();
        $this->publicar();

        $this->login($this->inscrito);
        $app = App::i();
        $app->reset();
        $app->run($this->requestFactory->GET('registration', 'view', [$this->registration->id]), false);
        $html = (string) $app->response->getBody();

        $this->assertStringContainsString('certificate-issuer-download', $html);
        $this->assertStringContainsString("certificate-issuer/download/{$this->registration->id}", $html);
    }

    function testAbaOcultaAntesDaPublicacao()
    {
        $this->cenario();

        $this->login($this->inscrito);
        $app = App::i();
        $app->reset();
        $app->run($this->requestFactory->GET('registration', 'view', [$this->registration->id]), false);

        $this->assertStringNotContainsString('certificate-issuer-download', (string) $app->response->getBody());
    }

    function testAssinaturaEImagemNoHtml()
    {
        $image = sys_get_temp_dir() . '/certificate-issuer-teste-' . uniqid() . '.png';
        $gd = imagecreatetruecolor(300, 100);
        imagepng($gd, $image);
        imagedestroy($gd);

        $config = Layout::normalize(['blocks' => [
            ['type' => 'signature', 'name' => '<b>{agente.nome}</b>', 'role' => "Cargo\nSegunda linha", 'fileId' => 7, 'lineThickness' => 1.5],
            ['type' => 'image', 'fileId' => 7, 'width' => 10, 'keepRatio' => false, 'height' => 20],
            ['type' => 'image', 'fileId' => 99],
        ]]);

        $html = (new PdfRenderer())->html($config, ['agente.nome' => 'Fulana'], null, null, [7 => $image]);

        $this->assertStringContainsString('&lt;b&gt;Fulana&lt;/b&gt;', $html);
        $this->assertStringContainsString('Cargo<br>Segunda linha', $html);
        $this->assertStringContainsString('border-top: 1.5pt solid', $html);
        $this->assertSame(2, substr_count($html, 'data:image/png;base64,'));
        $this->assertStringContainsString('width: 29.7mm; height: 42mm;', $html);

        @unlink($image);
    }

    function testFonteDoPackNoPdf()
    {
        $config = Layout::normalize(['blocks' => [['text' => 'Olá Montserrat', 'fontFamily' => 'Montserrat', 'bold' => true]]]);

        $pdf = (new PdfRenderer())->render($config, []);

        $this->assertStringStartsWith('%PDF', $pdf);
        $this->assertMatchesRegularExpression('/BaseFont\s*\/[A-Z]{6}\+Montserrat/', $pdf);
    }

    function testInscritoRecebeAImagemPrivadaNoPdf()
    {
        $this->cenario();
        $image = $this->enviarImagem(Plugin::IMAGES_GROUP);

        $this->app->disableAccessControl();
        $this->configurar(['blocks' => [['type' => 'image', 'fileId' => $image->id]]]);
        $this->app->enableAccessControl();
        $this->publicar();

        $this->login($this->inscrito);
        $this->assertFalse($this->app->repo('File')->find($image->id)->canUser('view'));

        $response = $this->baixar('download', $this->registration->id);

        $this->assertSame(200, $response->getStatusCode());
        $this->assertStringContainsString('/Subtype /Image', (string) $response->getBody());
    }

    function testImagemDeOutraOportunidadeNaoEntra()
    {
        $this->cenario();
        $image = $this->enviarImagem(Plugin::IMAGES_GROUP);

        $this->cenario(['blocks' => [['type' => 'image', 'fileId' => $image->id]]]);
        $this->publicar();

        $this->login($this->inscrito);
        $response = $this->baixar('download', $this->registration->id);

        $this->assertSame(200, $response->getStatusCode());
        $this->assertFileExists($this->app->repo('File')->find($image->id)->getPath());
        $this->assertStringNotContainsString('/Subtype /Image', (string) $response->getBody());
    }

    function testAlturaDaLinhaNoPdfSegueOTamanhoDaFonte()
    {
        foreach (['Montserrat', 'DejaVu Sans', 'Great Vibes'] as $font) {
            $config = Layout::normalize(['blocks' => [[
                'text' => "Linha um\nLinha dois\nLinha três", 'fontFamily' => $font, 'fontSize' => 20, 'lineHeight' => 1.5,
            ]]]);

            $pdf = (new PdfRenderer())->render($config, []);

            $this->assertEqualsWithDelta([30.0, 30.0], $this->distanciasEntreLinhas($pdf), 0.5, $font);
        }
    }

    /** Tamanho da fonte, em pt, que o bloco de texto recebe no certificado. */
    private function tamanhoDaFonte(array $block): float
    {
        $html = (new PdfRenderer())->html(Layout::normalize(['blocks' => [$block]]), []);
        $this->assertSame(1, preg_match('/class="block" style="[^"]*font-size: ([\d.]+)pt/', $html, $match));

        return (float) $match[1];
    }

    /** Distâncias verticais entre as linhas de texto do PDF, em pt. */
    private function distanciasEntreLinhas(string $pdf): array
    {
        preg_match_all('/stream\r?\n(.*?)endstream/s', $pdf, $streams);
        $ys = [];
        foreach ($streams[1] as $stream) {
            $content = @gzuncompress($stream) ?: $stream;
            preg_match_all('/BT [\d.]+ ([\d.]+) Td/', $content, $positions);
            $ys = array_merge($ys, array_map('floatval', $positions[1]));
        }
        $distances = [];
        for ($i = 1; $i < count($ys); $i++) {
            $distances[] = round($ys[$i - 1] - $ys[$i], 2);
        }
        return $distances;
    }
}
