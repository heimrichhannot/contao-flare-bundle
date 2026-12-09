<?php

declare(strict_types=1);

namespace HeimrichHannot\FlareBundle\Query\Catalog;

use HeimrichHannot\FlareBundle\Query\JoinTypeEnum;

/**
 * @internal The declaration object behind {@see TableDeclarationBuilderInterface::join()}; read by the builder.
 */
final class JoinDeclaration implements JoinDeclarationInterface
{
    public string $fromAlias = TableCatalog::ALIAS_MAIN;
    public ?string $condition = null;
    public JoinTypeEnum $type = JoinTypeEnum::LEFT;
    /** @var list<string> */
    public array $requires = [];
    /** @var list<string> */
    public array $parameters = [];
    public bool $multiplying = false;
    public bool $mandatory = false;
    public bool $hidden = false;

    public function __construct(
        public readonly string $alias,
        public readonly string $table,
        public readonly Declarer $declarer,
    ) {
    }

    public function from(string $alias): static
    {
        $this->fromAlias = $alias;

        return $this;
    }

    public function on(string $condition): static
    {
        $this->condition = $condition;

        return $this;
    }

    public function inner(): static
    {
        $this->type = JoinTypeEnum::INNER;

        return $this;
    }

    public function requires(string ...$aliases): static
    {
        $this->requires = \array_values(\array_unique([...$this->requires, ...$aliases]));

        return $this;
    }

    public function parameters(string ...$names): static
    {
        $this->parameters = \array_values(\array_unique([...$this->parameters, ...$names]));

        return $this;
    }

    public function multiplying(): static
    {
        $this->multiplying = true;

        return $this;
    }

    public function mandatory(): static
    {
        $this->mandatory = true;

        return $this;
    }

    public function hidden(): static
    {
        $this->hidden = true;

        return $this;
    }
}
