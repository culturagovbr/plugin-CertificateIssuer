<?php

namespace CertificateIssuer\Services;

use MapasCulturais\Entities\Opportunity;
use MapasCulturais\i;

/**
 * Fase cujo resultado vale para a emissão do certificado.
 * Sem fase configurada, vale a publicação final do resultado.
 */
class IssuingPhase
{
    /** A fase configurada, ou null quando ela não é uma das fases da oportunidade. */
    public static function find(Opportunity $opportunity, ?int $id): ?Opportunity
    {
        if (!$id) {
            return $opportunity->firstPhase->lastPhase;
        }

        foreach ((array) $opportunity->firstPhase->allPhases as $phase) {
            if ((int) $phase->id === $id) {
                return $phase;
            }
        }

        return null;
    }

    /** Fases para a tela: valor gravado, nome, se o resultado está publicado e os status com os nomes da fase. */
    public static function options(Opportunity $opportunity): array
    {
        return array_map(fn(Opportunity $phase) => [
            'value' => $phase->isLastPhase ? null : (int) $phase->id,
            'label' => self::label($phase),
            'published' => (bool) $phase->publishedRegistrations,
            'statuses' => Layout::statusOptions((array) $phase->statusLabels),
        ], (array) $opportunity->firstPhase->allPhases);
    }

    /** Nome da fase com o da avaliação, como na configuração de fases do core. */
    private static function label(Opportunity $phase): string
    {
        $name = $phase->isFirstPhase ? i::__('Período de inscrição') : (string) $phase->name;
        $evaluation = (string) $phase->evaluationMethodConfiguration?->name;

        if ($evaluation === '') {
            return $name;
        }

        return $phase->isFirstPhase || $phase->isDataCollection ? "{$name} / {$evaluation}" : $evaluation;
    }
}
