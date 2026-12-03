<?php

declare(strict_types=1);

use App\Domain\Csv\CsvParser;
use App\Domain\Import\InputSnapshot;

/** @return array{0: string, 1: string} katalog roboczy testu i ścieżka cennika w nim */
function snapshotWorkspace(): array
{
    $dir = sys_get_temp_dir() . '/snapshot-test-' . bin2hex(random_bytes(4));
    mkdir($dir);

    return [$dir, "{$dir}/Avon.csv"];
}

function avonRow(string $vehicleType, string $season): string
{
    return "AV1@@5052106000001@@Avon@{$vehicleType}@AM43@120/70R17@@58W@@TL@@@@@@@{$season}\n";
}

it('keeps the content of the moment it was taken when the file is replaced afterwards', function (): void {
    // review PR #15: plik podmieniony między kontrolą konfliktów a importem dawał runnerowi sezon, którego kontrola nie widziała
    [$dir, $file] = snapshotWorkspace();
    file_put_contents($file, avonRow('O', 'Nieklasyfikowana sezonowo'));

    $snapshot = InputSnapshot::take([$file], $dir);
    file_put_contents("{$file}.new", avonRow('O', 'Zimowa'));
    rename("{$file}.new", $file);

    $config = require __DIR__ . '/../../config/app.php';
    $parser = new CsvParser($config['csv_columns'], $config['csv_optional_columns']);
    $seen   = $parser->extractUniqueModels($parser->parseFile($snapshot->path($file)));
    $now    = $parser->extractUniqueModels($parser->parseFile($file));

    expect($seen['Avon|AM43']['seasons'])->toBe(['nieklasyfikowana sezonowo' => 1])
        ->and($now['Avon|AM43']['seasons'])->toBe(['zimowa' => 1])
        ->and($snapshot->path($file))->not->toBe($file);

    $snapshot->remove();
    unlink($file);
    rmdir($dir);
});

it('removes its copies and leaves the originals', function (): void {
    [$dir, $file] = snapshotWorkspace();
    file_put_contents($file, avonRow('M', ''));

    $snapshot = InputSnapshot::take([$file], $dir);
    $copy     = $snapshot->path($file);
    $snapshot->remove();

    expect(file_exists($copy))->toBeFalse()
        ->and(file_exists(dirname($copy)))->toBeFalse()
        ->and(file_exists($file))->toBeTrue();

    unlink($file);
    rmdir($dir);
});

it('leaves no copies behind when one of the files cannot be copied', function (): void {
    [$dir, $file] = snapshotWorkspace();
    file_put_contents($file, avonRow('M', ''));

    expect(fn () => InputSnapshot::take([$file, "{$dir}/missing.csv"], $dir))->toThrow(RuntimeException::class, 'missing.csv')
        ->and(glob("{$dir}/motomar-import-*"))->toBe([]);

    unlink($file);
    rmdir($dir);
});
