<?php

namespace Tests\CertificateIssuer;

use CertificateIssuer\Plugin;
use Doctrine\DBAL\Logging\SQLLogger;
use MapasCulturais\Entities\Opportunity;
use MapasCulturais\Exceptions\PermissionDenied;
use MapasCulturais\Exceptions\WorkflowRequest;

/** Liberação do certificado por oportunidade, feita pelo saasSuperAdmin no painel. */
class AccessTest extends TestCase
{
    private function superAdmin(): \MapasCulturais\Entities\User
    {
        return $this->userDirector->createUser('saasSuperAdmin');
    }

    private function oportunidade(): Opportunity
    {
        return $this->app->repo('Opportunity')->find($this->opportunity->id);
    }

    private function liberadaNoBanco(): bool
    {
        return (bool) $this->app->conn->fetchOne(
            "SELECT 1 FROM opportunity_meta WHERE object_id = ? AND key = ? AND value = '1'",
            [$this->opportunity->id, Plugin::ALLOWED_METADATA]
        );
    }

    private function revogarComoSistema(): void
    {
        $this->app->disableAccessControl();
        $this->plugin()->access()->setAllowed($this->oportunidade(), false);
        $this->app->enableAccessControl();
    }

    function testCenarioPadraoVemLiberado()
    {
        $this->cenario();

        $this->assertTrue($this->plugin()->access()->isAllowed($this->oportunidade()));
    }

    function testAbaDeConfiguracaoSoNaOportunidadeLiberada()
    {
        $this->cenario();
        $this->login($this->gestor);

        $html = (string) $this->executar($this->requestFactory->GET('opportunity', 'edit', [$this->opportunity->id]))->getBody();
        $this->assertStringContainsString('<certificate-issuer-config :entity', $html);

        $this->revogarComoSistema();
        $this->login($this->gestor);

        $html = (string) $this->executar($this->requestFactory->GET('opportunity', 'edit', [$this->opportunity->id]))->getBody();
        $this->assertStringNotContainsString('<certificate-issuer-config :entity', $html);
    }

    function testSemLiberacaoNaoHaPreviaNemDownload()
    {
        $this->cenario();
        $this->publicar();
        $this->revogarComoSistema();

        $this->login($this->gestor);
        $this->assertSame(403, $this->executar($this->requestFactory->GET(Plugin::CONTROLLER, 'preview', [$this->opportunity->id]))->getStatusCode());

        $this->login($this->inscrito);
        $this->assertSame(403, $this->executar($this->requestFactory->GET(Plugin::CONTROLLER, 'download', [$this->registration->id]))->getStatusCode());
        $this->assertFalse($this->plugin()->eligibility()->canDownload($this->inscricao()));
    }

    function testConfiguracaoFicaGuardadaAoRevogar()
    {
        $this->cenario(['fileName' => 'guardado']);
        $this->revogarComoSistema();

        $this->app->disableAccessControl();
        $this->plugin()->access()->setAllowed($this->oportunidade(), true);
        $this->app->enableAccessControl();

        $this->assertSame('guardado', $this->plugin()->eligibility()->config($this->oportunidade())['fileName']);
    }

    function testGestorNaoAlteraALiberacao()
    {
        $this->cenario();
        $this->login($this->gestor);

        $this->expectException(PermissionDenied::class);
        $this->plugin()->access()->setAllowed($this->oportunidade(), false);
    }

    function testDonoNaoRevogaPelaEntidade()
    {
        $this->cenario();
        $this->login($this->gestor);

        $opportunity = $this->oportunidade();
        $opportunity->setMetadata(Plugin::ALLOWED_METADATA, null);

        try {
            $opportunity->save(true);
            $this->fail('A revogação pelo dono deveria ser recusada.');
        } catch (PermissionDenied) {
        }

        $this->assertTrue($this->liberadaNoBanco());
    }

    function testDonoNaoRevogaPelaApi()
    {
        $this->cenario();
        $this->login($this->gestor);

        $response = $this->executar($this->requestFactory->PATCH_entity($this->oportunidade(), [Plugin::ALLOWED_METADATA => false]));

        $this->assertSame(403, $response->getStatusCode());
        $this->assertTrue($this->liberadaNoBanco());
    }

    function testDonoNaoRevogaJuntoComPedidoDeTrocaDeDono()
    {
        $this->cenario();
        $outro = $this->userDirector->createUser();
        $this->login($this->gestor);

        $opportunity = $this->oportunidade();
        $opportunity->setMetadata(Plugin::ALLOWED_METADATA, null);
        $opportunity->setOwner($this->app->repo('Agent')->find($outro->profile->id));

        try {
            $opportunity->save(true);
            $this->fail('A troca de dono deveria gerar um pedido.');
        } catch (WorkflowRequest) {
        }

        $this->assertTrue($this->liberadaNoBanco());
    }

    function testGestorNaoSeLibera()
    {
        $this->cenario();
        $this->revogarComoSistema();

        $this->login($this->gestor);
        $opportunity = $this->oportunidade();
        $opportunity->setMetadata(Plugin::ALLOWED_METADATA, true);
        $opportunity->save(true);

        $this->app->em->clear();
        $this->assertFalse($this->plugin()->access()->isAllowed($this->oportunidade()));
    }

    function testNovaOportunidadeDoGestorNasceSemLiberacao()
    {
        $this->cenario();
        $this->login($this->gestor);

        $nova = $this->opportunityBuilder
            ->reset(owner: $this->gestor->profile, owner_entity: $this->gestor->profile)
            ->fillRequiredProperties()
            ->save()
            ->getInstance();
        $nova->setMetadata(Plugin::ALLOWED_METADATA, true);
        $nova->save(true);

        $this->app->em->clear();
        $this->assertFalse($this->plugin()->access()->isAllowed($this->app->repo('Opportunity')->find($nova->id)));
    }

    function testPainelSoParaSaasSuperAdmin()
    {
        $this->cenario();

        $this->login($this->gestor);
        $this->assertSame(403, $this->executar($this->requestFactory->GET('panel', Plugin::PANEL))->getStatusCode());

        $this->login($this->superAdmin());
        $response = $this->executar($this->requestFactory->GET('panel', Plugin::PANEL));
        $this->assertSame(200, $response->getStatusCode());
        $this->assertStringContainsString('certificate-issuer-access', (string) $response->getBody());
    }

    function testVisitanteNaoUsaOPainelNemAsRotasDeLiberacao()
    {
        $this->cenario();
        $this->logout();

        $this->assertSame(401, $this->executar($this->requestFactory->GET('panel', Plugin::PANEL))->getStatusCode());
        $this->assertSame(401, $this->executar($this->requestFactory->POST(Plugin::ACCESS_CONTROLLER, 'revoke', [], ['opportunity' => $this->opportunity->id]))->getStatusCode());
        $this->assertTrue($this->liberadaNoBanco());
    }

    function testItemDoMenuSoParaSaasSuperAdmin()
    {
        foreach (['admin' => false, 'superAdmin' => false, 'saasAdmin' => false, 'saasSuperAdmin' => true] as $role => $visible) {
            $this->login($this->userDirector->createUser($role));

            $nav = ['admin' => ['items' => []]];
            $this->app->applyHook('panel.nav', [&$nav]);
            $items = array_column($nav['admin']['items'], null, 'route');

            $this->assertSame($visible, $items['panel/' . Plugin::PANEL]['condition'](), $role);
        }
    }

    function testSaasSuperAdminLiberaERevogaPeloPainel()
    {
        $this->cenario();
        $this->revogarComoSistema();
        $this->login($this->superAdmin());

        $response = $this->executar($this->requestFactory->POST(Plugin::ACCESS_CONTROLLER, 'allow', [], ['opportunity' => $this->opportunity->id]));
        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame($this->opportunity->id, json_decode((string) $response->getBody(), true)['id']);
        $this->app->em->clear();
        $this->assertTrue($this->plugin()->access()->isAllowed($this->oportunidade()));
        $this->assertContains($this->opportunity->id, array_column($this->plugin()->access()->allowedOpportunities(), 'id'));

        $response = $this->executar($this->requestFactory->POST(Plugin::ACCESS_CONTROLLER, 'revoke', [], ['opportunity' => $this->opportunity->id]));
        $this->assertSame(200, $response->getStatusCode());
        $this->app->em->clear();
        $this->assertFalse($this->plugin()->access()->isAllowed($this->oportunidade()));
        $this->assertNotContains($this->opportunity->id, array_column($this->plugin()->access()->allowedOpportunities(), 'id'));
    }

    function testListaDeLiberadasNaoConsultaPorOportunidade()
    {
        $this->cenario();
        $first = $this->opportunity->id;
        $one = $this->consultasDaLista();

        $this->cenario();
        $this->cenario();

        $this->assertSame($one, $this->consultasDaLista());

        $items = $this->plugin()->access()->allowedOpportunities();
        $this->assertCount(3, $items);
        $this->assertSame($this->opportunity->id, $items[0]['id']);
        $this->assertSame($first, $items[2]['id']);
        $this->assertSame($this->gestor->profile->name, $items[0]['ownerName']);
    }

    /** Número de consultas ao banco para montar a lista de liberadas. */
    private function consultasDaLista(): int
    {
        $logger = new class implements SQLLogger {
            public int $count = 0;

            function startQuery($sql, ?array $params = null, ?array $types = null)
            {
                $this->count++;
            }

            function stopQuery()
            {
            }
        };

        $this->app->em->clear();
        $configuration = $this->app->em->getConnection()->getConfiguration();
        $original = $configuration->getSQLLogger();
        $configuration->setSQLLogger($logger);

        try {
            $this->plugin()->access()->allowedOpportunities();
        } finally {
            $configuration->setSQLLogger($original);
        }

        return $logger->count;
    }

    function testLiberacaoValeParaAOportunidadePrincipal()
    {
        $this->cenario();
        $this->revogarComoSistema();
        $this->login($this->superAdmin());

        $this->executar($this->requestFactory->POST(Plugin::ACCESS_CONTROLLER, 'allow', [], ['opportunity' => $this->lastPhase->id]));

        $this->app->em->clear();
        $this->assertTrue($this->plugin()->access()->isAllowed($this->oportunidade()));
        $this->assertTrue($this->plugin()->access()->isAllowed($this->app->repo('Opportunity')->find($this->lastPhase->id)));
    }

    function testGestorNaoUsaAsRotasDeLiberacao()
    {
        $this->cenario();
        $this->revogarComoSistema();
        $this->login($this->gestor);

        $this->assertSame(403, $this->executar($this->requestFactory->POST(Plugin::ACCESS_CONTROLLER, 'allow', [], ['opportunity' => $this->opportunity->id]))->getStatusCode());
        $this->app->em->clear();
        $this->assertFalse($this->plugin()->access()->isAllowed($this->oportunidade()));
    }

    function testGestorNaoRevogaPelaRota()
    {
        $this->cenario();
        $this->login($this->gestor);

        $this->assertSame(403, $this->executar($this->requestFactory->POST(Plugin::ACCESS_CONTROLLER, 'revoke', [], ['opportunity' => $this->opportunity->id]))->getStatusCode());
        $this->assertTrue($this->liberadaNoBanco());
    }

    function testOportunidadeInexistenteRecebe404()
    {
        $this->cenario();
        $this->login($this->superAdmin());

        $this->assertSame(404, $this->executar($this->requestFactory->POST(Plugin::ACCESS_CONTROLLER, 'allow', [], ['opportunity' => 999999999]))->getStatusCode());
    }

    /** Formulário enviado de outro site, sem os cabeçalhos da tela. */
    function testRotasDeLiberacaoRecusamPedidoForaDaTela()
    {
        $this->cenario();
        $this->login($this->superAdmin());

        $revogar = $this->requestFactory->POST(Plugin::ACCESS_CONTROLLER, 'revoke', [], ['opportunity' => $this->opportunity->id], ajax: false);
        $this->assertSame(400, $this->executar($revogar)->getStatusCode());
        $this->assertTrue($this->liberadaNoBanco());

        $this->revogarComoSistema();
        $liberar = $this->requestFactory->POST(Plugin::ACCESS_CONTROLLER, 'allow', [], ['opportunity' => $this->opportunity->id], ajax: false);
        $this->assertSame(400, $this->executar($liberar)->getStatusCode());
        $this->assertFalse($this->liberadaNoBanco());
    }
}
