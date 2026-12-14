<?php

namespace CertificateIssuer;

use CertificateIssuer\Services\Access;
use CertificateIssuer\Services\CopyCleaner;
use CertificateIssuer\Services\Eligibility;
use CertificateIssuer\Services\Layout;
use CertificateIssuer\Services\PdfRenderer;
use CertificateIssuer\Services\RegistrationData;
use MapasCulturais\App;
use MapasCulturais\Definitions\FileGroup;
use MapasCulturais\Entities\Opportunity;
use MapasCulturais\Entities\Registration;
use MapasCulturais\Exceptions\PermissionDenied;
use MapasCulturais\i;

/**
 * Certificado em PDF por inscrição, configurado em cada oportunidade:
 * arte de fundo, blocos de texto com campos do formulário e regras de emissão.
 *
 * @package CertificateIssuer
 */
class Plugin extends \MapasCulturais\Plugin
{
    /** Metadado da oportunidade com a configuração do certificado. */
    const METADATA = 'certificateIssuer';

    /** Grupo de arquivo da oportunidade com a arte de fundo. */
    const FILE_GROUP = 'certificateIssuerBackground';

    /** Grupo de arquivos da oportunidade com as imagens dos blocos (logos, assinaturas, elementos). */
    const IMAGES_GROUP = 'certificateIssuerImages';

    /** Transformação de imagem do core que reduz a arte de fundo. */
    const BACKGROUND_TRANSFORMATION = 'certificateIssuerBackground';

    /** Transformação de imagem do core que reduz as imagens dos blocos. */
    const IMAGE_TRANSFORMATION = 'certificateIssuerImage';

    /** Controlador das rotas de download, prévia e liberação. */
    const CONTROLLER = 'certificate-issuer';

    /** Metadado da oportunidade que a libera para o emissor de certificados. */
    const ALLOWED_METADATA = 'certificateIssuerAllowed';

    /** Papel que libera oportunidades e acessa o painel. */
    const ADMIN_ROLE = 'saasSuperAdmin';

    /** Ação do painel com as oportunidades liberadas. */
    const PANEL = 'certificate-issuer';

    private ?Access $access = null;

    private ?Eligibility $eligibility = null;

    /**
     * A instância registrada na aplicação, ou null se o plugin não carregou.
     */
    public static function instance(): ?self
    {
        $plugin = App::i()->plugins['CertificateIssuer'] ?? null;

        return $plugin instanceof self ? $plugin : null;
    }

    function __construct(array $config = [])
    {
        $config += [
            'enabled' => true,
        ];

        parent::__construct($config);
    }

    function register()
    {
        $app = App::i();

        if ($this->config['enabled']) {
            $app->registerController(self::CONTROLLER, Controllers\Certificate::class);
        }

        $this->registerOpportunityMetadata(self::METADATA, [
            'label' => i::__('Configuração do certificado'),
            'type' => 'json',
            'private' => true,
            'serialize' => function ($value) {
                return $value === null ? null : json_encode(Layout::normalize($value));
            },
            'unserialize' => function ($value) {
                return $value === null ? null : Layout::normalize($value);
            },
        ]);

        $this->registerOpportunityMetadata(self::ALLOWED_METADATA, [
            'label' => i::__('Liberada para o emissor de certificados'),
            'type' => 'boolean',
            'private' => true,
            'serialize' => fn($value) => $value ? '1' : null,
            'unserialize' => fn($value) => $value === '1' || $value === true,
        ]);

        $app->registerFileGroup('opportunity', new FileGroup(
            self::FILE_GROUP,
            ['^image/(jpeg|png)$'],
            i::__('A arte do certificado deve ser uma imagem PNG ou JPG.'),
            true,
            null,
            true
        ));

        $app->registerFileGroup('opportunity', new FileGroup(
            self::IMAGES_GROUP,
            ['^image/(jpeg|png)$'],
            i::__('As imagens do certificado devem ser PNG ou JPG.'),
            false,
            Layout::MAX_IMAGES,
            true
        ));

        $app->registerImageTransformation(self::BACKGROUND_TRANSFORMATION, sprintf('resizeDown(%d, %d)', PdfRenderer::BACKGROUND_MAX_SIDE, PdfRenderer::BACKGROUND_MAX_SIDE));
        $app->registerImageTransformation(self::IMAGE_TRANSFORMATION, sprintf('resizeDown(%d, %d)', PdfRenderer::IMAGE_MAX_SIDE, PdfRenderer::IMAGE_MAX_SIDE));
    }

    function _init()
    {
        $app = App::i();
        $plugin = $this;
        $cleaner = new CopyCleaner();

        // Só o saasSuperAdmin muda a liberação: de outro usuário, liberar é descartado e revogar é recusado.
        $app->hook('entity(<<*>>Opportunity).save:before', function () use ($app, $plugin, $cleaner) {
            /** @var Opportunity $this */
            $change = $this->getChangedMetadata()[Plugin::ALLOWED_METADATA] ?? null;

            if (!$change || $cleaner->contains($this) || $plugin->access()->canManage()) {
                return;
            }

            if ($change['oldValue']) {
                $this->setMetadata(Plugin::ALLOWED_METADATA, $change['oldValue']);
                throw new PermissionDenied($app->user, $this, 'manageCertificateIssuerAccess');
            }

            $this->setMetadata(Plugin::ALLOWED_METADATA, null);
        });

        // Cópia reduzida com a mesma privacidade do original.
        foreach ([self::BACKGROUND_TRANSFORMATION, self::IMAGE_TRANSFORMATION] as $transformation) {
            $app->hook("entity(<<*>>Opportunity).file(img:{$transformation}).insert:before", function () {
                /** @var \MapasCulturais\Entities\File $this */
                $this->private = (bool) $this->parent?->private;
            });
        }

        // As cópias feitas pelo core nascem sem o certificado.
        foreach (['duplicate', 'generateopportunity', 'generatemodel'] as $action) {
            $app->hook("ALL(opportunity.{$action}):before", function () use ($cleaner) {
                $cleaner->start();
            });
        }

        // Mantém privadas a arte e as imagens do certificado quando a oportunidade é publicada.
        $app->hook('entity(<<*>>Opportunity).publish:after', function () use ($plugin) {
            /** @var Opportunity $this */
            $plugin->makeFilesPrivate($this);
        });

        if (!$this->config['enabled']) {
            return;
        }

        if (!($app->view instanceof \MapasCulturais\Themes\BaseV2\Theme)) {
            return;
        }

        $this->registerPanel($app);

        // Aba de configuração na edição da oportunidade, para quem a controla.
        $app->hook('template(opportunity.edit.tabs):end', function () use ($plugin) {
            /** @var \MapasCulturais\Themes\BaseV2\Theme $this */
            $opportunity = $this->controller->requestedEntity;

            if (!$opportunity instanceof Opportunity || !$plugin->eligibility()->canConfigure($opportunity)) {
                return;
            }

            $plugin->enqueueStyle();
            $this->jsObject['config']['certificateIssuer'] = $plugin->editorConfig($opportunity->firstPhase) + [
                'fontFiles' => $plugin->fontFiles($this),
            ];
            $this->part('certificate-issuer/opportunity-tab');
        });

        // Aba de download na inscrição, para quem pode baixar.
        $app->hook('template(registration.view.single-tab):end', function () use ($plugin) {
            /** @var \MapasCulturais\Themes\BaseV2\Theme $this */
            $registration = $this->controller->requestedEntity;

            if (!$registration instanceof Registration || !$plugin->eligibility()->canDownload($registration)) {
                return;
            }

            $plugin->enqueueStyle();
            $this->part('certificate-issuer/registration-tab', [
                'downloadUrl' => $plugin->downloadUrl($registration),
            ]);
        });
    }

    /** Folha de estilo do plugin, nas páginas que mostram os componentes dele. */
    public function enqueueStyle(): void
    {
        App::i()->view->enqueueStyle('app-v2', 'certificate-issuer', 'css/plugin-CertificateIssuer.css');
    }

    /** Painel com as oportunidades liberadas, só para o saasSuperAdmin. */
    protected function registerPanel(App $app): void
    {
        $plugin = $this;

        $app->hook('GET(panel.' . self::PANEL . ')', function () use ($app, $plugin) {
            /** @var \MapasCulturais\Controllers\Panel $this */
            $this->requireAuthentication();

            if (!$plugin->access()->canManage()) {
                $app->halt(403, i::__('Acesso restrito.'));
            }

            $plugin->enqueueStyle();
            $app->view->jsObject['config']['certificateIssuerAccess'] = [
                'opportunities' => $plugin->access()->allowedOpportunities(),
                'allowUrl' => $app->createUrl(Plugin::CONTROLLER, 'allow'),
                'revokeUrl' => $app->createUrl(Plugin::CONTROLLER, 'revoke'),
            ];

            $this->render(Plugin::PANEL);
        });

        $app->hook('panel.nav', function (&$nav) use ($plugin) {
            if (!isset($nav['admin'])) {
                return;
            }

            $nav['admin']['items'][] = [
                'route' => 'panel/' . Plugin::PANEL,
                'icon' => 'certificate-issuer',
                'label' => i::__('Emissor de certificados'),
                'condition' => fn() => $plugin->access()->canManage(),
            ];
        });

        $app->hook('component(mc-icon).iconset', function (&$iconset) {
            $iconset['certificate-issuer'] = 'material-symbols:workspace-premium-outline';
        });
    }

    /** Torna privados os arquivos de arte e de imagens do certificado da oportunidade e as cópias reduzidas. */
    public function makeFilesPrivate(Opportunity $opportunity): void
    {
        $files = App::i()->repo('OpportunityFile')->findBy([
            'owner' => $opportunity,
            'group' => [self::FILE_GROUP, self::IMAGES_GROUP, 'img:' . self::BACKGROUND_TRANSFORMATION, 'img:' . self::IMAGE_TRANSFORMATION],
            'private' => false,
        ]);

        foreach ($files as $file) {
            $file->makePrivate();
        }
    }

    /** Liberação das oportunidades. */
    public function access(): Access
    {
        return $this->access ??= new Access();
    }

    /** Quem configura, quem tem e quem baixa o certificado. */
    public function eligibility(): Eligibility
    {
        return $this->eligibility ??= new Eligibility($this->access());
    }

    public function downloadUrl(Registration $registration): string
    {
        return App::i()->createUrl(self::CONTROLLER, 'download', [$registration->id]);
    }

    /** Endereços publicados dos arquivos de fonte do plugin, por variante. */
    public function fontFiles(\MapasCulturais\Themes\BaseV2\Theme $theme): array
    {
        $files = [];
        foreach (Layout::FONTS as $name => $font) {
            if (!$font['files']) {
                continue;
            }

            foreach (Layout::FONT_VARIANTS as [$weight, $style, $suffix]) {
                $file = "{$font['files']}-{$suffix}.ttf";
                if (!is_readable(Services\PdfRenderer::fontsDir() . "/{$file}")) {
                    $file = "{$font['files']}-Regular.ttf";
                }

                $files[] = [
                    'name' => $name,
                    'weight' => $weight,
                    'style' => $style,
                    'url' => $theme->asset("fonts/{$file}", false),
                ];
            }
        }

        return $files;
    }

    /** Dados que a tela de configuração precisa: campos, status e fontes. */
    public function editorConfig(Opportunity $opportunity): array
    {
        $app = App::i();

        return [
            'metadata' => self::METADATA,
            'fileGroup' => self::FILE_GROUP,
            'imagesGroup' => self::IMAGES_GROUP,
            'fields' => RegistrationData::availableFields($opportunity),
            'fixedPlaceholders' => RegistrationData::fixedPlaceholders(),
            'statuses' => Layout::statusOptions(),
            'fonts' => Layout::fontOptions(),
            'defaults' => Layout::defaults(),
            'blockDefaults' => Layout::allBlockDefaults(),
            'previewUrl' => $app->createUrl(self::CONTROLLER, 'preview', [$opportunity->id]),
            'lastPhasePublished' => (bool) $opportunity->lastPhase?->publishedRegistrations,
        ];
    }
}
