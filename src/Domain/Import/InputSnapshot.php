<?php

declare(strict_types=1);

namespace App\Domain\Import;

/**
 * Kopie plików wejściowych CLI, zrobione raz przed planem.
 *
 * Kontrola konfliktów, podgląd i import czytają plik w różnych chwilach; plik
 * podmieniony w międzyczasie dałby importowi wiersze, których kontrola nie
 * widziała (review PR #15). Kopia na dysku zamiast wierszy w pamięci, bo te
 * dla 241 cenników Enisa to 110 MiB.
 */
final class InputSnapshot
{
    /** @param array<string, string> $copies ścieżka podana przez operatora → kopia */
    private function __construct(
        private readonly string $dir,
        private array $copies,
    ) {
    }

    /**
     * @param list<string> $files
     *
     * @throws \RuntimeException gdy któregoś pliku nie da się skopiować — wtedy nie zostaje żadna kopia
     */
    public static function take(array $files, ?string $baseDir = null): self
    {
        $dir = rtrim($baseDir ?? sys_get_temp_dir(), '/') . '/motomar-import-' . bin2hex(random_bytes(8));

        if (!mkdir($dir, 0700)) {
            throw new \RuntimeException("Nie da się założyć katalogu na kopie: {$dir}");
        }

        $snapshot = new self($dir, []);

        foreach ($files as $i => $file) {
            // w rejestrze przed zapisem: copy() potrafi zapisać część pliku i zwrócić false, a remove() sprząta tylko zarejestrowane
            $snapshot->copies[$file] = "{$dir}/{$i}.csv";

            if (!is_readable($file) || !copy($file, $snapshot->copies[$file])) {
                $snapshot->remove();
                throw new \RuntimeException("Nie da się skopiować: {$file}");
            }
        }

        return $snapshot;
    }

    public function path(string $file): string
    {
        return $this->copies[$file] ?? throw new \LogicException("Brak kopii: {$file}");
    }

    public function remove(): void
    {
        // kopii, której copy() nie zdążył założyć, nie ma na dysku
        foreach (array_filter($this->copies, is_file(...)) as $copy) {
            unlink($copy);
        }

        $this->copies = [];

        if (is_dir($this->dir)) {
            rmdir($this->dir);
        }
    }
}
