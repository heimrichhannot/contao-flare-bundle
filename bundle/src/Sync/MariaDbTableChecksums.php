<?php

declare(strict_types=1);

namespace HeimrichHannot\FlareSandbox\Sync;

use Doctrine\DBAL\Connection;

/**
 * `CHECKSUM TABLE` (MariaDB and MySQL only).
 */
final class MariaDbTableChecksums implements TableChecksums
{
    public function __construct(private readonly Connection $connection)
    {
    }

    public function checksum(string $table): string
    {
        $row = $this->connection->fetchAssociative('CHECKSUM TABLE ' . $this->connection->quoteIdentifier($table));

        // NULL for a table that does not exist; that is a state too.
        return (string) ($row['Checksum'] ?? '');
    }
}
