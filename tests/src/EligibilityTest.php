<?php

namespace Tests\CertificateIssuer;

use MapasCulturais\Entities\Registration;

/** Quem configura o certificado, quem tem e quem pode baixá-lo. */
class EligibilityTest extends TestCase
{
    function testInscritoNaoBaixaAntesDaPublicacao()
    {
        $this->cenario();

        $this->login($this->inscrito);

        $this->assertFalse($this->plugin()->eligibility()->canDownload($this->inscricao()));
    }

    function testInscritoSelecionadoBaixaDepoisDaPublicacao()
    {
        $this->cenario();
        $this->publicar();

        $this->login($this->inscrito);

        $this->assertTrue($this->plugin()->eligibility()->canDownload($this->inscricao()));
        $this->assertTrue($this->plugin()->eligibility()->canDownload($this->finalRegistration->refreshed()));
    }

    function testStatusForaDaConfiguracaoNaoTemCertificado()
    {
        $this->cenario(final_status: Registration::STATUS_WAITLIST);
        $this->publicar();

        $this->login($this->inscrito);

        $this->assertFalse($this->plugin()->eligibility()->canDownload($this->inscricao()));
    }

    function testStatusConfiguradoAlemDoSelecionado()
    {
        $this->cenario(['statuses' => [Registration::STATUS_APPROVED, Registration::STATUS_WAITLIST]], Registration::STATUS_WAITLIST);
        $this->publicar();

        $this->login($this->inscrito);

        $this->assertTrue($this->plugin()->eligibility()->canDownload($this->inscricao()));
    }

    function testOutroUsuarioNaoBaixa()
    {
        $this->cenario();
        $this->publicar();

        $this->login($this->userDirector->createUser());

        $this->assertFalse($this->plugin()->eligibility()->canDownload($this->inscricao()));
    }

    function testCertificadoDesabilitadoNinguemBaixa()
    {
        $this->cenario(['enabled' => false]);
        $this->publicar();

        $this->login($this->inscrito);
        $this->assertFalse($this->plugin()->eligibility()->canDownload($this->inscricao()));

        $this->login($this->gestor);
        $this->assertFalse($this->plugin()->eligibility()->canDownload($this->inscricao()));
    }

    function testSemBlocosNaoTemCertificado()
    {
        $this->cenario(['blocks' => []]);
        $this->publicar();

        $this->login($this->inscrito);

        $this->assertFalse($this->plugin()->eligibility()->canDownload($this->inscricao()));
    }

    function testConfiguracaoGravadaSaneada()
    {
        $this->cenario(['blocks' => [['text' => 'Olá', 'color' => 'red;x', 'fontSize' => 999]]]);

        $raw = $this->app->conn->fetchOne(
            'SELECT value FROM opportunity_meta WHERE object_id = ? AND key = ?',
            [$this->opportunity->id, \CertificateIssuer\Plugin::METADATA]
        );
        $saved = json_decode($raw, true);

        $this->assertSame('#000000', $saved['blocks'][0]['color']);
        $this->assertSame(120.0, (float) $saved['blocks'][0]['fontSize']);
        $this->assertSame('landscape', $saved['orientation']);
    }

    function testEliminadoAntesDaFaseFinalNaoBaixa()
    {
        $this->cenario(criar_final: false);
        $this->publicar();

        $this->login($this->inscrito);

        $this->assertFalse($this->plugin()->eligibility()->canDownload($this->inscricao()));
    }

    function testInscricaoDaFaseIntermediariaBaixaPeloResultadoFinal()
    {
        $this->cenario(fase_intermediaria: true);
        $this->publicar();

        $phase_ids = array_map(fn($phase) => $phase->id, $this->opportunity->refreshed()->allPhases);
        $this->assertSame([$this->opportunity->id, $this->middlePhase->id, $this->lastPhase->id], $phase_ids);

        $this->login($this->inscrito);

        $eligibility = $this->plugin()->eligibility();
        $this->assertTrue($eligibility->canDownload($this->inscricao()));
        $this->assertTrue($eligibility->canDownload($this->middleRegistration->refreshed()));
        $this->assertTrue($eligibility->canDownload($this->finalRegistration->refreshed()));
    }

    function testFaseIntermediariaSemResultadoFinalNaoBaixa()
    {
        $this->cenario(fase_intermediaria: true, criar_final: false);
        $this->publicar();

        $this->login($this->inscrito);

        $this->assertFalse($this->plugin()->eligibility()->canDownload($this->middleRegistration->refreshed()));
    }

    function testSemStatusConfiguradoNinguemTemCertificado()
    {
        $this->cenario(['statuses' => []]);
        $this->publicar();

        $this->login($this->inscrito);

        $this->assertFalse($this->plugin()->eligibility()->canDownload($this->inscricao()));
    }

    function testGestorConfereAntesDaPublicacao()
    {
        $this->cenario();

        $this->login($this->gestor);

        $this->assertTrue($this->plugin()->eligibility()->canDownload($this->inscricao()));
    }

    function testSoOGestorDaOportunidadeLiberadaConfigura()
    {
        $this->cenario();
        $other = $this->gestor;
        $this->cenario();
        $eligibility = $this->plugin()->eligibility();

        $this->login($this->gestor);
        $this->assertTrue($eligibility->canConfigure($this->opportunity));
        $this->assertTrue($eligibility->canConfigure($this->lastPhase));

        foreach ([$other, $this->inscrito] as $user) {
            $this->login($user);
            $this->assertFalse($eligibility->canConfigure($this->opportunity));
        }

        $this->logout();
        $this->assertFalse($eligibility->canConfigure($this->opportunity));

        $this->app->disableAccessControl();
        $this->plugin()->access()->setAllowed($this->opportunity, false);
        $this->app->enableAccessControl();
        $this->login($this->gestor);
        $this->assertFalse($eligibility->canConfigure($this->opportunity));
    }
}
