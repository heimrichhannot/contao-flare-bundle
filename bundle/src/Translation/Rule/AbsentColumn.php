<?php

declare(strict_types=1);

namespace HeimrichHannot\FlareSandbox\Translation\Rule;

/**
 * The target lacks the neutral column: its value is dropped, with a warning unless it is empty.
 */
final readonly class AbsentColumn implements Rule
{
    public function __construct(
        public string $table,
        public string $column,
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
