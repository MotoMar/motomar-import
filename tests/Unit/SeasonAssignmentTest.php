<?php

declare(strict_types=1);

use App\Domain\Import\SeasonAssignment;

/** @return array<string, mixed> */
function stepThreeMapping(): array
{
    return [
        'Avon|AM43'     => ['producer_name' => 'Avon', 'model_name' => 'AM43', 'tread_id' => 0, 'season_id' => 0, 'is_new' => true],
        'Avon|Ice Grip' => ['producer_name' => 'Avon', 'model_name' => 'Ice Grip', 'tread_id' => 0, 'season_id' => 0, 'is_new' => true],
        'Avon|Storm'    => ['producer_name' => 'Avon', 'model_name' => 'Storm', 'tread_id' => 12, 'season_id' => 1, 'is_new' => false],
    ];
}

/** @return array<string, mixed> */
function stepThreeModels(): array
{
    return [
        'Avon|AM43'     => ['producer_name' => 'Avon', 'model_name' => 'AM43', 'count' => 2, 'seasons' => [], 'vehicle_types' => ['M' => 1, 'Q' => 1]],
        'Avon|Ice Grip' => ['producer_name' => 'Avon', 'model_name' => 'Ice Grip', 'count' => 1, 'seasons' => [], 'vehicle_types' => ['O' => 1]],
        'Avon|Storm'    => ['producer_name' => 'Avon', 'model_name' => 'Storm', 'count' => 1, 'seasons' => [], 'vehicle_types' => ['M' => 1]],
    ];
}

/**
 * @param array<string, mixed> $seasonPost
 * @param array<string, mixed> $modelNamePost
 *
 * @return array{mapping: array<string, mixed>, unassigned: string|null}
 */
function postStepThree(array $seasonPost, array $modelNamePost = []): array
{
    $seasons = [['id' => 1, 'season' => 'Letnia'], ['id' => 2, 'season' => 'Zimowa'], ['id' => 3, 'season' => 'Całoroczna'], ['id' => 4, 'season' => 'Nieklasyfikowana sezonowo']];

    return SeasonAssignment::apply(stepThreeMapping(), stepThreeModels(), $seasons, vehicleTypeShortcuts(), $seasonPost, $modelNamePost);
}

it('gives a seasonless model the unclassified season when its disabled tiles send nothing', function (): void {
    $result = postStepThree(['Avon|Ice Grip' => '2']);

    expect($result['unassigned'])->toBeNull()
        ->and($result['mapping']['Avon|AM43'])->toMatchArray(['season_id' => 4])
        ->and($result['mapping']['Avon|Ice Grip'])->toMatchArray(['season_id' => 2]);
});

it('keeps the unclassified season of a seasonless model against a forged form value', function (): void {
    $result = postStepThree(['Avon|AM43' => '1', 'Avon|Ice Grip' => '2']);

    expect($result['unassigned'])->toBeNull()
        ->and($result['mapping']['Avon|AM43'])->toMatchArray(['season_id' => 4]);
});

it('stops at a model that has a season and got none from the form', function (): void {
    expect(postStepThree([])['unassigned'])->toBe('Ice Grip');
});

it('leaves existing treads alone and takes an edited name of a new model', function (): void {
    $result = postStepThree(['Avon|Ice Grip' => '2'], ['Avon|AM43' => '  AM43 Hypersport  ']);

    expect($result['mapping']['Avon|Storm'])->toBe(stepThreeMapping()['Avon|Storm'])
        ->and($result['mapping']['Avon|AM43'])->toMatchArray(['model_name' => 'AM43 Hypersport', 'season_id' => 4]);
});
