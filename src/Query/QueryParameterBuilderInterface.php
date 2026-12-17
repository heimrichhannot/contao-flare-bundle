<?php

declare(strict_types=1);

namespace HeimrichHannot\FlareBundle\Query;

use HeimrichHannot\FlareBundle\Exception\QueryCompileError;

/**
 * Fills the values of the parameters a join or a column definition of the list's table catalog declared. A list
 * driver fills the parameters of what it declared itself, a listener of the build-query event the parameters of
 * what its integration declared; neither can fill the other's.
 *
 * Every parameter takes exactly one value, `null` included. A parameter that gets no value makes the query fail
 * when it is compiled.
 */
interface QueryParameterBuilderInterface
{
    /**
     * Fills a parameter of a declared join.
     *
     * @param string $alias The join's alias.
     * @param string $name The parameter's name, without the colon.
     * @param mixed $value The value to bind.
     * @param mixed $type The binding type (a DBAL type), or null to let the connection infer it.
     *
     * @throws QueryCompileError if the alias is unknown or no join (`main`), was declared by the other party
     *                           (driver or integration), the parameter was not declared, or it has a value already
     */
    public function joinParameter(string $alias, string $name, mixed $value, mixed $type = null): static;

    /**
     * Fills a parameter of a declared column definition.
     *
     * @param string $alias The alias of the defined column.
     * @param string $column The defined column; compared case-insensitively.
     * @param string $name The parameter's name, without the colon.
     * @param mixed $value The value to bind.
     * @param mixed $type The binding type (a DBAL type), or null to let the connection infer it.
     *
     * @throws QueryCompileError if the alias or the definition is unknown, was declared by the other party (driver
     *                           or integration), the parameter was not declared, or it has a value already
     */
    public function columnParameter(
        string $alias,
        string $column,
        string $name,
        mixed $value,
        mixed $type = null,
    ): static;
}
