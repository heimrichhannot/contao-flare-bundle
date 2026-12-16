<?php

declare(strict_types=1);

namespace HeimrichHannot\FlareSandbox\Sync;

/**
 * A cheap checksum of a table's whole content: equal checksums mean an unchanged table.
 */
interface TableChecksums
{
    public function checksum(string $table): string;
}
