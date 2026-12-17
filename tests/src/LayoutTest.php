<?php

namespace Tests\CertificateIssuer;

use CertificateIssuer\Services\Layout;
use MapasCulturais\Entities\Registration;

/** Saneamento da configuração recebida da tela. */
class LayoutTest extends TestCase
{
    function testSemConfiguracaoUsaPadrao()
    {
        $config = Layout::normalize(null);

        $this->assertFalse($config['enabled']);
        $this->assertNull($config['phase']);
        $this->assertSame([Registration::STATUS_APPROVED], $config['statuses']);
        $this->assertSame('landscape', $config['orientation']);
        $this->assertSame([], $config['blocks']);
    }

    function testAceitaJsonEObjeto()
    {
        $json = Layout::normalize('{"enabled": true, "orientation": "portrait"}');
        $objeto = Layout::normalize((object) ['enabled' => true, 'orientation' => 'portrait']);

        $this->assertTrue($json['enabled']);
        $this->assertSame('portrait', $json['orientation']);
        $this->assertSame($json, $objeto);
    }

    function testFaseDeEmissaoEUmIdOuNula()
    {
        $this->assertSame(12, Layout::normalize(['phase' => '12'])['phase']);

        foreach ([null, '', 'x', 0, -1, [12]] as $value) {
            $this->assertNull(Layout::normalize(['phase' => $value])['phase']);
        }
    }

    function testDescartaStatusInvalidos()
    {
        $config = Layout::normalize(['statuses' => [10, '8', 99, 'x', 10]]);

        $this->assertSame([10, 8], $config['statuses']);
    }

    function testStatusDaTelaComOsNomesDoCore()
    {
        $options = array_column(Layout::statusOptions(), 'label', 'value');

        $this->assertSame(Layout::STATUSES, array_keys($options));
        foreach ($options as $status => $label) {
            $this->assertSame(Registration::getStatusNameById($status), $label);
        }
    }

    function testStatusDaTelaSeguemOGanchoDeNomesDoCore()
    {
        $this->app->hook('entity(Registration).statusesNames', function (&$statuses) {
            $statuses[Registration::STATUS_APPROVED] = 'Habilitada';
        });

        $options = array_column(Layout::statusOptions(), 'label', 'value');

        $this->assertSame('Habilitada', $options[Registration::STATUS_APPROVED]);
    }

    function testLimitaValoresDoBloco()
    {
        $bloco = Layout::normalizeBlock([
            'x' => -5,
            'y' => 150,
            'width' => 0,
            'fontSize' => 999,
            'fontFamily' => 'Comic Sans',
            'color' => 'red;background:url(x)',
            'align' => 'middle',
            'lineHeight' => 10,
        ]);

        $this->assertSame(0.0, $bloco['x']);
        $this->assertSame(100.0, $bloco['y']);
        $this->assertSame(1.0, $bloco['width']);
        $this->assertSame(120.0, $bloco['fontSize']);
        $this->assertSame(Layout::blockDefaults()['fontFamily'], $bloco['fontFamily']);
        $this->assertSame('#000000', $bloco['color']);
        $this->assertSame('left', $bloco['align']);
        $this->assertSame(3.0, $bloco['lineHeight']);
    }

    function testMantemValoresValidos()
    {
        $bloco = Layout::normalizeBlock([
            'text' => 'Olá',
            'x' => 12.345,
            'fontFamily' => 'Times',
            'color' => '#A0522D',
            'align' => 'center',
            'bold' => 1,
            'fit' => true,
        ]);

        $this->assertSame('Olá', $bloco['text']);
        $this->assertSame(12.35, $bloco['x']);
        $this->assertSame('Times', $bloco['fontFamily']);
        $this->assertSame('#a0522d', $bloco['color']);
        $this->assertSame('center', $bloco['align']);
        $this->assertTrue($bloco['bold']);
        $this->assertTrue($bloco['fit']);
    }

    function testLimitaQuantidadeDeBlocos()
    {
        $config = Layout::normalize(['blocks' => array_fill(0, 50, ['text' => 'x'])]);

        $this->assertCount(Layout::MAX_BLOCKS, $config['blocks']);
    }

    function testValorNaoNumericoUsaPadraoDoCampo()
    {
        $block = Layout::normalize(['blocks' => [[
            'text' => 'x', 'x' => '', 'fontSize' => 'abc', 'width' => null, 'lineHeight' => '', 'maxLines' => '',
        ]]])['blocks'][0];
        $defaults = Layout::blockDefaults();

        $this->assertEquals($defaults['x'], $block['x']);
        $this->assertEquals($defaults['fontSize'], $block['fontSize']);
        $this->assertEquals($defaults['width'], $block['width']);
        $this->assertEquals($defaults['lineHeight'], $block['lineHeight']);
        $this->assertSame($defaults['maxLines'], $block['maxLines']);
    }

    function testBlocoSemTipoViraTexto()
    {
        $bloco = Layout::normalizeBlock(['type' => 'script', 'text' => 'x']);

        $this->assertSame('text', $bloco['type']);
        $this->assertSame('x', $bloco['text']);
    }

    function testAssinaturaSaneada()
    {
        $bloco = Layout::normalizeBlock([
            'type' => 'signature',
            'name' => 'Nome',
            'role' => "Cargo\nlinha 2",
            'lineColor' => 'red',
            'lineThickness' => 99,
            'fileId' => 'abc',
            'imageHeight' => 1,
            'text' => 'ignorado',
        ]);

        $this->assertSame('signature', $bloco['type']);
        $this->assertSame('Nome', $bloco['name']);
        $this->assertSame("Cargo\nlinha 2", $bloco['role']);
        $this->assertSame(Layout::blockDefaults('signature')['lineColor'], $bloco['lineColor']);
        $this->assertSame(5.0, $bloco['lineThickness']);
        $this->assertNull($bloco['fileId']);
        $this->assertSame(3.0, $bloco['imageHeight']);
        $this->assertArrayNotHasKey('text', $bloco);
    }

    function testImagemSaneada()
    {
        $bloco = Layout::normalizeBlock(['type' => 'image', 'fileId' => '42', 'opacity' => 3, 'keepRatio' => false, 'height' => 500, 'fontFamily' => 'Lato']);

        $this->assertSame(42, $bloco['fileId']);
        $this->assertSame(1.0, $bloco['opacity']);
        $this->assertFalse($bloco['keepRatio']);
        $this->assertSame(100.0, $bloco['height']);
        $this->assertArrayNotHasKey('fontFamily', $bloco);
    }

    function testFonteDoPackAceita()
    {
        foreach (array_keys(Layout::FONTS) as $font) {
            $this->assertSame($font, Layout::normalizeBlock(['fontFamily' => $font])['fontFamily']);
        }
    }

    function testArquivosDasFontesDoPackExistem()
    {
        foreach (Layout::FONTS as $font) {
            if ($font['files']) {
                $this->assertFileExists(Layout::fontsDir() . "/{$font['files']}-Regular.ttf");
            }
        }
    }
}
