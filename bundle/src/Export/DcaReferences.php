<?php

declare(strict_types=1);

namespace HeimrichHannot\FlareSandbox\Export;

/**
 * What the data container arrays say about references between tables.
 */
interface DcaReferences
{
    /** The parent table (`config.ptable`) of a table, or null. */
    public function parentTable(string $table): ?string;

    /**
     * @return array<string, string> Column => the table it points to (`foreignKey` or `relation.table`)
     */
    public function columnTargets(string $table): array;
}
