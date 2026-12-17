<?php

declare(strict_types=1);

namespace HeimrichHannot\FlareBundle\Query\Catalog;

interface JoinDeclarationInterface
{
    /** The alias this one is joined from; default: main. */
    public function from(string $alias): static;

    /** The join condition: physical() tokens and `:name` parameters. */
    public function on(string $condition): static;

    /** Joins with INNER JOIN; default: LEFT. */
    public function inner(): static;

    public function requires(string ...$aliases): static;

    public function parameters(string ...$names): static;

    /** The join can produce several rows per row of its from-alias; default: single-valued. */
    public function multiplying(): static;

    /** The join is part of every query; default: on demand. */
    public function mandatory(): static;

    /** The alias is not offered to the user. */
    public function hidden(): static;
}
