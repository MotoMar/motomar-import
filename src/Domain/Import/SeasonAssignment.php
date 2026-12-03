<?php

declare(strict_types=1);

namespace App\Domain\Import;

use App\Domain\Tire\RowField;

/**
 * Sezony i nazwy nowych modeli z formularza kroku 3, wpisane w mapowanie z sesji.
 *
 * Model bez sezonu bierze sezon z `SeasonSuggestion`, nie z formularza: jego
 * kafelki są wyłączone, więc przeglądarka nic nie wysyła, a wysłanej ręcznie
 * wartości nie przyjmujemy (AKN-1000).
 */
final class SeasonAssignment
{
    /**
     * @param array<string, mixed>             $mapping              z sesji, po kroku 2
     * @param array<string, mixed>             $models               z sesji, `CsvParser::extractUniqueModels()`
     * @param array<int, array<string, mixed>> $seasons              z `TireRepository::allSeasons()`
     * @param array<string, int>               $vehicleTypeShortcuts z `Bootstrap::vehicleTypeShortcuts()`
     * @param array<string, mixed>             $seasonPost           pole `season` formularza
     * @param array<string, mixed>             $modelNamePost        pole `model_name` formularza
     *
     * @return array{mapping: array<string, mixed>, unassigned: string|null} `unassigned`: nazwa pierwszego nowego modelu bez sezonu; wtedy mapowanie nie nadaje się do zapisu
     */
    public static function apply(array $mapping, array $models, array $seasons, array $vehicleTypeShortcuts, array $seasonPost, array $modelNamePost): array
    {
        foreach ($mapping as $key => $entry) {
            if (!is_array($entry)) {
                continue;
            }

            $entry = RowField::normalise($entry);

            if (!RowField::flag($entry, 'is_new')) {
                $mapping[$key] = $entry;
                continue;
            }

            $suggestion = SeasonSuggestion::forModel(
                RowField::normalise(is_array($models[$key] ?? null) ? $models[$key] : []),
                $seasons,
                $vehicleTypeShortcuts,
            );
            $seasonId = $suggestion->fixed ? (int) $suggestion->seasonId : RowField::integer($seasonPost, $key);

            if ($seasonId <= 0) {
                return ['mapping' => $mapping, 'unassigned' => RowField::text($entry, 'model_name')];
            }

            $editedName = trim(RowField::text($modelNamePost, $key));

            if ($editedName !== '') {
                $entry['model_name'] = mb_substr($editedName, 0, 120);
            }

            $entry['season_id'] = $seasonId;
            $mapping[$key]      = $entry;
        }

        return ['mapping' => $mapping, 'unassigned' => null];
    }
}
