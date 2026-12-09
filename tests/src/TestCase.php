<?php

namespace Tests\CertificateIssuer;

use CertificateIssuer\Plugin;
use MapasCulturais\Entities\Opportunity;
use MapasCulturais\Entities\Registration;
use MapasCulturais\Entities\User;
use Tests\Builders\PhasePeriods\Open;
use Tests\Traits\OpportunityBuilder;
use Tests\Traits\RegistrationDirector;
use Tests\Traits\UserDirector;

/** Base dos testes do plugin: oportunidade com formulário, inscrição e fase final. */
abstract class TestCase extends \Tests\Abstract\TestCase
{
    use OpportunityBuilder;
    use RegistrationDirector;
    use UserDirector;

    const RAZAO_SOCIAL = 'Associação Cultural de Teste';

    const CNPJ = '11222333000181';

    protected User $gestor;

    protected Opportunity $opportunity;

    protected Opportunity $lastPhase;

    /** Inscrição na primeira fase. */
    protected Registration $registration;

    /** A mesma inscrição na fase final. */
    protected Registration $finalRegistration;

    protected User $inscrito;

    protected string $fieldRazao;

    protected string $fieldCnpj;

    /** Monta a oportunidade, a inscrição selecionada e a configuração do certificado. */
    protected function cenario(array $config = [], int $final_status = Registration::STATUS_APPROVED): void
    {
        $this->gestor = $this->userDirector->createUser('admin');
        $this->login($this->gestor);

        $this->opportunity = $this->opportunityBuilder
            ->reset(owner: $this->gestor->profile, owner_entity: $this->gestor->profile)
            ->fillRequiredProperties()
            ->save()
            ->firstPhase()
                ->setRegistrationPeriod(new Open)
                ->createStep('etapa principal')
                ->createField('razao', 'text', title: 'Razão Social')
                ->createField('cnpj', 'cnpj', title: 'CNPJ', flush: true)
                ->done()
            ->save()
            ->getInstance()
            ->firstPhase;

        $this->lastPhase = $this->opportunity->lastPhase;

        $this->fieldRazao = $this->opportunityBuilder->getFieldName('razao');
        $this->fieldCnpj = $this->opportunityBuilder->getFieldName('cnpj');

        $this->registration = $this->registrationDirector->createSentRegistration($this->opportunity, [
            $this->fieldRazao => '  ' . self::RAZAO_SOCIAL . '  ',
            $this->fieldCnpj => self::CNPJ,
        ]);
        $this->inscrito = $this->registration->owner->user;

        $this->app->disableAccessControl();
        $this->registration->setStatusToApproved(true);

        $this->finalRegistration = $this->app->modules['OpportunityPhases']
            ->createPhaseRegistration($this->lastPhase, $this->registration->refreshed());
        $this->finalRegistration->setStatus($final_status);
        $this->finalRegistration->save(true);

        $this->configurar($config);
        $this->plugin()->setAllowed($this->opportunity, true);
        $this->app->enableAccessControl();
    }

    /** Grava a configuração do certificado na oportunidade. */
    protected function configurar(array $config = []): void
    {
        $this->opportunity->{Plugin::METADATA} = array_replace([
            'enabled' => true,
            'statuses' => [Registration::STATUS_APPROVED],
            'blocks' => [
                ['text' => "{{$this->fieldRazao}} - CNPJ {{$this->fieldCnpj}}"],
            ],
        ], $config);
        $this->opportunity->save(true);
    }

    /** Publica o resultado da fase final. */
    protected function publicar(): void
    {
        $this->app->conn->executeStatement(
            'UPDATE opportunity SET published_registrations = true WHERE id = :id',
            ['id' => $this->lastPhase->id]
        );
        $this->app->em->refresh($this->lastPhase);
    }

    protected function plugin(): Plugin
    {
        return $this->app->plugins['CertificateIssuer'];
    }

    protected function inscricao(): Registration
    {
        return $this->app->repo('Registration')->find($this->registration->id);
    }
}
