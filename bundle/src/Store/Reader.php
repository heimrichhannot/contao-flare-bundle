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
 * maps, boolean columns as PHP booleans, columns equal to the schema default and the Flare migration markers left
 * out. `tstamp` is never left out: a row's time is its own (a draft keeps its 0). The left-out defaults travel
 * separately, see {@see self::defaults()}.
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
     * @param array<string, array<int, string>> $fixtureNames Table => id => the name the fixtures give the record;
     *        it wins over the alias
     */
    public function read(array $tables, array $schemas, VersionRules $rules, array $fixtureNames = []): Dataset
    {
        $rows = [];

        foreach ($tables as $table) {
            $rows[$table] = $this->connection->fetchAllAssociative(
                sprintf('SELECT * FROM %s ORDER BY id', $this->connection->quoteIdentifier($table)),
            );
        }

        return $this->fromRows($rows, $schemas, $rules, $fixtureNames);
    }

    /**
     * This instance's schema defaults in the neutral form, per table and column (`id` aside): what a record that
     * leaves a column out means by it. A follower fills the columns a record omits with them.
     *
     * @param list<string> $tables
     * @param array<string, TableSchema> $schemas
     * @return array<string, array<string, mixed>>
     */
    public function defaults(array $tables, array $schemas, VersionRules $rules): array
    {
        $defaults = [];

        foreach ($tables as $table) {
            $schema = $schemas[$table] ?? throw new \LogicException(sprintf('No schema for %s.', $table));
            $row = [];

            foreach (array_keys($schema->columns) as $column) {
                if ('id' !== $column) {
                    $row[$column] = $this->typed($schema->columns[$column]['default'] ?? null, $schema->type($column));
                }
            }

            $defaults[$table] = $this->translator->toNeutral($table, $row, $schema, $rules);
        }

        return $defaults;
    }

    /**
     * @param array<string, list<array<string, mixed>>> $rows Table => rows as the database holds them
     * @param array<string, TableSchema> $schemas
     * @param array<string, array<int, string>> $fixtureNames
     */
    public function fromRows(array $rows, array $schemas, VersionRules $rules, array $fixtureNames = []): Dataset
    {
        $dataset = new Dataset();

        foreach ($rows as $table => $tableRows) {
            $table = (string) $table;
            $schema = $schemas[$table] ?? throw new \LogicException(sprintf('No schema for %s.', $table));
            $names = $this->names($table, $tableRows, $fixtureNames[$table] ?? []);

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
            $type = $schema->type($column);
            $value = $this->typed($value, $type);
            $default = $this->typed($schema->columns[$column]['default'] ?? null, $type);

            $isDefault = null === $value
                ? null === $default
                : is_scalar($default) && (string) $value === (string) $default;

            if ($isDefault && 'tstamp' !== $column) {
                continue;
            }

            $kept[$column] = $value;
        }

        return $kept;
    }

    /**
     * A boolean column is a PHP boolean (the target writes `''`/`'1'` or 0/1 as its column type wants), an integer
     * column an integer; the database hands both out as strings or integers.
     */
    private function typed(mixed $value, string $type): mixed
    {
        if (!is_string($value) && !is_int($value) && !is_bool($value)) {
            return $value;
        }

        if ('boolean' === $type) {
            return is_bool($value) ? $value : (is_numeric($value) ? 0 !== (int) $value : $value);
        }

        if (is_string($value) && in_array($type, self::INTEGER_TYPES, true) && is_numeric($value)) {
            return (int) $value;
        }

        return $value;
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
     * The record name per id: the name the fixtures give that id (unless it is another row's `<prefix>-<id>`), else
     * the alias when the table has one and it is unique, else `<alias-of-table>-<id>`. Names are unique within the
     * table.
     *
     * @param list<array<string, mixed>> $rows
     * @param array<int, string> $fixtureNames
     * @return array<int, string>
     */
    private function names(string $table, array $rows, array $fixtureNames): array
    {
        $prefix = array_search($table, FixtureReader::ALIASES, true);
        $prefix = false === $prefix ? $table : (string) $prefix;
        $fallbacks = [];
        $aliasCount = [];
        $fixtureCount = [];

        foreach ($rows as $row) {
            $fallbacks[(string) $row['id']] = $prefix . '-' . $row['id'];
            $alias = $row['alias'] ?? '';

            if (is_string($alias) && '' !== $alias) {
                $aliasCount[$alias] = ($aliasCount[$alias] ?? 0) + 1;
            }

        }

        foreach ($rows as $row) {
            $id = (int) $row['id'];
            $name = $fixtureNames[$id] ?? null;

            // A fixture name that is another row's fallback would collide with it: that row keeps its fallback.
            if (null === $name || (in_array($name, $fallbacks, true) && $fallbacks[(string) $row['id']] !== $name)) {
                unset($fixtureNames[$id]);
                continue;
            }

            $fixtureCount[$name] = ($fixtureCount[$name] ?? 0) + 1;
        }

        $names = [];

        foreach ($rows as $row) {
            $id = (int) $row['id'];
            $alias = $row['alias'] ?? '';
            $unique = is_string($alias) && 1 === ($aliasCount[$alias] ?? 0)
                && !in_array($alias, $fallbacks, true)
                && !isset($fixtureCount[$alias]);

            $names[$id] = $fixtureNames[$id] ?? ($unique ? $alias : $fallbacks[(string) $row['id']]);
        }

        return $names;
    }
}
