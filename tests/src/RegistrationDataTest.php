<?php

namespace Tests\CertificateIssuer;

use CertificateIssuer\Services\RegistrationData;

/** Valores dos placeholders a partir da inscrição. */
class RegistrationDataTest extends TestCase
{
    function testFormataDocumentosDatasEListas()
    {
        $this->assertSame('11.222.333/0001-81', RegistrationData::format('11222333000181', 'cnpj'));
        $this->assertSame('11.222.333/0001-81', RegistrationData::format('"11.222.333/0001-81"', 'cnpj'));
        $this->assertSame('123.456.789-09', RegistrationData::format('12345678909', 'cpf'));
        $this->assertSame('09/12/2026', RegistrationData::format('2026-12-09', 'date'));
        $this->assertSame('Música, Dança', RegistrationData::format('["Música","Dança"]', 'checkboxes'));
        $this->assertSame('Nome', RegistrationData::format('  Nome  ', 'text'));
    }

    function testDataPorExtenso()
    {
        $this->assertSame('9 de dezembro de 2026', RegistrationData::longDate(new \DateTime('2026-12-09')));
    }

    function testCamposDaPrimeiraFaseValemNaFaseFinal()
    {
        $this->cenario();

        $values = RegistrationData::values($this->finalRegistration->refreshed(), new \DateTime('2026-12-09'));

        $this->assertSame(self::RAZAO_SOCIAL, $values[$this->fieldRazao]);
        $this->assertSame('11.222.333/0001-81', $values[$this->fieldCnpj]);
        $this->assertSame($this->registration->number, $values['inscricao.numero']);
        $this->assertSame('09/12/2026', $values['data.emissao']);
    }

    function testListaOsCamposDoFormulario()
    {
        $this->cenario();

        $keys = array_column(RegistrationData::availableFields($this->lastPhase), 'title', 'key');

        $this->assertSame('Razão Social', $keys[$this->fieldRazao]);
        $this->assertSame('CNPJ', $keys[$this->fieldCnpj]);
    }

    function testPreviaUsaOTituloDoCampo()
    {
        $this->cenario();

        $values = RegistrationData::sampleValues($this->opportunity);

        $this->assertSame('[Razão Social]', $values[$this->fieldRazao]);
    }

    function testBooleanoENuloNaoViramTexto()
    {
        $this->assertSame('', RegistrationData::format('true', 'checkbox'));
        $this->assertSame('', RegistrationData::format('false', 'checkbox'));
        $this->assertSame('', RegistrationData::format('null', 'text'));
    }

    function testDadosPrivadosDoAgenteSaemParaQuemNaoControlaOAgente()
    {
        $this->cenario();

        $this->app->disableAccessControl();
        $agent = $this->registration->owner;
        $agent->nomeCompleto = 'Nome Completo do Responsável';
        $agent->documento = '123.456.789-09';
        $agent->save(true);
        $this->app->enableAccessControl();

        $this->login($this->userDirector->createUser());

        $values = RegistrationData::values($this->inscricao());

        $this->assertSame('Nome Completo do Responsável', $values['agente.nomeCompleto']);
        $this->assertSame('123.456.789-09', $values['agente.documento']);
    }
}
