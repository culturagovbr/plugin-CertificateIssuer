<?php

namespace CertificateIssuer\Controllers;

use CertificateIssuer\Plugin;
use MapasCulturais\App;
use MapasCulturais\Entities\Opportunity;

/**
 * Rotas do painel de liberação, para o saasSuperAdmin:
 * - POST certificate-issuer-access/allow: libera a oportunidade;
 * - POST certificate-issuer-access/revoke: remove a liberação.
 */
class Access extends \MapasCulturais\Controller
{
    use Traits\ScreenRequest;

    function POST_allow()
    {
        $this->setAllowed(true);
    }

    function POST_revoke()
    {
        $this->setAllowed(false);
    }

    /** Libera ou revoga a oportunidade enviada e responde com os dados dela. */
    private function setAllowed(bool $allowed): void
    {
        $app = App::i();
        $this->requireScreenRequest();
        $this->requireManager();

        $opportunity = $app->repo('Opportunity')->find((int) ($this->data['opportunity'] ?? 0));

        if (!$opportunity instanceof Opportunity) {
            $app->halt(404);
        }

        $access = Plugin::instance()->access();

        $this->json($access->summary($access->setAllowed($opportunity, $allowed)));
    }

    /** Usuário autenticado que libera e revoga oportunidades. */
    private function requireManager(): void
    {
        $this->requireAuthentication();

        if (!Plugin::instance()->access()->canManage()) {
            App::i()->halt(403);
        }
    }
}
