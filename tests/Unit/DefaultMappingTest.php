<?php

declare(strict_types=1);

use App\Domain\Import\DefaultMapping;

/** @return array<int, array<string, mixed>> */
function mappingSeasons(): array
{
    return [
        ['id' => 1, 'season' => 'Letnia'],
        ['id' => 2, 'season' => 'Zimowa'],
        ['id' => 3, 'season' => 'Całoroczna'],
    ];
}

/**
 * @param array<string, int> $seasons
 * @param array<string, int> $vehicleTypes
 *
 * @return array<string, mixed>
 */
function csvModel(string $producer, string $model, array $seasons = [], array $vehicleTypes = ['O' => 1]): array
{
    return ['producer_name' => $producer, 'model_name' => $model, 'count' => array_sum($seasons) ?: 1, 'seasons' => $seasons, 'vehicle_types' => $vehicleTypes];
}

it('maps a model to the tread of the same name regardless of case, with the tread season', function (): void {
    $mapping = DefaultMapping::build(
        ['Leao|nova-force' => csvModel('Leao', 'nova-force', ['zimowa' => 3])],
        ['Leao'],
        ['Leao' => [['id' => 7, 'tread' => 'Nova-Force', 'season_id' => 1], ['id' => 8, 'tread' => 'Nova-Force Acro', 'season_id' => 1]]],
        mappingSeasons(), vehicleTypeShortcuts(),
    );

    expect($mapping->problems)->toBe([])
        ->and($mapping->mapping['Leao|nova-force'])->toBe([
            'producer_name' => 'Leao',
            'model_name'    => 'nova-force',
            'tread_id'      => 7,
            'season_id'     => 1,
            'is_new'        => false,
        ]);
});

it('makes a new model with the season most rows name when no tread matches', function (): void {
    $mapping = DefaultMapping::build(
        ['Leao|Winter Defender' => csvModel('Leao', 'Winter Defender', ['zimowa' => 4, 'całoroczna' => 1])],
        ['Leao'],
        ['Leao' => [['id' => 7, 'tread' => 'Winter Defender HP', 'season_id' => 2]]],
        mappingSeasons(), vehicleTypeShortcuts(),
    );

    expect($mapping->problems)->toBe([])
        ->and($mapping->newModels())->toBe(['Leao|Winter Defender' => [
            'producer_name' => 'Leao',
            'model_name'    => 'Winter Defender',
            'tread_id'      => 0,
            'season_id'     => 2,
            'is_new'        => true,
        ]]);
});

it('rejects a new model whose season the file leaves open, unless the operator names it', function (): void {
    $models = ['Lanvigator|Ice Power' => csvModel('Lanvigator', 'Ice Power', ['zimowa' => 1, 'całoroczna' => 1])];
    $treads = ['Lanvigator' => []];

    $open = DefaultMapping::build($models, ['Lanvigator'], $treads, mappingSeasons(), vehicleTypeShortcuts());
    $named = DefaultMapping::build($models, ['Lanvigator'], $treads, mappingSeasons(), vehicleTypeShortcuts(), ['Lanvigator|Ice Power' => 2]);

    expect($open->mapping)->toBe([])
        ->and($open->problems)->toHaveCount(1)
        ->and($open->problems[0])->toContain('Ice Power')
        ->and($named->problems)->toBe([])
        ->and($named->mapping['Lanvigator|Ice Power']['season_id'])->toBe(2);
});

it('rejects a model when two treads of the producer carry its name', function (): void {
    $mapping = DefaultMapping::build(
        ['Nexen|Winguard' => csvModel('Nexen', 'Winguard', ['zimowa' => 1])],
        ['Nexen'],
        ['Nexen' => [['id' => 3, 'tread' => 'Winguard', 'season_id' => 2], ['id' => 9, 'tread' => 'WinGuard', 'season_id' => 2]]],
        mappingSeasons(), vehicleTypeShortcuts(),
    );

    expect($mapping->mapping)->toBe([])
        ->and($mapping->problems)->toBe(['Nexen / Winguard: kilka bieżników o tej nazwie (id 3, 9)']);
});

it('rejects a producer that is not in the database instead of creating it', function (): void {
    $mapping = DefaultMapping::build(['Nowa|X' => csvModel('Nowa', 'X', ['letnia' => 1])], ['Nowa'], [], mappingSeasons(), vehicleTypeShortcuts());

    expect($mapping->mapping)->toBe([])
        ->and($mapping->problems)->toBe(['producenta „Nowa” nie ma w bazie']);
});

it('rejects an unknown producer even when its row has no model', function (): void {
    // wiersz bez bieżnika nie trafia do extractUniqueModels(), a import i tak założyłby producenta
    $mapping = DefaultMapping::build(
        ['Leao|Nova-Force' => csvModel('Leao', 'Nova-Force', ['letnia' => 1])],
        ['Leao', 'Nowa', ''],
        ['Leao' => [['id' => 7, 'tread' => 'Nova-Force', 'season_id' => 1]]],
        mappingSeasons(), vehicleTypeShortcuts(),
    );

    expect($mapping->problems)->toBe(['producenta „Nowa” nie ma w bazie']);
});

it('gives a model of seasonless tires the unclassified season whatever the file or --season say', function (): void {
    $mapping = DefaultMapping::build(
        ['Avon|AM43' => csvModel('Avon', 'AM43', ['letnia' => 2], ['M' => 1, 'S' => 1])],
        ['Avon'],
        ['Avon' => []],
        mappingSeasons(), vehicleTypeShortcuts(),
        ['Avon|AM43' => 2],
    );

    expect($mapping->problems)->toBe([])
        ->and($mapping->newModels()['Avon|AM43']['season_id'])->toBe(4)
        ->and($mapping->ignoredOverrides)->toBe(['Avon|AM43']);
});

it('reports --season as ignored for a seasonless model even when it names the unclassified season', function (): void {
    $mapping = DefaultMapping::build(
        ['Avon|AM43' => csvModel('Avon', 'AM43', [], ['M' => 1])],
        ['Avon'],
        ['Avon' => []],
        mappingSeasons(), vehicleTypeShortcuts(),
        ['Avon|AM43' => 4],
    );

    expect($mapping->ignoredOverrides)->toBe(['Avon|AM43']);
});

it('does not report --season as ignored when the model takes it', function (): void {
    $mapping = DefaultMapping::build(
        ['Avon|AM43' => csvModel('Avon', 'AM43', [], ['M' => 1, 'O' => 1])],
        ['Avon'],
        ['Avon' => []],
        mappingSeasons(), vehicleTypeShortcuts(),
        ['Avon|AM43' => 2],
    );

    expect($mapping->ignoredOverrides)->toBe([])
        ->and($mapping->newModels()['Avon|AM43']['season_id'])->toBe(2);
});

/**
 * @param array<string, int> $vehicleTypes
 * @param array<string, int> $overrides
 */
function avonPlan(string $model, array $vehicleTypes, array $overrides = []): DefaultMapping
{
    return DefaultMapping::build(
        ["Avon|{$model}" => csvModel('Avon', $model, [], $vehicleTypes)],
        ['Avon'],
        ['Avon' => []],
        mappingSeasons(), vehicleTypeShortcuts(),
        $overrides,
    );
}

/** @return array<int, string> */
function conflictSeasonNames(): array
{
    return [1 => 'Letnia', 2 => 'Zimowa', 3 => 'Całoroczna', 4 => 'Nieklasyfikowana sezonowo'];
}

/** @param list<string> $order */
it('rejects both files that give one new model different seasons, in either order', function (array $order): void {
    // review PR #15: plik moto daje 4, plik z wierszem osobowym bierze Zimową z --season, a przy zapisie drugi dziedziczyłby sezon pierwszego
    $types = ['moto.csv' => ['M' => 1], 'mixed.csv' => ['O' => 1]];
    $plans = [];

    foreach ($order as $file) {
        $plans[$file] = avonPlan('AM43', $types[$file], ['Avon|AM43' => 2]);
    }

    $conflicts = DefaultMapping::seasonConflicts($plans, conflictSeasonNames());

    expect(array_keys($conflicts))->toEqualCanonicalizing(['moto.csv', 'mixed.csv'])
        ->and($conflicts['moto.csv'][0])->toContain('Avon / AM43')
        ->and($conflicts['moto.csv'][0])->toContain('moto.csv: Nieklasyfikowana sezonowo')
        ->and($conflicts['moto.csv'][0])->toContain('mixed.csv: Zimowa')
        ->and($conflicts['mixed.csv'])->toBe($conflicts['moto.csv']);
})->with([
    'moto first'  => [['moto.csv', 'mixed.csv']],
    'mixed first' => [['mixed.csv', 'moto.csv']],
]);

it('matches a new model across files regardless of the case of its name', function (): void {
    $conflicts = DefaultMapping::seasonConflicts([
        'a.csv' => avonPlan('AM43', ['M' => 1]),
        'b.csv' => avonPlan('am43', ['O' => 1], ['Avon|am43' => 1]),
    ], conflictSeasonNames());

    expect(array_keys($conflicts))->toBe(['a.csv', 'b.csv']);
});

it('lets files through when they agree on the season of a new model', function (): void {
    $conflicts = DefaultMapping::seasonConflicts([
        'moto.csv'    => avonPlan('AM43', ['M' => 1]),
        'skutery.csv' => avonPlan('AM43', ['S' => 2]),
        'mixed.csv'   => avonPlan('AM43', ['O' => 1], ['Avon|AM43' => 4]),
    ], conflictSeasonNames());

    expect($conflicts)->toBe([]);
});

it('lets a model with passenger rows among motorcycle rows choose its season', function (): void {
    $mapping = DefaultMapping::build(
        ['Avon|AM43' => csvModel('Avon', 'AM43', [], ['M' => 3, 'O' => 1])],
        ['Avon'],
        ['Avon' => []],
        mappingSeasons(), vehicleTypeShortcuts(),
    );

    expect($mapping->problems)->toBe(['Avon / AM43: nowy model bez rozstrzygniętego sezonu (plik nie podaje sezonu)']);
});
