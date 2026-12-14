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

    /** Dono da oportunidade, sem papel administrativo. */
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

    /** Fase de coleta de dados entre a primeira e a final, quando o cenário pede. */
    protected ?Opportunity $middlePhase = null;

    /** A mesma inscrição na fase intermediária. */
    protected ?Registration $middleRegistration = null;

    /** Campo de texto da fase intermediária. */
    protected string $fieldCertidao;

    const CERTIDAO = 'CND-2026-001';

    /**
     * Monta a oportunidade, a inscrição selecionada e a configuração do certificado.
     * Com `$fase_intermediaria`, cria uma fase de coleta com um campo próprio; sem `$criar_final`, a inscrição não chega à fase final.
     */
    protected function cenario(array $config = [], int $final_status = Registration::STATUS_APPROVED, bool $fase_intermediaria = false, bool $criar_final = true): void
    {
        $this->gestor = $this->userDirector->createUser();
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

        if ($fase_intermediaria) {
            $this->middlePhase = $this->opportunityBuilder
                ->addDataCollectionPhase()
                    ->setRegistrationPeriod(new Open)
                    ->createStep('etapa da fase intermediária')
                    ->createField('certidao', 'text', title: 'Certidão', flush: true)
                    ->getInstance();
            $this->fieldCertidao = $this->opportunityBuilder->getFieldName('certidao');
            $this->opportunity = $this->opportunity->refreshed();
        }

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

        $phases = $this->app->modules['OpportunityPhases'];

        if ($this->middlePhase) {
            $this->middleRegistration = $phases->createPhaseRegistration($this->middlePhase, $this->registration->refreshed());
            $this->middleRegistration->{$this->fieldCertidao} = self::CERTIDAO;
            $this->middleRegistration->setStatus(Registration::STATUS_APPROVED);
            $this->middleRegistration->save(true);
        }

        if ($criar_final) {
            $previous = $this->middleRegistration ?? $this->registration;
            $this->finalRegistration = $phases->createPhaseRegistration($this->lastPhase, $previous->refreshed());
            $this->finalRegistration->setStatus($final_status);
            $this->finalRegistration->save(true);
        }

        $this->configurar($config);
        $this->plugin()->access()->setAllowed($this->opportunity, true);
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

    /** Envia uma imagem PNG para um grupo de arquivos da oportunidade, como o gestor. */
    protected function enviarImagem(string $group, int $width = 1, int $height = 1): \MapasCulturais\Entities\File
    {
        $path = sys_get_temp_dir() . '/certificate-issuer-arquivo-' . uniqid() . '.png';
        $image = imagecreatetruecolor($width, $height);
        imagepng($image, $path);
        imagedestroy($image);
        $png = file_get_contents($path);

        $this->login($this->gestor);
        $class = $this->opportunity::getFileClassName();
        $file = new $class([
            'error' => UPLOAD_ERR_OK,
            'name' => "{$group}.png",
            'type' => 'image/png',
            'tmp_name' => $path,
            'size' => strlen($png),
        ]);
        $file->owner = $this->opportunity->refreshed();
        $file->group = $group;
        $file->save(true);

        @unlink($path);

        return $file;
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
