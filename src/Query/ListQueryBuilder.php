<?php

declare(strict_types=1);

namespace HeimrichHannot\FlareBundle\Query;

use HeimrichHannot\FlareBundle\Exception\QueryCompileError;
use HeimrichHannot\FlareBundle\Query\Catalog\Declarer;
use HeimrichHannot\FlareBundle\Query\Catalog\TableCatalog;

/**
 * Collects what a list driver and the event listeners contribute to the query of their list. The driver's builder
 * and the builder {@see self::forEvent()} hands out share one collection.
 *
 * A driver sees it as {@see ListQueryBuilderInterface}, a listener as {@see QueryParameterBuilderInterface};
 * creating it, {@see self::forEvent()} and {@see self::build()} are the framework's.
 */
final class ListQueryBuilder implements ListQueryBuilderInterface
{
    private const COLUMN_PATTERN = '/^[A-Za-z0-9_]+\\z/';

    private readonly QueryBlockCollection $collection;

    /**
     * @internal Created by the query build lifecycle only.
     */
    public function __construct(private readonly TableCatalog $catalog, private Declarer $declarer = Declarer::Driver)
    {
        $this->collection = new QueryBlockCollection();
    }

    /**
     * The builder a listener of the build-query event fills parameters through: no conditions, and only the
     * parameters of what an integration declared.
     *
     * @internal Called by the query build lifecycle only.
     */
    public function forEvent(): QueryParameterBuilderInterface
    {
        $builder = clone $this;
        $builder->declarer = Declarer::Event;

        return $builder;
    }

    public function where(string $sql, array $parameters = [], array $types = []): static
    {
        if ($this->declarer !== Declarer::Driver) {
            throw new QueryCompileError(
                'Only the list driver adds base conditions; an event listener fills the parameters it declared.',
            );
        }

        $this->collection->conditions[] = ['sql' => $sql, 'parameters' => $parameters, 'types' => $types];

        return $this;
    }

    public function physical(string $alias, string $column): string
    {
        if (!$this->catalog->has($alias)) {
            throw new QueryCompileError("\"{$alias}.{$column}\" cannot be a physical column token: unknown alias.");
        }

        if (!\preg_match(self::COLUMN_PATTERN, $column)) {
            throw new QueryCompileError("\"{$alias}.{$column}\" cannot be a physical column token: invalid column.");
        }

        return ColumnToken::physical($alias, $column);
    }

    public function joinParameter(string $alias, string $name, mixed $value, mixed $type = null): static
    {
        $subject = "The join \"{$alias}\"";

        if (!$this->catalog->has($alias)) {
            throw new QueryCompileError("{$subject} is not in the catalog; cannot fill its parameter \"{$name}\".");
        }

        $table = $this->catalog->get($alias);

        if ($table->join === null) {
            throw new QueryCompileError("The alias \"{$alias}\" is not a join; it has no parameter \"{$name}\".");
        }

        $this->checkOwner($table->declarer, $subject, $name);

        if (!\in_array($name, $table->join->parameters, true)) {
            throw new QueryCompileError("{$subject} does not declare the parameter \"{$name}\".");
        }

        $filled = $this->collection->joinParameters[$alias] ?? [];

        if (\array_key_exists($name, $filled)) {
            throw new QueryCompileError("The parameter \"{$name}\" of the join \"{$alias}\" has a value already.");
        }

        $this->collection->joinParameters[$alias][$name] = [$value, $type];

        return $this;
    }

    public function columnParameter(
        string $alias,
        string $column,
        string $name,
        mixed $value,
        mixed $type = null,
    ): static {
        $subject = "The column definition \"{$alias}.{$column}\"";

        if (!$this->catalog->has($alias)) {
            throw new QueryCompileError("{$subject} is not in the catalog; cannot fill its parameter \"{$name}\".");
        }

        $definition = $this->catalog->definition($alias, $column);

        if ($definition === null) {
            throw new QueryCompileError("{$subject} is not declared; cannot fill its parameter \"{$name}\".");
        }

        $this->checkOwner($definition->declarer, $subject, $name);

        if (!\in_array($name, $definition->parameters, true)) {
            throw new QueryCompileError("{$subject} does not declare the parameter \"{$name}\".");
        }

        $declared = $definition->column;

        $filled = $this->collection->columnParameters[$alias][$declared] ?? [];

        if (\array_key_exists($name, $filled)) {
            throw new QueryCompileError("The parameter \"{$name}\" of \"{$alias}.{$declared}\" has a value already.");
        }

        $this->collection->columnParameters[$alias][$declared][$name] = [$value, $type];

        return $this;
    }

    /**
     * A snapshot of what was collected so far.
     *
     * @internal Called by the query build lifecycle only, after the driver's hook and the build-query event.
     */
    public function build(): QueryBlocks
    {
        return new QueryBlocks(
            $this->collection->conditions,
            $this->collection->joinParameters,
            $this->collection->columnParameters,
        );
    }

    private function checkOwner(Declarer $owner, string $subject, string $name): void
    {
        if ($owner === $this->declarer) {
            return;
        }

        throw new QueryCompileError(\sprintf(
            '%s was declared by %s; %s cannot fill its parameter "%s".',
            $subject,
            $owner === Declarer::Driver ? 'the list driver' : 'an event listener',
            $this->declarer === Declarer::Driver ? 'the list driver' : 'an event listener',
            $name,
        ));
    }
}
