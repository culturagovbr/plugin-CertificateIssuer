<?php

namespace CertificateIssuer\Controllers;

use CertificateIssuer\Plugin;
use CertificateIssuer\Services\PdfRenderer;
use CertificateIssuer\Services\RegistrationData;
use CertificateIssuer\Services\Template;
use MapasCulturais\App;
use MapasCulturais\Entities\File;
use MapasCulturais\Entities\Opportunity;
use MapasCulturais\Entities\Registration;
use MapasCulturais\i;

/**
 * Rotas do certificado:
 * - GET certificate-issuer/download/{inscrição}: PDF da inscrição;
 * - GET certificate-issuer/preview/{oportunidade}: PDF de prévia com valores de exemplo, para o gestor;
 * - POST certificate-issuer/allow e certificate-issuer/revoke: liberação da oportunidade, para o saasSuperAdmin.
 */
class Certificate extends \MapasCulturais\Controller
{
    function GET_download()
    {
        $app = App::i();
        $this->requireAuthentication();

        $registration = $app->repo('Registration')->find((int) ($this->data['id'] ?? 0));

        if (!$registration instanceof Registration) {
            $app->pass();
        }

        $eligibility = Plugin::instance()->eligibility();

        if (!$eligibility->canDownload($registration)) {
            $app->halt(403);
        }

        $opportunity = $registration->opportunity->firstPhase;
        $config = $eligibility->config($opportunity);
        $values = RegistrationData::values($registration);

        $this->sendPdf(
            (new PdfRenderer())->render($config, $values, $this->backgroundPath($opportunity), $this->imagePaths($opportunity)),
            Template::fileName($config['fileName'], $values)
        );
    }

    function GET_preview()
    {
        $app = App::i();
        $this->requireAuthentication();

        $opportunity = $app->repo('Opportunity')->find((int) ($this->data['id'] ?? 0));

        if (!$opportunity instanceof Opportunity) {
            $app->pass();
        }

        $eligibility = Plugin::instance()->eligibility();

        if (!$eligibility->canConfigure($opportunity)) {
            $app->halt(403);
        }

        $opportunity = $opportunity->firstPhase;
        $config = $eligibility->config($opportunity);

        $this->sendPdf(
            (new PdfRenderer())->render($config, RegistrationData::sampleValues($opportunity), $this->backgroundPath($opportunity), $this->imagePaths($opportunity)),
            'previa-certificado.pdf'
        );
    }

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
        $this->requireAuthentication();

        $access = Plugin::instance()->access();

        if (!$access->canManage()) {
            $app->halt(403);
        }

        $opportunity = $app->repo('Opportunity')->find((int) ($this->data['opportunity'] ?? 0));

        if (!$opportunity instanceof Opportunity) {
            $app->halt(404);
        }

        $opportunity = $access->setAllowed($opportunity, $allowed);

        $this->json($access->summary($opportunity));
    }

    /** Caminho da imagem, ou da cópia reduzida pela transformação do core quando passa de $max_side pixels. */
    private function reducedPath(File $file, string $transformation, int $max_side): string
    {
        $log = App::i()->log;
        $path = $file->getPath();
        $size = @getimagesize($path);

        if (!$size) {
            $log->error("CertificateIssuer: imagem {$file->id} ausente ou ilegível: {$path}");
            return $path;
        }

        if (max($size[0], $size[1]) <= $max_side) {
            return $path;
        }

        $reduced = $file->transform($transformation);

        if (!$reduced || $reduced->equals($file) || !is_readable($reduced->getPath())) {
            $log->warning("CertificateIssuer: imagem {$file->id} usada no tamanho original, sem a cópia reduzida: {$path}");
            return $path;
        }

        return $reduced->getPath();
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

    /** Caminho local da arte de fundo da oportunidade, reduzida quando passa do limite, ou null. */
    private function backgroundPath(Opportunity $opportunity): ?string
    {
        $file = $opportunity->getFile(Plugin::FILE_GROUP);

        return $file ? $this->reducedPath($file, Plugin::BACKGROUND_TRANSFORMATION, PdfRenderer::BACKGROUND_MAX_SIDE) : null;
    }

    /** Caminho local de cada imagem dos blocos, reduzida quando passa do limite, pelo id do arquivo. */
    private function imagePaths(Opportunity $opportunity): array
    {
        $paths = [];
        foreach ((array) $opportunity->getFiles(Plugin::IMAGES_GROUP) as $file) {
            $paths[(int) $file->id] = $this->reducedPath($file, Plugin::IMAGE_TRANSFORMATION, PdfRenderer::IMAGE_MAX_SIDE);
        }

        return $paths;
    }

    private function sendPdf(string $pdf, string $file_name): void
    {
        $app = App::i();

        $app->response = $app->response
            ->withHeader('Content-Type', 'application/pdf')
            ->withHeader('Content-Disposition', 'attachment; filename="' . $file_name . '"')
            ->withHeader('Cache-Control', 'private, no-store');

        $app->halt(200, $pdf);
    }
}
