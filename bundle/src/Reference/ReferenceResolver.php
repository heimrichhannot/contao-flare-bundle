<?php

declare(strict_types=1);

namespace HeimrichHannot\FlareSandbox\Reference;

use HeimrichHannot\FlareSandbox\Fixture\FixtureException;
use HeimrichHannot\FlareSandbox\Fixture\FixtureReader;
use HeimrichHannot\FlareSandbox\Record\Dataset;
use HeimrichHannot\FlareSandbox\Record\NeutralRecord;

/**
 * Gives every record an id and turns references (`@alias:name`, also inside lists and maps) into those ids.
 *
 * Call {@see assignIds()} with the whole dataset first; {@see resolve()} looks references up in what it assigned.
 */
final class ReferenceResolver
{
    /** @var array<string, array<string, int>> Table => record name => id */
    private array $ids = [];

    /**
     * Explicit ids (`_id`) are kept; the other records of a table get the highest explicit id of that table plus 1,
     * plus 2, … in load order.
     */
    public function assignIds(Dataset $dataset): Dataset
    {
        $this->ids = [];
        $assigned = new Dataset();

        foreach ($dataset->tables() as $table) {
            $records = $dataset->records($table);
            $next = 1;
            /** @var array<int, string> $owners id => source */
            $owners = [];

            foreach ($records as $record) {
                if (null === $record->id) {
                    continue;
                }

                if (isset($owners[$record->id])) {
                    throw new FixtureException(sprintf(
                        '%s: _id %d of %s is already used by %s',
                        $record->source,
                        $record->id,
                        $table,
                        $owners[$record->id],
                    ));
                }

                $owners[$record->id] = $record->source;
                $next = max($next, $record->id + 1);
            }

            foreach ($records as $record) {
                $id = $record->id ?? $next++;
                $this->ids[$table][$record->name] = $id;
                $assigned->add(new NeutralRecord(
                    $record->table,
                    $record->name,
                    $id,
                    $record->values,
                    $record->versionOverrides,
                    $record->source,
                ));
            }
        }

        return $assigned;
    }

    /**
     * References become ids; a tl_content record whose `pid` is a reference gets `ptable` from it unless given.
     */
    public function resolve(NeutralRecord $record): NeutralRecord
    {
        $values = $this->resolveValue($record->values, $record);

        if ('tl_content' === $record->table && !array_key_exists('ptable', $values)) {
            $parent = $this->parse($record->values['pid'] ?? null);

            if (null !== $parent) {
                $values['ptable'] = $parent[0];
            }
        }

        return new NeutralRecord(
            $record->table,
            $record->name,
            $record->id,
            $values,
            $this->resolveValue($record->versionOverrides, $record),
            $record->source,
        );
    }

    private function resolveValue(mixed $value, NeutralRecord $record): mixed
    {
        if (is_array($value)) {
            return array_map(fn (mixed $item): mixed => $this->resolveValue($item, $record), $value);
        }

        if (!is_string($value) || !str_starts_with($value, '@')) {
            return $value;
        }

        [$table, $name] = $this->parse($value) ?? ['', ''];

        return $this->ids[$table][$name] ?? throw new FixtureException(sprintf(
            '%s: unresolvable reference "%s"',
            $record->source,
            $value,
        ));
    }

    /**
     * Every string starting with `@` is a reference, as for {@see FixtureReader}.
     *
     * @return array{string, string}|null Table and record name, or null for a value that is no well-formed reference
     */
    private function parse(mixed $value): ?array
    {
        if (!is_string($value) || !preg_match('/^@([^:]+):(.+)$/', $value, $m)) {
            return null;
        }

        $table = FixtureReader::ALIASES[$m[1]] ?? null;

        return null === $table ? null : [$table, $m[2]];
    }
}
