<?php

declare(strict_types=1);

namespace HeimrichHannot\FlareBundle\Query\Catalog;

/**
 * What an integration may add to a list's table catalog in an event.
 */
interface TableDeclarationBuilderInterface
{
    public function join(string $alias, string $table): JoinDeclarationInterface;

    /**
     * Redefines a column of $alias, or adds a key the table does not have.
     */
    public function define(string $alias, string $column): ColumnDeclarationInterface;

    /**
     * The physical column, for join conditions and definitions.
     */
    public function physical(string $alias, string $column): string;
}
