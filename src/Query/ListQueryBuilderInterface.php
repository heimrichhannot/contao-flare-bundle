<?php

declare(strict_types=1);

namespace HeimrichHannot\FlareBundle\Query;

use HeimrichHannot\FlareBundle\Exception\QueryCompileError;

/**
 * What a list driver contributes to the query of its list: base conditions, and the values of the parameters of the
 * joins and column definitions it declared.
 */
interface ListQueryBuilderInterface extends QueryParameterBuilderInterface
{
    /**
     * Adds a base condition of the list, AND-ed with the conditions of the filters. It may use physical column
     * tokens ({@see self::physical()}) and named parameters (`:name`) only; the names are scoped to the condition,
     * so they cannot collide with those of another condition or of a filter.
     *
     * @param string $sql The condition, without a leading `WHERE` or `AND`.
     * @param array<string, mixed> $parameters The values of its named parameters, by name.
     * @param array<string, mixed> $types The binding types of its parameters, by name (optional).
     */
    public function where(string $sql, array $parameters = [], array $types = []): static;

    /**
     * Writes the token of a physical column of a table alias for use in SQL text.
     *
     * @param string $alias An alias of the list's table catalog.
     * @param string $column A column name of letters, digits and underscores.
     *
     * @throws QueryCompileError if the alias is unknown or the column name is invalid
     */
    public function physical(string $alias, string $column): string;
}
