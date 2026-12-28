<?php

namespace Tests\CertificateIssuer;

use CertificateIssuer\Plugin;
use CertificateIssuer\Services\Layout;
use CertificateIssuer\Services\PdfRenderer;
use CertificateIssuer\Services\RegistrationData;

/** HTML e PDF gerados para o certificado. */
class PdfRendererTest extends TestCase
{
    function testHtmlDoPdfTrazOsDadosDaInscricao()
    {
        $this->cenario();

        $config = Layout::normalize($this->opportunity->getMetadata(Plugin::METADATA));
        $html = (new PdfRenderer())->html($config, RegistrationData::values($this->finalRegistration->refreshed()));

        $this->assertStringContainsString(self::RAZAO_SOCIAL . ' - CNPJ 11.222.333/0001-81', $html);
    }

    function testMaisLinhasPermitemFonteMaior()
    {
        $texto = str_repeat('Razão social muito longa ', 8);

        $this->assertGreaterThan(
            $this->tamanhoDaFonte(['text' => $texto, 'fontSize' => 30, 'fit' => true, 'maxLines' => 1]),
            $this->tamanhoDaFonte(['text' => $texto, 'fontSize' => 30, 'fit' => true, 'maxLines' => 2])
        );
    }

    function testTextoLongoQuebraDentroDoBloco()
    {
        $html = (new PdfRenderer())->html(
            Layout::normalize(['blocks' => [['text' => '{x}', 'fit' => true, 'maxLines' => 2]]]),
            ['x' => str_repeat('palavra ', 60)]
        );

        $this->assertStringNotContainsString('nowrap', $html);
    }

    function testFonteReduzParaCaberEmUmaLinha()
    {
        $curto = $this->tamanhoDaFonte(['text' => 'Curto', 'fontSize' => 30, 'fit' => true]);
        $longo = $this->tamanhoDaFonte(['text' => str_repeat('Razão social muito longa ', 8), 'fontSize' => 30, 'fit' => true]);

        $this->assertSame(30.0, $curto);
        $this->assertLessThan(30.0, $longo);
        $this->assertGreaterThanOrEqual(PdfRenderer::MIN_FIT_SIZE, $longo);
    }

    function testValorComQuebraDeLinhaReduzComoNumaLinha()
    {
        $nome = 'Associação Cultural Escola Livre de Formação em Artes Integradas da Região';
        $bloco = ['text' => '{x}', 'fontSize' => 30, 'fit' => true];

        $this->assertSame(
            $this->tamanhoDaFonte($bloco, ['x' => $nome]),
            $this->tamanhoDaFonte($bloco, ['x' => str_replace(' Escola', "\nEscola", $nome)])
        );
    }

    function testAssinaturaEImagemNoHtml()
    {
        $image = $this->imagemTemporaria(300, 100);

        $config = Layout::normalize(['blocks' => [
            ['type' => 'signature', 'name' => '<b>{agente.nome}</b>', 'role' => "Cargo\nSegunda linha", 'fileId' => 7, 'lineThickness' => 1.5],
            ['type' => 'image', 'fileId' => 7, 'width' => 10, 'keepRatio' => false, 'height' => 20],
            ['type' => 'image', 'fileId' => 99],
        ]]);

        $html = (new PdfRenderer())->html($config, ['agente.nome' => 'Fulana'], null, [7 => $image]);

        $this->assertStringContainsString('&lt;b&gt;Fulana&lt;/b&gt;', $html);
        $this->assertStringContainsString('Cargo<br>Segunda linha', $html);
        $this->assertStringContainsString('border-top: 1.5pt solid', $html);
        $this->assertSame(2, substr_count($html, 'data:image/png;base64,'));
        $this->assertStringContainsString('width: 29.7mm; height: 42mm;', $html);
    }

    function testFonteDoPackNoPdf()
    {
        $config = Layout::normalize(['blocks' => [['text' => 'Olá Montserrat', 'fontFamily' => 'Montserrat', 'bold' => true]]]);

        $pdf = (new PdfRenderer())->render($config, []);

        $this->assertStringStartsWith('%PDF', $pdf);
        $this->assertMatchesRegularExpression('/BaseFont\s*\/[A-Z]{6}\+Montserrat/', $pdf);
    }

    function testAlturaDaLinhaNoPdfSegueOTamanhoDaFonte()
    {
        foreach (['Montserrat', 'DejaVu Sans', 'Great Vibes'] as $font) {
            $config = Layout::normalize(['blocks' => [[
                'text' => "Linha um\nLinha dois\nLinha três", 'fontFamily' => $font, 'fontSize' => 20, 'lineHeight' => 1.5,
            ]]]);

            $pdf = (new PdfRenderer())->render($config, []);

            $this->assertEqualsWithDelta([30.0, 30.0], $this->distanciasEntreLinhas($pdf), 0.5, $font);
        }
    }

    function testCacheDasFontesFicaNaPastaPrivada()
    {
        $dir = PdfRenderer::fontCacheDir();

        $this->assertStringStartsWith(rtrim(PRIVATE_FILES_PATH, '/'), $dir);
        $this->assertSame('0700', substr(sprintf('%o', fileperms($dir)), -4));
    }

    function testPastaDeFontesSemEscritaVaiParaOLog()
    {
        $parent = dirname(PdfRenderer::fontCacheDir());
        $log = $this->capturarLog();

        rename($parent, "{$parent}-guardada");
        file_put_contents($parent, '');
        try {
            PdfRenderer::fontCacheDir();
        } finally {
            unlink($parent);
            rename("{$parent}-guardada", $parent);
        }

        $this->assertTrue($log->hasErrorThatContains('certificate-issuer/fonts'));
    }

    /** Tamanho da fonte, em pt, que o bloco de texto recebe no certificado. */
    private function tamanhoDaFonte(array $block, array $values = []): float
    {
        $html = (new PdfRenderer())->html(Layout::normalize(['blocks' => [$block]]), $values);
        $this->assertSame(1, preg_match('/class="block" style="[^"]*font-size: ([\d.]+)pt/', $html, $match));

        return (float) $match[1];
    }

    /** Distâncias verticais entre as linhas de texto do PDF, em pt. */
    private function distanciasEntreLinhas(string $pdf): array
    {
        preg_match_all('/stream\r?\n(.*?)endstream/s', $pdf, $streams);
        $ys = [];
        foreach ($streams[1] as $stream) {
            $content = @gzuncompress($stream) ?: $stream;
            preg_match_all('/BT [\d.]+ ([\d.]+) Td/', $content, $positions);
            $ys = array_merge($ys, array_map('floatval', $positions[1]));
        }
        $distances = [];
        for ($i = 1; $i < count($ys); $i++) {
            $distances[] = round($ys[$i - 1] - $ys[$i], 2);
        }
        return $distances;
    }
}
