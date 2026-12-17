<?php

declare(strict_types=1);

namespace HeimrichHannot\FlareSandbox\Translation\Rule;

/**
 * The target names the neutral column differently.
 */
final readonly class RenameColumn implements Rule
{
    public function __construct(
        public string $table,
        public string $column,
        public string $to,
    ) {
    }

    public function table(): string
    {
        return $this->table;
    }

    public function column(): string
    {
        return $this->column;
    }
}
