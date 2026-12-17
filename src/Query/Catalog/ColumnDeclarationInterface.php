<?php

declare(strict_types=1);

namespace HeimrichHannot\FlareBundle\Query\Catalog;

interface ColumnDeclarationInterface
{
    /** An SQL expression: physical() tokens and `:name` parameters. */
    public function expression(string $sql): static;

    /** A fixed value, bound. */
    public function value(mixed $value, mixed $type = null): static;

    public function parameters(string ...$names): static;
}
