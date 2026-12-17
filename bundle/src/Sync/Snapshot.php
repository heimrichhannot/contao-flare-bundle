<?php

declare(strict_types=1);

namespace HeimrichHannot\FlareSandbox\Sync;

use HeimrichHannot\FlareSandbox\Record\Dataset;
use HeimrichHannot\FlareSandbox\Record\NeutralRecord;

/**
 * The lead's synced tables in the neutral form, ids kept, under one generation; travels as JSON.
 *
 * A record leaves out the columns that equal the lead's schema default (and `$defaults` holds those, per table, in the
 * neutral form): a follower fills them in instead of falling back on its own, possibly different, default.
 *
 * Strings that are no UTF-8 (binary UUIDs) travel as `{"$binary": "<base64>"}`.
 */
final readonly class Snapshot
{
    private const BINARY = '$binary';

    public function __construct(
        public int $generation,
        public string $source,
        public Dataset $records,
        /** @var array<string, array<string, mixed>> Table => column => the lead's neutral schema default */
        public array $defaults = [],
    ) {
    }

    public function toJson(): string
    {
        $tables = [];

        foreach ($this->records->tables() as $table) {
            foreach ($this->records->records($table) as $record) {
                $tables[$table][] = [
                    'id' => $record->id,
                    'name' => $record->name,
                    'values' => array_map(self::encode(...), $record->values),
                ];
            }
        }

        return json_encode(
            [
                'generation' => $this->generation,
                'source' => $this->source,
                'tables' => $tables,
                'defaults' => array_map(
                    static fn (array $columns): array => array_map(self::encode(...), $columns),
                    $this->defaults,
                ),
            ],
            \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_UNICODE | \JSON_PRESERVE_ZERO_FRACTION,
        );
    }

    /**
     * Each record's source names the snapshot, its table and its name, e.g. `contao57 generation 3: tl_news#news-1`.
     *
     * @throws \InvalidArgumentException for JSON that is no snapshot
     */
    public static function fromJson(string $json): self
    {
        try {
            $data = json_decode($json, true, 512, \JSON_THROW_ON_ERROR);
        } catch (\JsonException $e) {
            throw new \InvalidArgumentException('The snapshot is no valid JSON: ' . $e->getMessage(), 0, $e);
        }

        if (
            !\is_array($data)
            || !\is_int($data['generation'] ?? null)
            || !\is_string($data['source'] ?? null)
            || !\is_array($data['tables'] ?? null)
            || !\is_array($data['defaults'] ?? [])
        ) {
            throw new \InvalidArgumentException('The snapshot needs an int generation, a source and tables.');
        }

        $prefix = sprintf('%s generation %d: ', $data['source'], $data['generation']);
        $dataset = new Dataset();

        foreach ($data['tables'] as $table => $records) {
            foreach (\is_array($records) ? $records : [null] as $record) {
                if (
                    !\is_array($record)
                    || !\is_int($record['id'] ?? null)
                    || !\is_string($record['name'] ?? null)
                    || !\is_array($record['values'] ?? null)
                ) {
                    throw new \InvalidArgumentException(
                        sprintf('A record of %s needs an int id, a name and values.', $table),
                    );
                }

                $dataset->add(new NeutralRecord(
                    (string) $table,
                    $record['name'],
                    $record['id'],
                    array_map(self::decode(...), $record['values']),
                    [],
                    $prefix . $table . '#' . $record['name'],
                ));
            }
        }

        $defaults = [];

        foreach ($data['defaults'] ?? [] as $table => $columns) {
            if (!\is_array($columns)) {
                throw new \InvalidArgumentException(sprintf('The defaults of %s need a map of columns.', $table));
            }

            $defaults[(string) $table] = array_map(self::decode(...), $columns);
        }

        return new self($data['generation'], $data['source'], $dataset, $defaults);
    }

    private static function encode(mixed $value): mixed
    {
        if (\is_array($value)) {
            return array_map(self::encode(...), $value);
        }

        if (\is_string($value) && 1 !== preg_match('//u', $value)) {
            return [self::BINARY => base64_encode($value)];
        }

        return $value;
    }

    private static function decode(mixed $value): mixed
    {
        if (!\is_array($value)) {
            return $value;
        }

        if (1 === \count($value) && \is_string($value[self::BINARY] ?? null)) {
            $binary = base64_decode($value[self::BINARY], true);

            return false === $binary
                ? throw new \InvalidArgumentException('A binary value of the snapshot is no base64.')
                : $binary;
        }

        return array_map(self::decode(...), $value);
    }
}
