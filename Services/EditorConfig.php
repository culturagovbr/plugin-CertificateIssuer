<?php

namespace CertificateIssuer\Services;

use CertificateIssuer\Plugin;
use MapasCulturais\App;
use MapasCulturais\Entities\Opportunity;
use MapasCulturais\Theme;

/**
 * Dados que a tela de configuração do certificado recebe do servidor.
 */
class EditorConfig
{
    /** Campos, status, fontes e valores iniciais da oportunidade principal. */
    public function build(Opportunity $opportunity, Theme $theme): array
    {
        $opportunity = $opportunity->firstPhase;

        return [
            'metadata' => Plugin::METADATA,
            'fileGroup' => Plugin::FILE_GROUP,
            'imagesGroup' => Plugin::IMAGES_GROUP,
            'maxImages' => Layout::MAX_IMAGES,
            'fields' => RegistrationData::availableFields($opportunity),
            'fixedPlaceholders' => RegistrationData::fixedPlaceholders(),
            'statuses' => Layout::statusOptions(),
            'fonts' => Layout::fontOptions(),
            'defaults' => Layout::defaults(),
            'blockDefaults' => Layout::allBlockDefaults(),
            'previewUrl' => App::i()->createUrl(Plugin::CONTROLLER, 'preview', [$opportunity->id]),
            'exportUrl' => App::i()->createUrl(Plugin::DESIGN_CONTROLLER, 'export', [$opportunity->id]),
            'checkUrl' => App::i()->createUrl(Plugin::DESIGN_CONTROLLER, 'check', [$opportunity->id]),
            'importUrl' => App::i()->createUrl(Plugin::DESIGN_CONTROLLER, 'import', [$opportunity->id]),
            'lastPhasePublished' => (bool) $opportunity->lastPhase?->publishedRegistrations,
            'fontFiles' => $this->fontUrls($theme),
        ];
    }

    /** Endereços publicados dos arquivos de fonte do plugin, por variante. */
    private function fontUrls(Theme $theme): array
    {
        $urls = [];
        foreach (array_keys(Layout::FONTS) as $name) {
            foreach (Layout::fontFiles($name) as [$weight, $style, $file]) {
                $urls[] = [
                    'name' => $name,
                    'weight' => $weight,
                    'style' => $style,
                    'url' => $theme->asset("fonts/{$file}", false),
                ];
            }
        }

        return $urls;
    }
}
