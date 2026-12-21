<?php

declare(strict_types=1);

namespace App\Domain\Imports\Contracts;

/**
 * A kind of master record a company imports its own way: the template's
 * columns and example row, the headings it reads (its own words and those
 * of other systems' exports) and how one row is saved. Bound in the
 * container as "imports.<kind>"; MasterImporter hands that kind's rows to it.
 */
interface RowImport
{
    /** @return list<string> the template's columns, in order */
    public function columns(): array;

    /** @return list<string> the template's heading row, one heading per column (each read back as its column) */
    public function header(): array;

    /** @return list<string> the template's example row, one cell per column */
    public function example(): array;

    /** The column a file's heading fills, or null when the heading is not read. */
    public function column(string $heading): ?string;

    /** What the import screen says about the file, translated. */
    public function hint(): string;

    /**
     * Saves one row. It holds only the columns the file has, trimmed.
     *
     * @param  array<string, string>  $row
     * @return 'created'|'updated'
     */
    public function save(array $row, ?int $userId): string;
}
