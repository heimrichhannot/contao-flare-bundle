<?php

declare(strict_types=1);

namespace HeimrichHannot\FlareBundle\Tests\Fixture\Query;

use Doctrine\DBAL\Connection;
use HeimrichHannot\FlareBundle\Exception\FlareException;
use HeimrichHannot\FlareBundle\Query\Schema\SchemaReaderInterface;
use HeimrichHannot\FlareBundle\Util\Str;

/**
 * Reads the columns of a SQLite table with `PRAGMA table_info`, the way ConnectionSchemaReader does with
 * `SHOW COLUMNS` on MySQL.
 */
final class SqliteSchemaReader implements SchemaReaderInterface
{
    public function __construct(private readonly Connection $connection)
    {
    }

    public function columns(string $table): array
    {
        if (!Str::isValidSqlName($table)) {
            throw new FlareException("Cannot read the columns of table '{$table}': not a valid table name.");
        }

        $columns = [];

        foreach ($this->connection->fetchAllAssociative(
            'PRAGMA table_info(' . $this->connection->quoteIdentifier($table) . ')',
        ) as $row) {
            $columns[(string) $row['name']] = (string) $row['type'];
        }

        return $columns;
    }
}
