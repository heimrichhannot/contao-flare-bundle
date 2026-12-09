<?php

declare(strict_types=1);

namespace HeimrichHannot\FlareBundle\Query\Catalog;

/**
 * @internal The declaration object behind {@see TableDeclarationBuilderInterface::define()}; read by the builder.
 */
final class ColumnDeclaration implements ColumnDeclarationInterface
{
    public ?string $expression = null;
    public bool $hasValue = false;
    public mixed $value = null;
    public mixed $type = null;
    /** @var list<string> */
    public array $parameters = [];

    public function __construct(
        public readonly string $alias,
        public readonly string $column,
        public readonly Declarer $declarer,
    ) {
    }

    public function expression(string $sql): static
    {
        $this->expression = $sql;

        return $this;
    }

    public function value(mixed $value, mixed $type = null): static
    {
        $this->hasValue = true;
        $this->value = $value;
        $this->type = $type;

        return $this;
    }

    public function parameters(string ...$names): static
    {
        $this->parameters = \array_values(\array_unique([...$this->parameters, ...$names]));

        return $this;
    }
}
