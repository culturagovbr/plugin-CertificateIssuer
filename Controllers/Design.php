<?php

namespace CertificateIssuer\Controllers;

use CertificateIssuer\Plugin;
use CertificateIssuer\Services\DesignArchive;
use CertificateIssuer\Services\DesignArchiveException;
use CertificateIssuer\Services\DesignPackage;
use MapasCulturais\App;
use MapasCulturais\Entities\Opportunity;
use MapasCulturais\i;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Message\UploadedFileInterface;

/**
 * Rotas do design do certificado, para quem o configura:
 * - GET certificate-issuer-design/export/{oportunidade}: zip com o design;
 * - POST certificate-issuer-design/check/{oportunidade}: resumo do que o zip enviado muda, sem gravar;
 * - POST certificate-issuer-design/import/{oportunidade}: substitui o design pelo do zip enviado.
 */
class Design extends \MapasCulturais\Controller
{
    use Traits\ScreenRequest;

    /** Campo do envio com o zip. */
    const UPLOAD_FIELD = 'design';

    function GET_export()
    {
        $app = App::i();
        $this->requireAuthentication();

        $opportunity = $this->requestedOpportunity();
        $path = Plugin::instance()->designTransfer()->export($opportunity);

        try {
            $content = file_get_contents($path);
        } finally {
            unlink($path);
        }

        $app->response = $app->response
            ->withHeader('Content-Type', 'application/zip')
            ->withHeader('Content-Disposition', 'attachment; filename="certificado-design-' . $opportunity->firstPhase->id . '.zip"')
            ->withHeader('Cache-Control', 'private, no-store');

        $app->halt(200, $content);
    }

    function POST_check()
    {
        $this->requireScreenRequest();
        $this->requireAuthentication();

        $opportunity = $this->requestedOpportunity();

        $this->withPackage(function (DesignPackage $package) use ($opportunity) {
            $this->json(Plugin::instance()->designTransfer()->summary($opportunity, $package));
        });
    }

    function POST_import()
    {
        $this->requireScreenRequest();
        $this->requireAuthentication();

        $opportunity = $this->requestedOpportunity();

        $this->withPackage(function (DesignPackage $package) use ($opportunity) {
            Plugin::instance()->designTransfer()->import($opportunity, $package);
            $this->json(['ok' => true]);
        });
    }

    /** Oportunidade da rota, que o usuário atual configura. */
    private function requestedOpportunity(): Opportunity
    {
        $app = App::i();
        $opportunity = $app->repo('Opportunity')->find((int) ($this->data['id'] ?? 0));

        if (!$opportunity instanceof Opportunity) {
            $app->halt(404);
        }

        if (!Plugin::instance()->eligibility()->canConfigure($opportunity)) {
            $app->halt(403);
        }

        return $opportunity;
    }

    /** Lê o zip enviado, executa a ação com ele e apaga os temporários, também se a requisição cair; zip inválido responde 400. */
    private function withPackage(callable $action): void
    {
        $upload = $this->uploadedFile();
        $dir = DesignArchive::makeTempDir();
        $package = null;

        $cleanup = function () use ($dir, &$package) {
            $package?->cleanup();
            DesignArchive::removeDir($dir);
        };
        register_shutdown_function($cleanup);

        try {
            $upload->moveTo("{$dir}/design.zip");
            $package = Plugin::instance()->designTransfer()->read("{$dir}/design.zip");
            $action($package);
        } catch (DesignArchiveException $e) {
            $this->json(['error' => $e->getMessage()], 400);
        } finally {
            $cleanup();
        }
    }

    /** Arquivo enviado no campo do zip, sem erro de envio. */
    private function uploadedFile(): UploadedFileInterface
    {
        $request = App::i()->request->psr7request;
        $file = $request instanceof ServerRequestInterface ? ($request->getUploadedFiles()[self::UPLOAD_FIELD] ?? null) : null;

        if (!$file instanceof UploadedFileInterface || $file->getError() !== UPLOAD_ERR_OK) {
            $too_big = in_array($file?->getError(), [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)
                || (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > App::i()->getMaxUploadSize(false) * 1024;

            $this->json(['error' => $too_big ? i::__('O arquivo enviado é maior do que o permitido.') : i::__('Envie o arquivo zip do design.')], 400);
        }

        return $file;
    }
}
