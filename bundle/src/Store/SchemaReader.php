<?php

declare(strict_types=1);

namespace HeimrichHannot\FlareSandbox\Store;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Types\Type;
use HeimrichHannot\FlareSandbox\Translation\TableSchema;

/**
 * Reads the schema of this instance's tables through DBAL's schema manager.
 */
final class SchemaReader
{
    public function __construct(private readonly Connection $connection)
    {
    }

    /**
     * @param list<string> $tables
     * @return array<string, TableSchema>
     */
    public function read(array $tables): array
    {
        $schemaManager = $this->connection->createSchemaManager();
        $schemas = [];

        foreach ($tables as $table) {
            $columns = [];

            foreach ($schemaManager->listTableColumns($table) as $column) {
                $columns[$column->getName()] = [
                    'type' => Type::lookupName($column->getType()),
                    'default' => $column->getDefault(),
                    'nullable' => !$column->getNotnull(),
                ];
            }

            if ([] === $columns) {
                throw new \RuntimeException(sprintf('Table %s does not exist (has contao:migrate run?).', $table));
            }

            $schemas[$table] = new TableSchema($table, $columns);
        }

        return $schemas;
    }
}
