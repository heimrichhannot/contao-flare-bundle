<?php

declare(strict_types=1);

namespace HeimrichHannot\FlareBundle\Query;

use HeimrichHannot\FlareBundle\Exception\QueryCompileError;

/**
 * What the driver's `buildQuery()` hook and the listeners of the build-query event contributed to a list's query.
 */
final readonly class QueryBlocks
{
    /**
     * @internal Created by {@see ListQueryBuilder::build()} only.
     *
     * @param list<array{sql: string, parameters: array<string, mixed>, types: array<string, mixed>}> $conditions The
     *     driver's base conditions in call order, as given.
     * @param array<string, array<string, array{mixed, mixed}>> $joinParameters The filled join parameters:
     *     alias => name => [value, type].
     * @param array<string, array<string, array<string, array{mixed, mixed}>>> $columnParameters The filled column
     *     parameters: alias => column (as declared) => name => [value, type].
     */
    public function __construct(
        public array $conditions,
        private array $joinParameters,
        private array $columnParameters,
    ) {}

    public function hasJoinParameter(string $alias, string $name): bool
    {
        return isset($this->joinParameters[$alias]) && \array_key_exists($name, $this->joinParameters[$alias]);
    }

    /**
     * @return array{mixed, mixed} value and type
     *
     * @throws QueryCompileError if the parameter has no value
     */
    public function joinParameter(string $alias, string $name): array
    {
        if (!$this->hasJoinParameter($alias, $name)) {
            throw new QueryCompileError("The parameter \"{$name}\" of the join \"{$alias}\" has no value.");
        }

        return $this->joinParameters[$alias][$name];
    }

    public function hasColumnParameter(string $alias, string $column, string $name): bool
    {
        return isset($this->columnParameters[$alias][$column])
            && \array_key_exists($name, $this->columnParameters[$alias][$column]);
    }

    /**
     * @return array{mixed, mixed} value and type
     *
     * @throws QueryCompileError if the parameter has no value
     */
    public function columnParameter(string $alias, string $column, string $name): array
    {
        if (!$this->hasColumnParameter($alias, $column, $name)) {
            throw new QueryCompileError(
                "The parameter \"{$name}\" of the column definition \"{$alias}.{$column}\" has no value.",
            );
        }

        return $this->columnParameters[$alias][$column][$name];
    }
}
