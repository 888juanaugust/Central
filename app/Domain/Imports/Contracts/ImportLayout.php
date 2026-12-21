<?php

declare(strict_types=1);

namespace App\Domain\Imports\Contracts;

/**
 * Another layout a kind's import reads besides its template: a report or an
 * export another system prints, with its own banner, headings and groups.
 * Tagged in the container as "imports.layouts.<kind>"; MasterImporter asks
 * each whether it recognises a file, and the first that does reads it into
 * the kind's own columns. What follows (a record on file is a duplicate, a
 * bad cell refuses its row) is the kind's own import, as for its template.
 */
interface ImportLayout
{
    /** @param  list<array<int, mixed>>  $rows  the file's first sheet, as read */
    public function recognises(array $rows): bool;

    /**
     * The file's records in the kind's columns, each with its row in the file and, when the layout
     * cannot take it, the reason it is refused.
     *
     * @return iterable<array{row: int, values: array<string, string>, refused: ?string}>
     */
    public function read(string $path, ?int $userId): iterable;

    /** What the import screen adds about this layout, translated. */
    public function hint(): string;
}
