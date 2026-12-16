<?php

declare(strict_types=1);

namespace HeimrichHannot\FlareSandbox\Record;

/**
 * Neutral records, ordered per table (tables in order of first appearance).
 */
final class Dataset
{
    /** @var array<string, list<NeutralRecord>> */
    private array $records = [];

    public function add(NeutralRecord $record): void
    {
        $this->records[$record->table][] = $record;
    }

    /**
     * @return list<string>
     */
    public function tables(): array
    {
        return array_map('strval', array_keys($this->records));
    }

    /**
     * @return list<NeutralRecord>
     */
    public function records(string $table): array
    {
        return $this->records[$table] ?? [];
    }

    /**
     * @param list<string> $tables
     */
    public function only(array $tables): self
    {
        return $this->filtered(static fn (string $table): bool => in_array($table, $tables, true));
    }

    /**
     * @param list<string> $tables
     */
    public function without(array $tables): self
    {
        return $this->filtered(static fn (string $table): bool => !in_array($table, $tables, true));
    }

    private function filtered(callable $keep): self
    {
        $copy = new self();

        foreach ($this->records as $table => $records) {
            if (!$keep((string) $table)) {
                continue;
            }

            foreach ($records as $record) {
                $copy->add($record);
            }
        }

        return $copy;
    }
}
