<?php

namespace Tests\CertificateIssuer;

use CertificateIssuer\Services\Template;

/** Texto dos blocos: placeholders, marcação e escape. */
class TemplateTest extends TestCase
{
    function testTrocaPlaceholdersPelosValores()
    {
        $html = Template::render('Certifica que {field_1}, CNPJ {field_2}.', [
            'field_1' => 'Associação X',
            'field_2' => '11.222.333/0001-81',
        ]);

        $this->assertSame('Certifica que Associação X, CNPJ 11.222.333/0001-81.', $html);
    }

    function testPlaceholderSemValorFicaVazio()
    {
        $this->assertSame('Nome: .', Template::render('Nome: {field_99}.', []));
    }

    function testEscapaOTextoEOsValores()
    {
        $html = Template::render('<b>{field_1}</b>', ['field_1' => '<script>alert(1)</script>']);

        $this->assertStringNotContainsString('<script>', $html);
        $this->assertStringNotContainsString('<b>', $html);
        $this->assertSame('&lt;b&gt;&lt;script&gt;alert(1)&lt;/script&gt;&lt;/b&gt;', $html);
    }

    function testNegritoItalicoEQuebraDeLinha()
    {
        $html = Template::render("é uma **Escola Livre**\ncom _trajetória_", []);

        $this->assertSame('é uma <strong>Escola Livre</strong><br>com <em>trajetória</em>', $html);
    }

    function testMarcacaoNoValorNaoViraHtml()
    {
        $html = Template::render('{field_1}', ['field_1' => '**negrito**']);

        $this->assertSame('**negrito**', $html);
    }

    function testSublinhadoDentroDoPlaceholderNaoViraItalico()
    {
        $html = Template::render('{field_1} e {field_2}', ['field_1' => 'A', 'field_2' => 'B']);

        $this->assertSame('A e B', $html);
    }

    function testValorComQuebraDeLinhaFicaEmUmaLinha()
    {
        $html = Template::render("{field_1}\nCNPJ", ['field_1' => " Instituto Arte\nViva  \r\n Cultural "]);

        $this->assertSame('Instituto Arte Viva Cultural<br>CNPJ', $html);
    }

    function testTextoPuroIgualAoImpresso()
    {
        $this->assertSame('**X** e A B', Template::plain('**{field_1}** e {field_2}', ['field_1' => '**X**', 'field_2' => "A\nB"]));
    }

    function testTextoPuroSemMarcacao()
    {
        $this->assertSame('Escola Livre X', Template::plain('**Escola Livre** {field_1}', ['field_1' => 'X']));
    }

    function testNomeDeArquivoSeguro()
    {
        $nome = Template::fileName('certificado {inscricao.numero} / Ação', ['inscricao.numero' => 'on-123']);

        $this->assertSame('certificado-on-123-Acao.pdf', $nome);
    }

    function testValorNaoQuebraONomeDoArquivo()
    {
        $names = [
            'a"b' => 'a-b.pdf',
            "a\r\nSet-Cookie: x=1" => 'a-Set-Cookie-x-1.pdf',
            'a;b' => 'a-b.pdf',
            '../../etc/passwd' => 'etc-passwd.pdf',
            '..' => 'certificado.pdf',
            str_repeat('a', 300) => str_repeat('a', 150) . '.pdf',
        ];

        foreach ($names as $value => $name) {
            $this->assertSame($name, Template::fileName('{field_1}', ['field_1' => $value]));
        }
    }

    function testNomeDeArquivoVazioUsaPadrao()
    {
        $this->assertSame('certificado.pdf', Template::fileName('{field_1}', []));
    }
}
