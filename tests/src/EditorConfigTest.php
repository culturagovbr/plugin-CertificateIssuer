<?php

namespace Tests\CertificateIssuer;

use CertificateIssuer\Plugin;
use CertificateIssuer\Services\EditorConfig;
use CertificateIssuer\Services\Layout;
use CertificateIssuer\Services\PdfRenderer;
use Dompdf\Dompdf;
use Dompdf\FontMetrics;
use MapasCulturais\Entities\Registration;
use Tests\Builders\PhasePeriods\ConcurrentEndingAfter;
use Tests\Enums\EvaluationMethods;

/** Dados que a tela de configuração recebe. */
class EditorConfigTest extends TestCase
{
    function testDadosDaOportunidadePrincipal()
    {
        $this->cenario();

        $config = (new EditorConfig())->build($this->opportunity, $this->app->view);

        $this->assertSame(Plugin::METADATA, $config['metadata']);
        $this->assertSame(Plugin::FILE_GROUP, $config['fileGroup']);
        $this->assertSame(Plugin::IMAGES_GROUP, $config['imagesGroup']);
        $this->assertSame(Layout::MAX_IMAGES, $config['maxImages']);
        $this->assertStringContainsString($this->fieldRazao, json_encode($config['fields']));
        $this->assertSame($this->app->createUrl(Plugin::CONTROLLER, 'preview', [$this->opportunity->id]), $config['previewUrl']);
        $this->assertSame([
            ['value' => $this->opportunity->id, 'label' => 'Período de inscrição', 'published' => false],
            ['value' => null, 'label' => 'Publicação final do resultado', 'published' => false],
        ], array_map(fn($phase) => array_diff_key($phase, ['statuses' => 0]), $config['phases']));
        $this->assertSame($config, (new EditorConfig())->build($this->lastPhase, $this->app->view));
    }

    function testFasesComASituacaoDaPublicacao()
    {
        $this->cenario(fase_intermediaria: true);
        $this->tornarPrestacao();
        $this->publicar();

        $phases = (new EditorConfig())->build($this->opportunity, $this->app->view)['phases'];

        $this->assertSame([$this->opportunity->id, null, $this->middlePhase->id], array_column($phases, 'value'));
        $this->assertSame('Prestação de informações', $phases[2]['label']);
        $this->assertSame([false, true, false], array_column($phases, 'published'));
    }

    function testFaseDeAvaliacaoTemONomeDaAvaliacao()
    {
        $this->cenario();
        $avaliacao = $this->opportunityBuilder
            ->addEvaluationPhase(EvaluationMethods::simple)
                ->setEvaluationPeriod(new ConcurrentEndingAfter)
                ->save()
                ->getInstance();
        $this->opportunity = $this->opportunity->refreshed();

        $labels = array_column((new EditorConfig())->build($this->opportunity, $this->app->view)['phases'], 'label');

        $this->assertStringContainsString($avaliacao->name, implode('|', $labels));
    }

    function testStatusComOsNomesDaFase()
    {
        $this->cenario(fase_intermediaria: true);
        $this->app->disableAccessControl();
        $this->middlePhase = $this->middlePhase->refreshed();
        $this->middlePhase->statusLabels = [Registration::STATUS_WAITLIST => 'Aprovado com ressalvas'];
        $this->middlePhase->save(true);
        $this->app->enableAccessControl();
        $this->opportunity = $this->opportunity->refreshed();

        $phases = array_column((new EditorConfig())->build($this->opportunity, $this->app->view)['phases'], 'statuses', 'value');
        $intermediaria = array_column($phases[$this->middlePhase->id], 'label', 'value');
        $primeira = array_column($phases[$this->opportunity->id], 'label', 'value');

        $this->assertSame(Layout::STATUSES, array_keys($intermediaria));
        $this->assertSame('Aprovado com ressalvas', $intermediaria[Registration::STATUS_WAITLIST]);
        $this->assertSame('Selecionada', $intermediaria[Registration::STATUS_APPROVED]);
        $this->assertSame('Suplente', $primeira[Registration::STATUS_WAITLIST]);
    }

    function testTelaEPdfUsamOsMesmosArquivosDeFonte()
    {
        $this->cenario();

        $screen = [];
        foreach ((new EditorConfig())->build($this->opportunity, $this->app->view)['fontFiles'] as $font) {
            $content = file_get_contents($this->publishedPath($font['url']));
            $screen["{$font['name']} {$font['weight']} {$font['style']}"] = md5($content);
        }

        $this->assertCount(32, $screen);
        $this->assertSame($this->pdfFonts(), $screen);
    }

    function testVarianteSemArquivoUsaARegular()
    {
        $this->assertSame(
            ['GreatVibes-Regular.ttf'],
            array_values(array_unique(array_column(Layout::fontFiles('Great Vibes'), 2)))
        );
        $this->assertSame(
            ['Lato-Regular.ttf', 'Lato-Bold.ttf', 'Lato-Italic.ttf', 'Lato-BoldItalic.ttf'],
            array_column(Layout::fontFiles('Lato'), 2)
        );
    }

    function testFonteSemArquivoDoPluginNaoTemVariantes()
    {
        $this->assertSame([], Layout::fontFiles('Helvetica'));
        $this->assertSame([], Layout::fontFiles('Comic Sans'));
    }

    /** Conteúdo do arquivo registrado no PDF para cada variante de fonte. */
    private function pdfFonts(): array
    {
        $dompdf = new Dompdf();
        $metrics = new class($dompdf->getCanvas(), $dompdf->getOptions()) extends FontMetrics {
            public array $registered = [];

            public function registerFont($style, $remoteFile, $context = null)
            {
                $this->registered["{$style['family']} {$style['weight']} {$style['style']}"] = md5(file_get_contents($remoteFile));

                return true;
            }
        };
        $dompdf->setFontMetrics($metrics);

        $blocks = array_map(fn($font) => ['type' => 'signature', 'fontFamily' => $font], array_keys(Layout::FONTS));
        (new PdfRenderer())->html(Layout::normalize(['blocks' => $blocks]), [], dompdf: $dompdf);

        return $metrics->registered;
    }

    /** Caminho no disco do arquivo publicado pelo tema. */
    private function publishedPath(string $url): string
    {
        return BASE_PATH . ltrim(parse_url($url, PHP_URL_PATH), '/');
    }
}
