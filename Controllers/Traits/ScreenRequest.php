<?php

namespace CertificateIssuer\Controllers\Traits;

use MapasCulturais\App;
use MapasCulturais\i;

/** Exige que o pedido venha da tela. */
trait ScreenRequest
{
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
