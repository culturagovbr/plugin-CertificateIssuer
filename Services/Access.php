<?php

namespace CertificateIssuer\Services;

use CertificateIssuer\Plugin;
use MapasCulturais\App;
use MapasCulturais\Entities\Opportunity;
use MapasCulturais\Exceptions\PermissionDenied;

/**
 * Liberação das oportunidades para o emissor de certificados, feita pelo saasSuperAdmin.
 *
 * A liberação fica na oportunidade principal e vale para todas as fases.
 */
class Access
{
    /** O usuário atual libera e revoga oportunidades. */
    public function canManage(): bool
    {
        $app = App::i();

        if (!$app->isAccessControlEnabled()) {
            return true;
        }

        return !$app->user->is('guest') && $app->user->is(Plugin::ADMIN_ROLE);
    }

    /** A oportunidade está liberada para o emissor de certificados. */
    public function isAllowed(Opportunity $opportunity): bool
    {
        return (bool) $opportunity->firstPhase->getMetadata(Plugin::ALLOWED_METADATA);
    }

    /** Libera ou revoga a oportunidade; vale para a oportunidade principal. */
    public function setAllowed(Opportunity $opportunity, bool $allowed): Opportunity
    {
        $opportunity = $opportunity->firstPhase;

        if (!$this->canManage()) {
            throw new PermissionDenied(App::i()->user, $opportunity, 'manageCertificateIssuerAccess');
        }

        $app = App::i();
        $app->disableAccessControl();
        try {
            $opportunity->setMetadata(Plugin::ALLOWED_METADATA, $allowed ?: null);
            $opportunity->save(true);
        } finally {
            $app->enableAccessControl();
        }

        return $opportunity;
    }

    /** Oportunidades liberadas, da mais recente para a mais antiga. */
    public function allowedOpportunities(): array
    {
        $app = App::i();

        $ids = $app->conn->fetchFirstColumn(
            "SELECT object_id FROM opportunity_meta WHERE key = :key AND value = '1'",
            ['key' => Plugin::ALLOWED_METADATA]
        );

        if (!$ids) {
            return [];
        }

        $opportunities = $app->repo('Opportunity')->findBy(['id' => $ids], ['id' => 'DESC']);

        // Carrega os donos numa consulta só.
        $app->repo('Agent')->findBy(['id' => array_map(fn(Opportunity $opportunity) => $opportunity->owner?->id, $opportunities)]);

        return array_map(fn(Opportunity $opportunity) => $this->summary($opportunity), $opportunities);
    }

    /** Dados da oportunidade que o painel mostra. */
    public function summary(Opportunity $opportunity): array
    {
        return [
            'id' => $opportunity->id,
            'name' => $opportunity->name,
            'status' => $opportunity->status,
            'ownerName' => $opportunity->owner?->name,
            'singleUrl' => $opportunity->singleUrl,
            'editUrl' => $opportunity->editUrl,
        ];
    }
}
