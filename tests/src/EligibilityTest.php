<?php

namespace Tests\CertificateIssuer;

use CertificateIssuer\Services\IssuingPhase;
use MapasCulturais\Entities\Opportunity;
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

    function testFaseEscolhidaLiberaSemAPublicacaoFinal()
    {
        $this->cenario(fase_intermediaria: true);
        $this->escolherFase($this->middlePhase);
        $this->login($this->inscrito);
        $eligibility = $this->plugin()->eligibility();

        $this->assertFalse($eligibility->canDownload($this->inscricao()));

        $this->publicar($this->middlePhase);

        $this->assertTrue($eligibility->canDownload($this->inscricao()));
        $this->assertTrue($eligibility->canDownload($this->middleRegistration->refreshed()));
    }

    function testFaseExtraSeguraOCertificadoDepoisDaPublicacaoFinal()
    {
        $this->cenario(fase_intermediaria: true);
        $this->tornarPrestacao();
        $this->escolherFase($this->middlePhase);
        $this->publicar();
        $this->login($this->inscrito);
        $eligibility = $this->plugin()->eligibility();

        $this->assertFalse($eligibility->canDownload($this->inscricao()));

        $this->publicar($this->middlePhase);

        $this->assertTrue($eligibility->canDownload($this->inscricao()));
        $this->assertTrue($eligibility->canDownload($this->finalRegistration->refreshed()));
    }

    function testFaseExtraNaoMudaOPadrao()
    {
        $this->cenario(fase_intermediaria: true);
        $this->tornarPrestacao();
        $this->publicar();
        $this->login($this->inscrito);

        $this->assertTrue($this->plugin()->eligibility()->canDownload($this->inscricao()));
    }

    function testValeOStatusDaFaseEscolhida()
    {
        $this->cenario(fase_intermediaria: true);
        $this->escolherFase($this->middlePhase);
        $this->app->disableAccessControl();
        $this->middleRegistration = $this->middleRegistration->refreshed();
        $this->middleRegistration->setStatus(Registration::STATUS_NOTAPPROVED);
        $this->middleRegistration->save(true);
        $this->app->enableAccessControl();
        $this->publicar();
        $this->publicar($this->middlePhase);
        $this->login($this->inscrito);

        $this->assertFalse($this->plugin()->eligibility()->canDownload($this->inscricao()));

        $this->login($this->gestor);
        $this->configurar();
        $this->liberar();
        $this->login($this->inscrito);

        $this->assertTrue($this->plugin()->eligibility()->canDownload($this->inscricao()));
    }

    function testPrimeiraFaseValeParaAEmissao()
    {
        $this->cenario(criar_final: false);
        $this->escolherFase($this->opportunity);
        $this->publicar($this->opportunity);
        $this->login($this->inscrito);

        $this->assertTrue($this->plugin()->eligibility()->canDownload($this->inscricao()));
    }

    function testFaseDeOutraOportunidadeNaoLibera()
    {
        $this->cenario();
        $this->publicar();
        $outra = $this->lastPhase;

        $this->cenario();
        $this->escolherFase($outra);
        $this->publicar();
        $this->login($this->inscrito);

        $this->assertNull(IssuingPhase::find($this->opportunity, $outra->id));
        $this->assertFalse($this->plugin()->eligibility()->canDownload($this->inscricao()));
    }

    function testExecucaoLiberaComUmPedidoNoStatus()
    {
        $this->cenario();
        $execucao = $this->faseDeExecucao([Registration::STATUS_NOTAPPROVED, Registration::STATUS_APPROVED, Registration::STATUS_DRAFT]);
        $this->publicar();
        $this->login($this->inscrito);
        $eligibility = $this->plugin()->eligibility();

        $this->assertContains($execucao->id, array_column(IssuingPhase::options($this->opportunity), 'value'));
        $this->assertFalse($eligibility->canDownload($this->inscricao()));

        $this->publicar($execucao);

        $this->assertTrue($eligibility->canDownload($this->inscricao()));
    }

    function testExecucaoSemPedidoNoStatusNaoLibera()
    {
        foreach ([[], [Registration::STATUS_DRAFT, Registration::STATUS_SENT, Registration::STATUS_NOTAPPROVED]] as $statuses) {
            $this->cenario();
            $execucao = $this->faseDeExecucao($statuses);
            $this->publicar();
            $this->publicar($execucao);
            $this->login($this->inscrito);

            $this->assertFalse($this->plugin()->eligibility()->canDownload($this->inscricao()));
        }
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

    /** Fase de execução que vale para a emissão, com um pedido da inscrição em cada status. */
    private function faseDeExecucao(array $statuses): Opportunity
    {
        $this->login($this->gestor);
        $phase = $this->opportunityBuilder->addExecutionPhase()->save()->getInstance();
        $this->opportunity = $this->opportunity->refreshed();

        $this->app->disableAccessControl();
        foreach ($statuses as $status) {
            $request = new Registration();
            $request->opportunity = $phase;
            $request->owner = $this->registration->owner;
            $request->number = $this->registration->number;
            $request->previousPhaseRegistrationId = $this->finalRegistration->id;
            $request->save(true);
            $request->setStatus($status);
            $request->save(true);
        }
        $this->app->enableAccessControl();

        $this->escolherFase($phase);

        return $phase;
    }
}
