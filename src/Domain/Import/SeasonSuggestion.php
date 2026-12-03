<?php

declare(strict_types=1);

namespace App\Domain\Import;

use App\Domain\Tire\RowField;

/**
 * Sezon nowego modelu podpowiadany przez kolumnę `sezon` pliku (AKN-759).
 *
 * Zaznaczamy sezon, który podaje najwięcej wierszy modelu, i tylko wtedy, gdy
 * to nazwa z `tires_seasons`. Remis albo same nieznane nazwy nie zaznaczają
 * nic — wybór zostaje człowieka, a krok 3 pokazuje mu liczby.
 *
 * Model, którego wszystkie wiersze są typu bez sezonu, dostaje sezon
 * „Nieklasyfikowana sezonowo” bez wyboru, niezależnie od pliku (AKN-1000).
 */
final readonly class SeasonSuggestion
{
    public const UNCLASSIFIED_SEASON_ID = 4;

    /**
     * Ciężarowe, rolnicze, przemysłowe, moto, quady, gokarty, skutery: w kopii produkcji
     * (2026-12-03) 99% ich opon leży na sezonie 4, a typy 1–3 mają go w 25 na 150 tys.
     */
    public const SEASONLESS_VEHICLE_TYPES = [4, 5, 6, 7, 8, 9, 10];

    /**
     * @param array<string, int> $counts ile wierszy modelu podaje który sezon, małymi literami, jak w pliku
     */
    private function __construct(
        public ?int $seasonId,
        public array $counts,
        public bool $needsAttention,
        public bool $fixed = false,
    ) {
    }

    /**
     * @param array<string, mixed>             $model                model z `CsvParser::extractUniqueModels()`
     * @param array<int, array<string, mixed>> $seasons              z `TireRepository::allSeasons()`
     * @param array<string, int>               $vehicleTypeShortcuts z `Bootstrap::vehicleTypeShortcuts()`
     */
    public static function forModel(array $model, array $seasons, array $vehicleTypeShortcuts): self
    {
        $counts = array_map(
            static fn (mixed $count): int => is_int($count) ? $count : 0,
            RowField::normalise(is_array($model['seasons'] ?? null) ? $model['seasons'] : []),
        );
        $types = array_keys(is_array($model['vehicle_types'] ?? null) ? $model['vehicle_types'] : []);

        $seasonless = $types !== [] && array_all(
            $types,
            static fn (int|string $type): bool => in_array($vehicleTypeShortcuts[(string) $type] ?? 0, self::SEASONLESS_VEHICLE_TYPES, true),
        );

        return $seasonless
            ? new self(self::UNCLASSIFIED_SEASON_ID, $counts, false, true)
            : self::from($counts, $seasons);
    }

    /**
     * @param array<string, int>                $counts  z `CsvParser::extractUniqueModels()`
     * @param array<int, array<string, mixed>> $seasons z `TireRepository::allSeasons()`
     */
    public static function from(array $counts, array $seasons): self
    {
        $ids = [];

        foreach ($seasons as $season) {
            $ids[mb_strtolower(RowField::text($season, 'season'))] = RowField::integer($season, 'id');
        }

        $known = array_intersect_key($counts, $ids);
        arsort($known);
        $ranked = array_values($known);
        $first  = array_key_first($known);
        $wins   = $first !== null && (count($ranked) === 1 || $ranked[0] > $ranked[1]);

        return new self(
            $wins ? $ids[$first] : null,
            $counts,
            // rozbieżne wiersze albo nazwa spoza słownika sezonów: człowiek ma to zobaczyć
            count($counts) > 1 || count($known) < count($counts),
        );
    }
}
