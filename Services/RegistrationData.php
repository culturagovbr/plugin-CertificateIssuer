<?php

namespace CertificateIssuer\Services;

use MapasCulturais\App;
use MapasCulturais\Entities\Opportunity;
use MapasCulturais\Entities\Registration;
use MapasCulturais\i;
use MapasCulturais\Utils;

/**
 * Valores que preenchem os placeholders do certificado: campos do formulário,
 * de qualquer fase da oportunidade, e dados fixos da inscrição e do agente.
 */
class RegistrationData
{
    /** Tipos de campo sem valor de texto para o certificado. */
    const IGNORED_TYPES = ['file', 'section', 'persons', 'links', 'addresses', 'space-field'];

    /** Prefixo da chave dos campos do formulário, seguido do id do campo. */
    const FIELD_PREFIX = 'field_';

    /** Placeholders que não dependem do formulário. */
    public static function fixedPlaceholders(): array
    {
        return [
            ['key' => 'inscricao.numero', 'label' => i::__('Número da inscrição')],
            ['key' => 'inscricao.categoria', 'label' => i::__('Categoria')],
            ['key' => 'inscricao.faixa', 'label' => i::__('Faixa')],
            ['key' => 'inscricao.tipoProponente', 'label' => i::__('Tipo de proponente')],
            ['key' => 'agente.nome', 'label' => i::__('Nome do agente responsável')],
            ['key' => 'agente.nomeCompleto', 'label' => i::__('Nome completo do agente responsável')],
            ['key' => 'agente.documento', 'label' => i::__('CPF/CNPJ do agente responsável')],
            ['key' => 'oportunidade.nome', 'label' => i::__('Nome da oportunidade')],
            ['key' => 'data.emissao', 'label' => i::__('Data de emissão (dd/mm/aaaa)')],
            ['key' => 'data.extenso', 'label' => i::__('Data de emissão por extenso')],
        ];
    }

    /** Campos do formulário de todas as fases que podem entrar no certificado. */
    public static function availableFields(Opportunity $opportunity): array
    {
        $first_phase = $opportunity->firstPhase;
        $phase_ids = self::phaseIds($first_phase);

        $rows = App::i()->em->getConnection()->fetchAllAssociative(
            'SELECT f.id, f.title, f.field_type, f.opportunity_id, o.name AS phase_name
               FROM registration_field_configuration f
               JOIN opportunity o ON o.id = f.opportunity_id
              WHERE f.opportunity_id IN (?)
              ORDER BY o.id, f.display_order, f.id',
            [$phase_ids],
            [\Doctrine\DBAL\ArrayParameterType::INTEGER]
        );

        $fields = [];
        foreach ($rows as $row) {
            if (in_array($row['field_type'], self::IGNORED_TYPES, true)) {
                continue;
            }

            $fields[] = [
                'key' => self::FIELD_PREFIX . $row['id'],
                'title' => $row['title'],
                'type' => $row['field_type'],
                'phase' => (int) $row['opportunity_id'] === $first_phase->id ? i::__('Inscrição') : $row['phase_name'],
            ];
        }

        return $fields;
    }

    /** Valores reais da inscrição, para o PDF. */
    public static function values(Registration $registration, ?\DateTimeInterface $date = null): array
    {
        $opportunity = $registration->opportunity->firstPhase;
        $owner = $registration->owner;

        $values = self::fieldValues($registration);

        $date = $date ?: new \DateTime();

        // Lê os metadados privados do agente responsável, sem controle de acesso.
        $app = App::i();
        $app->disableAccessControl();
        try {
            $full_name = (string) ($owner->nomeCompleto ?: $owner->name);
            $document = self::document((string) ($owner->cnpj ?: $owner->documento));
        } finally {
            $app->enableAccessControl();
        }

        return $values + [
            'inscricao.numero' => (string) $registration->number,
            'inscricao.categoria' => (string) $registration->category,
            'inscricao.faixa' => (string) $registration->range,
            'inscricao.tipoProponente' => (string) $registration->proponentType,
            'agente.nome' => (string) $owner->name,
            'agente.nomeCompleto' => $full_name,
            'agente.documento' => $document,
            'oportunidade.nome' => (string) $opportunity->name,
            'data.emissao' => $date->format('d/m/Y'),
            'data.extenso' => self::longDate($date),
        ];
    }

    /** Valores de exemplo para a prévia: o título de cada campo entre colchetes. */
    public static function sampleValues(Opportunity $opportunity, ?\DateTimeInterface $date = null): array
    {
        $values = [];

        foreach (self::availableFields($opportunity) as $field) {
            $values[$field['key']] = "[{$field['title']}]";
        }

        foreach (self::fixedPlaceholders() as $placeholder) {
            $values[$placeholder['key']] = "[{$placeholder['label']}]";
        }

        $date = $date ?: new \DateTime();
        $values['oportunidade.nome'] = (string) $opportunity->firstPhase->name;
        $values['data.emissao'] = $date->format('d/m/Y');
        $values['data.extenso'] = self::longDate($date);

        return $values;
    }

    /** Valores `field_X` da inscrição em todas as fases, pelo número da inscrição. */
    public static function fieldValues(Registration $registration): array
    {
        $conn = App::i()->em->getConnection();
        $phase_ids = self::phaseIds($registration->opportunity->firstPhase);

        $registrations = $conn->fetchAllKeyValue(
            'SELECT id, opportunity_id FROM registration WHERE number = ? AND opportunity_id IN (?)',
            [$registration->number, $phase_ids],
            [\Doctrine\DBAL\ParameterType::STRING, \Doctrine\DBAL\ArrayParameterType::INTEGER]
        );

        if (!$registrations) {
            return [];
        }

        $fields = $conn->fetchAllAssociativeIndexed(
            'SELECT id, field_type, opportunity_id FROM registration_field_configuration WHERE opportunity_id IN (?)',
            [$phase_ids],
            [\Doctrine\DBAL\ArrayParameterType::INTEGER]
        );

        $metas = $conn->fetchAllAssociative(
            "SELECT object_id, key, value FROM registration_meta WHERE object_id IN (?) AND key LIKE ? ORDER BY object_id",
            [array_keys($registrations), addcslashes(self::FIELD_PREFIX, '_%') . '%'],
            [\Doctrine\DBAL\ArrayParameterType::INTEGER, \Doctrine\DBAL\ParameterType::STRING]
        );

        $values = [];
        foreach ($metas as $meta) {
            $field_id = (int) substr($meta['key'], strlen(self::FIELD_PREFIX));
            $field = $fields[$field_id] ?? null;

            if (!$field || in_array($field['field_type'], self::IGNORED_TYPES, true)) {
                continue;
            }

            $value = self::format((string) $meta['value'], $field['field_type']);
            if ($value === '') {
                continue;
            }

            // Prefere o valor gravado na fase dona do campo.
            $own_phase = (int) $registrations[$meta['object_id']] === (int) $field['opportunity_id'];
            if ($own_phase || !isset($values[$meta['key']])) {
                $values[$meta['key']] = $value;
            }
        }

        return $values;
    }

    /** Texto do valor gravado, conforme o tipo do campo. */
    public static function format(string $value, string $field_type): string
    {
        $decoded = json_decode($value, true);

        if (is_array($decoded)) {
            $parts = array_filter(array_map(
                fn($item) => is_scalar($item) ? trim((string) $item) : '',
                array_values($decoded)
            ), fn($item) => $item !== '');

            return implode(', ', $parts);
        }

        if (is_bool($decoded) || $decoded === null && trim($value) === 'null') {
            return '';
        }

        if (is_string($decoded)) {
            $value = $decoded;
        }

        $value = trim($value);

        if (in_array($field_type, ['cpf', 'cnpj'], true)) {
            return self::document($value);
        }

        if ($field_type === 'date' && preg_match('/^(\d{4})-(\d{2})-(\d{2})/', $value, $date)) {
            return "{$date[3]}/{$date[2]}/{$date[1]}";
        }

        return $value;
    }

    /** CPF ou CNPJ com máscara; outro conteúdo volta como veio. */
    public static function document(string $value): string
    {
        $digits = preg_replace('/\D/', '', $value);

        if (strlen($digits) === 11 || strlen($digits) === 14) {
            return Utils::formatCnpjCpf($digits);
        }

        return trim($value);
    }

    /** Data com o mês por extenso, como "9 de março de 2026". */
    public static function longDate(\DateTimeInterface $date): string
    {
        $months = [
            1 => i::__('janeiro'), i::__('fevereiro'), i::__('março'), i::__('abril'), i::__('maio'), i::__('junho'),
            i::__('julho'), i::__('agosto'), i::__('setembro'), i::__('outubro'), i::__('novembro'), i::__('dezembro'),
        ];

        return sprintf(i::__('%1$s de %2$s de %3$s'), $date->format('j'), $months[(int) $date->format('n')], $date->format('Y'));
    }

    /** Ids das fases da oportunidade, como o core as lista. */
    public static function phaseIds(Opportunity $first_phase): array
    {
        return array_map(fn(Opportunity $phase) => (int) $phase->id, $first_phase->allPhases);
    }
}
