<?php

declare(strict_types=1);

namespace HeimrichHannot\FlareSandbox\Store;

use Doctrine\DBAL\Connection;
use HeimrichHannot\FlareSandbox\Fixture\FixtureReader;
use HeimrichHannot\FlareSandbox\Record\Dataset;
use HeimrichHannot\FlareSandbox\Record\NeutralRecord;
use HeimrichHannot\FlareSandbox\Translation\TableSchema;
use HeimrichHannot\FlareSandbox\Translation\Translator;
use HeimrichHannot\FlareSandbox\Translation\VersionRules;

/**
 * Reads this instance's rows into a Dataset of neutral records: by id, `_id` set, serialized values as lists and
 * maps, columns equal to the schema default and the Flare migration markers left out.
 */
final class Reader
{
    private const INTEGER_TYPES = ['integer', 'smallint', 'bigint', 'boolean'];

    public function __construct(
        private readonly Connection $connection,
        private readonly Translator $translator,
    ) {
    }

    /**
     * @param list<string> $tables
     * @param array<string, TableSchema> $schemas
     */
    public function read(array $tables, array $schemas, VersionRules $rules): Dataset
    {
        $rows = [];

        foreach ($tables as $table) {
            $rows[$table] = $this->connection->fetchAllAssociative(
                sprintf('SELECT * FROM %s ORDER BY id', $this->connection->quoteIdentifier($table)),
            );
        }

        return $this->fromRows($rows, $schemas, $rules);
    }

    /**
     * @param array<string, list<array<string, mixed>>> $rows Table => rows as the database holds them
     * @param array<string, TableSchema> $schemas
     */
    public function fromRows(array $rows, array $schemas, VersionRules $rules): Dataset
    {
        $dataset = new Dataset();

        foreach ($rows as $table => $tableRows) {
            $table = (string) $table;
            $schema = $schemas[$table] ?? throw new \LogicException(sprintf('No schema for %s.', $table));
            $names = $this->names($table, $tableRows);

            foreach ($tableRows as $row) {
                $id = (int) $row['id'];
                unset($row['id']);

                $values = $this->translator->toNeutral($table, $this->withoutDefaults($row, $schema), $schema, $rules);

                $dataset->add(new NeutralRecord(
                    $table,
                    $names[$id],
                    $id,
                    array_map($this->unserialized(...), $values),
                    [],
                    'export',
                ));
            }
        }

        return $dataset;
    }

    /**
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    private function withoutDefaults(array $row, TableSchema $schema): array
    {
        $kept = [];

        foreach ($row as $column => $value) {
            $default = $schema->columns[$column]['default'] ?? null;

            if (null === $value ? null === $default : (is_scalar($default) && (string) $value === (string) $default)) {
                continue;
            }

            $isInteger = in_array($schema->type($column), self::INTEGER_TYPES, true);
            if (is_string($value) && $isInteger && is_numeric($value)) {
                $value = (int) $value;
            }

            $kept[$column] = $value;
        }

        return $kept;
    }

    private function unserialized(mixed $value): mixed
    {
        if (!is_string($value) || !preg_match('/^a:\d+:\{.*\}$/s', $value)) {
            return $value;
        }

        $result = @unserialize($value, ['allowed_classes' => false]);

        return is_array($result) ? $result : $value;
    }

    /**
     * The record name per id: the alias when the table has one and it is unique, else `<alias-of-table>-<id>`.
     *
     * @param list<array<string, mixed>> $rows
     * @return array<int, string>
     */
    private function names(string $table, array $rows): array
    {
        $prefix = array_search($table, FixtureReader::ALIASES, true);
        $prefix = false === $prefix ? $table : (string) $prefix;
        $fallbacks = [];
        $aliasCount = [];

        foreach ($rows as $row) {
            $fallbacks[(string) $row['id']] = $prefix . '-' . $row['id'];
            $alias = $row['alias'] ?? '';

            if (is_string($alias) && '' !== $alias) {
                $aliasCount[$alias] = ($aliasCount[$alias] ?? 0) + 1;
            }
        }

        $names = [];

        foreach ($rows as $row) {
            $alias = $row['alias'] ?? '';
            $unique = is_string($alias) && 1 === ($aliasCount[$alias] ?? 0)
                && !in_array($alias, $fallbacks, true);

            $names[(int) $row['id']] = $unique ? $alias : $fallbacks[(string) $row['id']];
        }

        return $names;
    }
}
