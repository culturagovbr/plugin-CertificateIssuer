<?php

namespace CertificateIssuer\Services;

use CertificateIssuer\Plugin;
use MapasCulturais\App;
use MapasCulturais\Entities\Opportunity;
use MapasCulturais\Entities\Registration;
use MapasCulturais\UserInterface;

/**
 * Quem configura o certificado, quem tem e quem pode baixá-lo.
 *
 * A inscrição tem certificado quando a oportunidade está liberada no painel, o habilita, o resultado da
 * última fase está publicado e a inscrição, nessa fase, está num status configurado.
 */
class Eligibility
{
    public function __construct(private readonly Access $access)
    {
    }

    /** Configuração do certificado da oportunidade, sempre completa. */
    public function config(Opportunity $opportunity): array
    {
        return Layout::normalize($opportunity->firstPhase->getMetadata(Plugin::METADATA));
    }

    /** A inscrição de mesmo número na última fase, ou null. */
    public function lastPhaseRegistration(Registration $registration): ?Registration
    {
        $last_phase = $registration->opportunity->firstPhase->lastPhase;

        if (!$last_phase) {
            return null;
        }

        if ($registration->opportunity->id === $last_phase->id) {
            return $registration;
        }

        return App::i()->repo('Registration')->findOneBy([
            'opportunity' => $last_phase,
            'number' => $registration->number,
        ]);
    }

    /** O usuário atual configura o certificado da oportunidade e vê a prévia. */
    public function canConfigure(Opportunity $opportunity): bool
    {
        return $opportunity->firstPhase->canUser('@control') && $this->access->isAllowed($opportunity);
    }

    /** A inscrição tem certificado emitido. */
    public function isAvailable(Registration $registration): bool
    {
        if (!$this->isEnabled($registration->opportunity)) {
            return false;
        }

        $final = $this->lastPhaseRegistration($registration);

        if (!$final || !$final->opportunity->publishedRegistrations) {
            return false;
        }

        return in_array((int) $final->status, $this->config($registration->opportunity)['statuses'], true);
    }

    /** O gestor da oportunidade, que confere o certificado de qualquer inscrição. */
    public function isManager(Registration $registration, ?UserInterface $user = null): bool
    {
        $user = $user ?: App::i()->user;

        return !$user->is('guest') && $registration->opportunity->firstPhase->canUser('@control', $user);
    }

    /** O usuário pode baixar o certificado da inscrição. */
    public function canDownload(Registration $registration, ?UserInterface $user = null): bool
    {
        $user = $user ?: App::i()->user;

        if ($user->is('guest') || !$this->isEnabled($registration->opportunity)) {
            return false;
        }

        if ($this->isManager($registration, $user)) {
            return true;
        }

        return $registration->canUser('@control', $user) && $this->isAvailable($registration);
    }

    /** A oportunidade está liberada, com o certificado ligado e com blocos. */
    private function isEnabled(Opportunity $opportunity): bool
    {
        if (!$this->access->isAllowed($opportunity)) {
            return false;
        }

        $config = $this->config($opportunity);

        return $config['enabled'] && $config['blocks'];
    }
}
