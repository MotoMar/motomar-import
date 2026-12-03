<?php

declare(strict_types=1);

use App\Domain\Import\DefaultMapping;
use App\Domain\Tire\TireRepository;
use Medoo\Medoo;

/** @return array<int, array<string, mixed>> */
function seasonsFromRepository(): array
{
    $pdo = new PDO('sqlite::memory:');
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    // bez klucza na `id`: przy `rowid` albo indeksie SQLite oddaje `id IN (…)` po kolei i sortowanie nie ma czego naprawiać
    $pdo->exec('CREATE TABLE tires_seasons (id INT, season TEXT)');
    // kolejność wstawiania jak w motomar_dev: id nie idą po kolei
    $pdo->exec("INSERT INTO tires_seasons VALUES (3, 'Całoroczna'), (1, 'Letnia'), (4, 'Nieklasyfikowana sezonowo'), (2, 'Zimowa')");
    // bez konstruktora, który bierze połączenie z Bootstrap: test nie zostawia SQLite kolejnym
    $repository = (new ReflectionClass(TireRepository::class))->newInstanceWithoutConstructor();
    (new ReflectionProperty(TireRepository::class, 'db'))->setValue($repository, new Medoo(['type' => 'sqlite', 'pdo' => $pdo]));

    return $repository->allSeasons();
}

it('offers the unclassified season after the three passenger seasons', function (): void {
    expect(array_column(seasonsFromRepository(), 'id'))->toBe([1, 2, 3, 4]);
});

it('takes the unclassified season of a new motorcycle model from the file', function (): void {
    $mapping = DefaultMapping::build(
        ['Kenda|K761' => ['producer_name' => 'Kenda', 'model_name' => 'K761', 'count' => 3, 'seasons' => ['nieklasyfikowana sezonowo' => 3]]],
        ['Kenda'],
        ['Kenda' => []],
        seasonsFromRepository(),
        [],
    );

    expect($mapping->problems)->toBe([])
        ->and($mapping->newModels()['Kenda|K761']['season_id'])->toBe(4);
});
