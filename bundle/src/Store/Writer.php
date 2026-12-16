<?php

declare(strict_types=1);

namespace HeimrichHannot\FlareSandbox\Store;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception as DbalException;
use HeimrichHannot\FlareSandbox\Record\Dataset;
use HeimrichHannot\FlareSandbox\Translation\TableSchema;
use HeimrichHannot\FlareSandbox\Translation\Translator;
use HeimrichHannot\FlareSandbox\Translation\VersionRules;

/**
 * Replaces the rows of tables with the dataset's records, translated to this instance's schema.
 */
final class Writer
{
    public function __construct(
        private readonly Connection $connection,
        private readonly Translator $translator,
    ) {
    }

    /**
     * One transaction: every table to replace is emptied, then each record is inserted with its id. Any error
     * rolls everything back and is rethrown. Records must carry their id and resolved references.
     *
     * A row without `tstamp` gets the load time: Contao skips rows with `tstamp = 0` as unsaved (e.g. content
     * elements in the frontend).
     *
     * @param array<string, TableSchema> $schemas Table => target schema, for every table of the dataset
     * @param list<string>|null $tables The tables to replace, also those the dataset has no records for (they end
     *        up empty); null: the dataset's tables. A dataset table outside them is an error.
     * @return list<string> Warnings of lossy translations
     */
    public function replace(Dataset $dataset, array $schemas, VersionRules $rules, ?array $tables = null): array
    {
        $tables ??= $dataset->tables();

        if ([] !== $outside = array_values(array_diff($dataset->tables(), $tables))) {
            throw new \InvalidArgumentException(sprintf(
                'The dataset has records of %s, which are not replaced.',
                implode(', ', $outside),
            ));
        }

        $platform = $this->connection->getDatabasePlatform();
        $now = time();
        /** @var array<string, list<array{string, array<string, mixed>, array<string, string>}>> $inserts */
        $inserts = array_fill_keys($tables, []);
        $warnings = [];

        foreach ($dataset->tables() as $table) {
            $schema = $schemas[$table] ?? throw new \InvalidArgumentException(sprintf('No schema for %s.', $table));

            foreach ($dataset->records($table) as $record) {
                $row = $this->translator->toTarget($record, $schema, $rules);
                array_push($warnings, ...$row->warnings);
                $values = $row->values;
                $types = $row->types;

                if (!array_key_exists('tstamp', $values) && $schema->has('tstamp')) {
                    $values['tstamp'] = $now;
                    $types['tstamp'] = $schema->type('tstamp');
                }

                // insert() does not quote column names, and Contao has columns like `rows`.
                $quoted = array_map($platform->quoteSingleIdentifier(...), array_keys($values));
                $inserts[$table][] = [
                    $record->source,
                    array_combine($quoted, array_values($values)),
                    array_combine($quoted, array_map(static fn (string $c): string => $types[$c], array_keys($values))),
                ];
            }
        }

        $this->connection->beginTransaction();

        try {
            foreach (array_keys($inserts) as $table) {
                $this->connection->executeStatement('DELETE FROM ' . $platform->quoteSingleIdentifier($table));
            }

            foreach ($inserts as $table => $rows) {
                foreach ($rows as [$source, $values, $types]) {
                    try {
                        $this->connection->insert($platform->quoteSingleIdentifier($table), $values, $types);
                    } catch (DbalException $e) {
                        throw new \RuntimeException(sprintf('%s: %s', $source, $e->getMessage()), 0, $e);
                    }
                }
            }

            $this->connection->commit();
        } catch (\Throwable $e) {
            $this->connection->rollBack();

            throw $e;
        }

        return $warnings;
    }
}
