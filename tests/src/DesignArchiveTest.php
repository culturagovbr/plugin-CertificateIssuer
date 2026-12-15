<?php

namespace Tests\CertificateIssuer;

use CertificateIssuer\Services\DesignArchive;
use CertificateIssuer\Services\DesignArchiveException;
use CertificateIssuer\Services\DesignPackage;

/** Formato do zip do design: ida e volta e recusa do que foge do formato. */
class DesignArchiveTest extends TestCase
{
    private DesignArchive $archive;

    /** Pacotes lidos no teste, com a pasta temporária apagada no fim. */
    private array $packages = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->archive = new DesignArchive();
    }

    protected function tearDown(): void
    {
        array_map(fn(DesignPackage $package) => $package->cleanup(), $this->packages);
        parent::tearDown();
    }

    function testIdaEVoltaMantemODesignEAsImagens()
    {
        $fundo = $this->imagemTemporaria(30, 20);
        $logo = $this->imagemTemporaria(4, 2);
        $blocks = [
            ['type' => 'text', 'text' => 'Olá {agente.nome}'],
            ['type' => 'image', 'image' => 'imagens/01.png'],
        ];

        $zip = $this->temporario($this->archive->write([
            'orientation' => 'portrait',
            'fileName' => 'cert-{inscricao.numero}',
            'background' => 'fundo.png',
            'images' => [['file' => 'imagens/01.png', 'name' => 'logo.png', 'description' => 'Logo']],
            'blocks' => $blocks,
        ], ['fundo.png' => $fundo, 'imagens/01.png' => $logo]));

        $package = $this->ler($zip);

        $this->assertSame('portrait', $package->design['orientation']);
        $this->assertSame('cert-{inscricao.numero}', $package->design['fileName']);
        $this->assertSame($blocks, $package->design['blocks']);
        $this->assertSame([['file' => 'imagens/01.png', 'name' => 'logo.png', 'description' => 'Logo']], $package->design['images']);
        $this->assertFileEquals($fundo, $package->background);
        $this->assertFileEquals($logo, $package->images['imagens/01.png']);
    }

    function testDesignSemArteNemImagens()
    {
        $package = $this->ler($this->zipTemporario(['design.json' => $this->designJson()]));

        $this->assertNull($package->background);
        $this->assertSame([], $package->images);
    }

    function testAceitaAEntradaDaPastaDeImagens()
    {
        $package = $this->ler($this->zipTemporario([
            'design.json' => $this->designJson(['images' => [['file' => 'imagens/01.png']], 'blocks' => [['type' => 'image', 'image' => 'imagens/01.png']]]),
            'imagens/' => '',
            'imagens/01.png' => file_get_contents($this->imagemTemporaria(2, 2)),
        ]));

        $this->assertCount(1, $package->images);
    }

    static function zipsInvalidos(): array
    {
        return [
            'caminho com ..' => [['design.json' => '{}', '../fora.png' => 'x']],
            'caminho absoluto' => [['design.json' => '{}', '/etc/fora.png' => 'x']],
            'arquivo fora da lista' => [['design.json' => '{}', 'script.php' => '<?php']],
            'imagem fora da pasta' => [['design.json' => '{}', 'outra/01.png' => 'x']],
            'sem design.json' => [['fundo.png' => 'x']],
            'quebra de linha no nome' => [['design.json' => '{}', "fundo.png\n" => 'x']],
        ];
    }

    /** @dataProvider zipsInvalidos */
    function testRecusaZipForaDoFormato(array $entradas)
    {
        $this->assertRecusado($this->zipTemporario($entradas));
    }

    function testRecusaArquivoQueNaoEZip()
    {
        $path = $this->temporario(sys_get_temp_dir() . '/certificate-issuer-' . uniqid() . '.zip');
        file_put_contents($path, 'não é zip');

        $this->assertRecusado($path);
    }

    function testRecusaEntradasDemais()
    {
        $entradas = ['design.json' => $this->designJson()];
        for ($i = 1; $i <= DesignArchive::MAX_ENTRIES; $i++) {
            $entradas[sprintf('imagens/%02d.png', $i)] = 'x';
        }

        $this->assertRecusado($this->zipTemporario($entradas));
    }

    function testRecusaDesignJsonGrandeDemais()
    {
        $this->assertRecusado($this->zipTemporario([
            'design.json' => $this->designJson(['fileName' => str_repeat('a', DesignArchive::MAX_DESIGN_BYTES)]),
        ]));
    }

    function testRecusaJsonInvalidoOuDeOutroPluginOuFormato()
    {
        $this->assertRecusado($this->zipTemporario(['design.json' => '{quebrado']));
        $this->assertRecusado($this->zipTemporario(['design.json' => $this->designJson(['plugin' => 'Outro'])]));
        $this->assertRecusado($this->zipTemporario(['design.json' => $this->designJson(['format' => 2])]));
    }

    function testRecusaImagemQueNaoEImagem()
    {
        $this->assertRecusado($this->zipTemporario([
            'design.json' => $this->designJson(['images' => [['file' => 'imagens/01.png']], 'blocks' => [['type' => 'image', 'image' => 'imagens/01.png']]]),
            'imagens/01.png' => '<?php echo 1;',
        ]), 'não é uma imagem');
    }

    function testRecusaJpgComExtensaoPng()
    {
        $jpg = $this->temporario(sys_get_temp_dir() . '/certificate-issuer-' . uniqid() . '.jpg');
        $image = imagecreatetruecolor(2, 2);
        imagejpeg($image, $jpg);
        imagedestroy($image);

        $this->assertRecusado($this->zipTemporario([
            'design.json' => $this->designJson(['background' => 'fundo.png']),
            'fundo.png' => file_get_contents($jpg),
        ]));
    }

    function testRecusaImagemListadaQueNenhumBlocoUsa()
    {
        $this->assertRecusado($this->zipTemporario([
            'design.json' => $this->designJson(['images' => [['file' => 'imagens/01.png']]]),
            'imagens/01.png' => file_get_contents($this->imagemTemporaria(2, 2)),
        ]), 'nenhum bloco usa');
    }

    function testRecusaBlocosDemais()
    {
        $blocks = array_fill(0, \CertificateIssuer\Services\Layout::MAX_BLOCKS + 1, ['type' => 'text', 'text' => 'a']);

        $this->assertRecusado($this->zipTemporario(['design.json' => $this->designJson(['blocks' => $blocks])]), 'blocos');
    }

    static function valoresComTipoErrado(): array
    {
        return [
            'imagem do bloco como lista' => [['blocks' => [['type' => 'image', 'image' => ['imagens/01.png']]]]],
            'texto do bloco como lista' => [['blocks' => [['type' => 'text', 'text' => ['a']]]]],
            'nome do arquivo como lista' => [['fileName' => ['a']]],
            'orientação como número' => [['orientation' => 1]],
        ];
    }

    /** @dataProvider valoresComTipoErrado */
    function testRecusaValorComTipoErrado(array $changes)
    {
        $this->assertRecusado($this->zipTemporario(['design.json' => $this->designJson($changes)]));
    }

    function testRecusaImagemCitadaQueNaoEstaNoZip()
    {
        $this->assertRecusado($this->zipTemporario([
            'design.json' => $this->designJson(['images' => [['file' => 'imagens/01.png']], 'blocks' => [['type' => 'image', 'image' => 'imagens/01.png']]]),
        ]), 'não tem a imagem');
        $this->assertRecusado($this->zipTemporario([
            'design.json' => $this->designJson(['blocks' => [['type' => 'image', 'image' => 'imagens/02.png']]]),
        ]), 'não está no zip');
    }

    function testRecusaNaoDeixaAPastaTemporaria()
    {
        $antes = glob(sys_get_temp_dir() . '/certificate-issuer-design-*', GLOB_ONLYDIR);

        $this->assertRecusado($this->zipTemporario([
            'design.json' => $this->designJson(['images' => [['file' => 'imagens/01.png']], 'blocks' => [['type' => 'image', 'image' => 'imagens/01.png']]]),
            'imagens/01.png' => 'não é imagem',
        ]));

        $this->assertSame($antes, glob(sys_get_temp_dir() . '/certificate-issuer-design-*', GLOB_ONLYDIR));
    }

    function testCleanupApagaAPastaTemporaria()
    {
        $package = $this->ler($this->zipTemporario([
            'design.json' => $this->designJson(['images' => [['file' => 'imagens/01.png']], 'blocks' => [['type' => 'image', 'image' => 'imagens/01.png']]]),
            'imagens/01.png' => file_get_contents($this->imagemTemporaria(2, 2)),
        ]));
        $dir = dirname($package->images['imagens/01.png']);

        $package->cleanup();

        $this->assertDirectoryDoesNotExist($dir);
    }

    private function ler(string $zip): DesignPackage
    {
        return $this->packages[] = $this->archive->read($zip);
    }

    private function assertRecusado(string $zip, string $mensagem = ''): void
    {
        try {
            $this->packages[] = $this->archive->read($zip);
            $this->fail('O zip deveria ser recusado.');
        } catch (DesignArchiveException $e) {
            $this->assertNotSame('', $e->getMessage());
            $this->assertStringContainsString($mensagem, $e->getMessage());
        }
    }

    private function designJson(array $changes = []): string
    {
        return json_encode(array_replace([
            'plugin' => DesignArchive::PLUGIN,
            'format' => DesignArchive::FORMAT,
            'orientation' => 'landscape',
            'fileName' => 'certificado',
            'background' => null,
            'images' => [],
            'blocks' => [],
        ], $changes));
    }
}
