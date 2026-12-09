<?php

declare(strict_types=1);

namespace HeimrichHannot\FlareBundle\Query\Schema;

use Doctrine\DBAL\Connection;
use HeimrichHannot\FlareBundle\Exception\FlareException;
use HeimrichHannot\FlareBundle\Util\Str;

/**
 * Reads a table's columns with `SHOW COLUMNS`; the raw type string is kept, without DBAL's type mapping.
 * Neither memoizes nor catches anything: see {@see MemoizedSchemaReader}.
 *
 * @internal The raw reader behind {@see MemoizedSchemaReader}; inject {@see SchemaReaderInterface}.
 */
final readonly class ConnectionSchemaReader implements SchemaReaderInterface
{
    public function __construct(private Connection $connection)
    {
    }

    public function columns(string $table): array
    {
        if (!Str::isValidSqlName($table)) {
            throw new FlareException("Cannot read the columns of table '{$table}': not a valid table name.");
        }

        $rows = $this->connection->fetchAllAssociative(
            'SHOW COLUMNS FROM ' . $this->connection->quoteIdentifier($table),
        );

        $columns = [];

        foreach ($rows as $row) {
            $columns[(string) $row['Field']] = (string) $row['Type'];
        }

        return $columns;
    }
}
