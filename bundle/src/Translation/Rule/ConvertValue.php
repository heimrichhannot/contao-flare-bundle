<?php

declare(strict_types=1);

namespace HeimrichHannot\FlareSandbox\Translation\Rule;

/**
 * The target stores the neutral column's value in another format. A converter throws an \UnexpectedValueException
 * for a value it cannot convert (an error), a {@see LossyValue} for one it can only approximate (a warning).
 */
final readonly class ConvertValue implements Rule
{
    /** @var \Closure(mixed): mixed */
    public \Closure $toTarget;

    /** @var \Closure(mixed): mixed */
    public \Closure $toNeutral;

    /**
     * @param callable(mixed): mixed $toTarget
     * @param callable(mixed): mixed $toNeutral
     */
    public function __construct(
        public string $table,
        public string $column,
        callable $toTarget,
        callable $toNeutral,
    ) {
        $this->toTarget = $toTarget(...);
        $this->toNeutral = $toNeutral(...);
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
