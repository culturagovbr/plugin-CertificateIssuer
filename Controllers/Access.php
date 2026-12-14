<?php

namespace CertificateIssuer\Controllers;

use CertificateIssuer\Plugin;
use MapasCulturais\App;
use MapasCulturais\Entities\Opportunity;
use MapasCulturais\i;

/**
 * Rotas do painel de liberação, para o saasSuperAdmin:
 * - POST certificate-issuer-access/allow: libera a oportunidade;
 * - POST certificate-issuer-access/revoke: remove a liberação.
 */
class Access extends \MapasCulturais\Controller
{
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

    /** Pedido feito pela tela: JSON ou XMLHttpRequest. */
    private function requireScreenRequest(): void
    {
        $request = App::i()->request;
        $content_type = strtolower((string) $request->getHeaderLine('Content-Type'));

        if ($request->getHeaderLine('X-Requested-With') !== 'XMLHttpRequest' && !str_starts_with($content_type, 'application/json')) {
            $this->json(['error' => i::__('Pedido inválido.')], 400);
        }
    }
}
