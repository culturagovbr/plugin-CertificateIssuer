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

    /** Texto que cada tipo de campo gera a partir do valor gravado. */
    static function tiposDeCampo(): array
    {
        return [
            'número' => ['1500.5', 'number', '1500.5'],
            'moeda' => ['1500.5', 'currency', '1500.5'],
            'seleção' => ['"Opção A"', 'select', 'Opção A'],
            'seleção múltipla' => ['["A","B"]', 'multiselect', 'A, B'],
            'data com hora' => ['2026-12-09 10:30:00', 'date', '09/12/2026'],
            'lista de objetos' => ['[{"title":"Site","value":"https://exemplo.org"}]', 'links', ''],
            'objeto' => ['{"nome":"Maria","cpf":"12345678909"}', 'agent-owner-field', 'Maria, 12345678909'],
            'texto entre aspas' => ['"Rua A, 10"', 'text', 'Rua A, 10'],
            'documento fora do tamanho' => ['123', 'cpf', '123'],
        ];
    }

    /** @dataProvider tiposDeCampo */
    function testTextoPorTipoDeCampo(string $gravado, string $tipo, string $esperado)
    {
        $this->assertSame($esperado, RegistrationData::format($gravado, $tipo));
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

    function testCampoDaFaseIntermediariaEntraNaListaENosValores()
    {
        $this->cenario(fase_intermediaria: true);

        $fields = array_column(RegistrationData::availableFields($this->opportunity), null, 'key');

        $this->assertSame('Certidão', $fields[$this->fieldCertidao]['title']);
        $this->assertSame($this->middlePhase->name, $fields[$this->fieldCertidao]['phase']);
        $this->assertSame('Inscrição', $fields[$this->fieldRazao]['phase']);

        $values = RegistrationData::values($this->finalRegistration->refreshed());

        $this->assertSame(self::CERTIDAO, $values[$this->fieldCertidao]);
        $this->assertSame(self::RAZAO_SOCIAL, $values[$this->fieldRazao]);
    }

    function testValorDaFaseDonaDoCampoPrevalece()
    {
        $this->cenario(fase_intermediaria: true);

        $this->gravarMeta($this->middleRegistration->id, $this->fieldRazao, 'Razão gravada em outra fase');
        $this->gravarMeta($this->registration->id, $this->fieldCertidao, 'Certidão gravada em outra fase');

        $values = RegistrationData::values($this->finalRegistration->refreshed());

        $this->assertSame(self::RAZAO_SOCIAL, $values[$this->fieldRazao]);
        $this->assertSame(self::CERTIDAO, $values[$this->fieldCertidao]);
    }

    function testValorDeOutraFaseEntraQuandoAFaseDonaNaoTem()
    {
        $this->cenario(fase_intermediaria: true);

        $this->app->conn->executeStatement(
            'DELETE FROM registration_meta WHERE object_id = ? AND key = ?',
            [$this->middleRegistration->id, $this->fieldCertidao]
        );
        $this->gravarMeta($this->registration->id, $this->fieldCertidao, 'Certidão gravada em outra fase');

        $values = RegistrationData::values($this->finalRegistration->refreshed());

        $this->assertSame('Certidão gravada em outra fase', $values[$this->fieldCertidao]);
    }

    static function statusForaDasFases(): array
    {
        return [
            'lixeira' => [-10],
            'desativada' => [-9],
            'rascunho' => [0],
        ];
    }

    /** @dataProvider statusForaDasFases */
    function testFaseForaDaListaDeFasesDoCoreFicaDeFora(int $status)
    {
        $this->cenario(fase_intermediaria: true);

        $this->app->conn->executeStatement('UPDATE opportunity SET status = ? WHERE id = ?', [$status, $this->middlePhase->id]);
        $this->app->em->clear();

        $keys = array_column(RegistrationData::availableFields($this->opportunity->refreshed()), 'key');
        $values = RegistrationData::values($this->finalRegistration->refreshed());

        $this->assertNotContains($this->fieldCertidao, $keys);
        $this->assertArrayNotHasKey($this->fieldCertidao, $values);
    }

    function testTiposSemTextoFicamDeFora()
    {
        $this->cenario();

        $this->opportunityBuilder->firstPhase()
            ->createStep('etapa de listas')
            ->createField('redes', 'links', title: 'Redes')
            ->createField('equipe', 'persons', title: 'Equipe', flush: true);
        $field_redes = $this->opportunityBuilder->getFieldName('redes');
        $field_equipe = $this->opportunityBuilder->getFieldName('equipe');

        $this->gravarMeta($this->registration->id, $field_redes, '[{"title":"Site","value":"https://exemplo.org"}]');
        $this->gravarMeta($this->registration->id, $field_equipe, '["Maria","João"]');

        $keys = array_column(RegistrationData::availableFields($this->opportunity), 'key');
        $values = RegistrationData::values($this->inscricao());

        $this->assertNotContains($field_redes, $keys);
        $this->assertNotContains($field_equipe, $keys);
        $this->assertArrayNotHasKey($field_redes, $values);
        $this->assertArrayNotHasKey($field_equipe, $values);
    }

    /** Grava um metadado na inscrição direto no banco, sem a validação do formulário. */
    private function gravarMeta(int $registration_id, string $key, string $value): void
    {
        $this->app->conn->executeStatement(
            "INSERT INTO registration_meta (id, object_id, key, value) VALUES (nextval('registration_meta_id_seq'), ?, ?, ?)",
            [$registration_id, $key, $value]
        );
    }
}
