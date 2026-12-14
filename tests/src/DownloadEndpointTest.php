<?php

namespace Tests\CertificateIssuer;

use CertificateIssuer\Plugin;

/** Rotas de download e prévia do certificado. */
class DownloadEndpointTest extends TestCase
{
    protected function baixar(string $action, int $id): \Psr\Http\Message\ResponseInterface
    {
        return $this->executar($this->requestFactory->GET(Plugin::CONTROLLER, $action, [$id]));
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

        $this->assertSame(401, $this->baixar('download', $this->registration->id)->getStatusCode());
        $this->assertSame(401, $this->baixar('preview', $this->opportunity->id)->getStatusCode());
    }

    function testInscricaoOuOportunidadeInexistenteRecebe404()
    {
        $this->cenario();

        $this->login($this->gestor);

        $this->assertSame(404, $this->baixar('download', 999999999)->getStatusCode());
        $this->assertSame(404, $this->baixar('preview', 999999999)->getStatusCode());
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

    function testAbaDeDownloadNaPaginaDaInscricao()
    {
        $this->cenario();
        $this->publicar();

        $this->login($this->inscrito);
        $html = (string) $this->executar($this->requestFactory->GET('registration', 'view', [$this->registration->id]))->getBody();

        $this->assertStringContainsString('certificate-issuer-download', $html);
        $this->assertStringContainsString("certificate-issuer/download/{$this->registration->id}", $html);
    }

    function testAbaOcultaAntesDaPublicacao()
    {
        $this->cenario();

        $this->login($this->inscrito);
        $html = (string) $this->executar($this->requestFactory->GET('registration', 'view', [$this->registration->id]))->getBody();

        $this->assertStringNotContainsString('certificate-issuer-download', $html);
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
}
