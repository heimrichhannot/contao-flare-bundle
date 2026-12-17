<?php

declare(strict_types=1);

namespace HeimrichHannot\FlareSandbox\Translation;

/**
 * The columns of one table as a target (or source) instance has them.
 */
final readonly class TableSchema
{
    /**
     * @param array<string, array{type: string, default: mixed, nullable: bool}> $columns Column => DBAL type name,
     *        schema default and nullability
     */
    public function __construct(
        public string $table,
        public array $columns,
    ) {
    }

    public function has(string $column): bool
    {
        return isset($this->columns[$column]);
    }

    /** The DBAL type name of the column. */
    public function type(string $column): string
    {
        return $this->columns[$column]['type']
            ?? throw new \OutOfBoundsException(sprintf('%s has no column "%s".', $this->table, $column));
    }
}
