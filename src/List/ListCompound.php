<?php

declare(strict_types=1);

namespace HeimrichHannot\FlareBundle\List;

use HeimrichHannot\FlareBundle\Exception\FlareException;
use HeimrichHannot\FlareBundle\Filter\Element\FilterElementInterface;
use HeimrichHannot\FlareBundle\Filter\FilterCompound;
use HeimrichHannot\FlareBundle\List\Driver\ListDriverInterface;
use HeimrichHannot\FlareBundle\Query\Catalog\TableCatalog;
use HeimrichHannot\FlareBundle\Util\DcaHelper;

/**
 * Immutable runtime representation of a list.
 *
 * Pairs a list driver (registered service or inline instance) with its filters and its
 * canonical, validated configuration. Contains no DCA/storage specifics — translating a
 * stored tl_flare_list row into config is the responsibility of {@see BaseListOptions}
 * and the driver's transformers
 * ({@see \HeimrichHannot\FlareBundle\Contract\TransformerContract}).
 *
 * Use {@see Factory\ListCompoundFactory} to create instances — it resolves the config schema
 * and guarantees a well-defined data container.
 *
 * @api
 */
final readonly class ListCompound
{
    /**
     * The list's table catalog: `main`, the declared joins and the column definitions.
     */
    public TableCatalog $catalog;

    /**
     * @param ListDriverInterface $driver List driver service (registered or inline).
     * @param array<string, FilterCompound> $filters Keyed by alias, unless added to the builder under an explicit key
     *   ({@see ListCompoundBuilder::addFilter()}).
     * @param array<string, mixed> $config Canonical config, resolved through the base and driver schemas.
     * @param string|null $source Provenance for error messages, e.g. "tl_flare_list.5".
     * @param list<FilterFailure> $failures Failures of filters whose element could not be built, or whose fixed
     *   value or alias is broken; a list with failures has failed as a whole.
     * @param TableCatalog|null $catalog The list's table catalog; without one the list knows only `main`.
     *
     * @internal Use {@see Factory\ListCompoundFactory} to create instances.
     */
    public function __construct(
        public ListDriverInterface $driver,
        public string              $type,
        public string              $dc,
        public array               $filters = [],
        public array               $config = [],
        public ?string             $source = null,
        public array               $failures = [],
        ?TableCatalog              $catalog = null,
    ) {
        $this->catalog = $catalog ?? TableCatalog::ofMain($dc);
    }

    /**
     * Adds a filter under its alias.
     *
     * A filter of the same alias, or one stored under that alias as its key, is never replaced
     * silently: replacing a filter without a control would widen the list. Remove it first with
     * {@see withoutFilter()}.
     *
     * @throws FlareException If the alias is already taken by a filter or a filter's key.
     */
    public function withFilter(FilterCompound $filter): self
    {
        $taken = isset($this->filters[$filter->alias]) || \array_filter(
            $this->filters,
            static fn (FilterCompound $existing): bool => $existing->alias === $filter->alias,
        );

        if ($taken)
        {
            throw new FlareException(
                \sprintf('The list already has a filter with the alias "%s".', $filter->alias),
                method: __METHOD__,
                source: $filter->source ?? $this->source,
            );
        }

        // No spread: it would renumber the integer keys of numeric aliases (row ids).
        $filters = $this->filters;
        $filters[$filter->alias] = $filter;

        return $this->withFilters($filters);
    }

    public function withoutFilter(FilterCompound|string $filter_or_class_or_alias): self
    {
        $filters = \array_filter(
            $this->filters,
            static fn (FilterCompound $existingFilter): bool =>
                $existingFilter !== $filter_or_class_or_alias
                && $existingFilter->alias !== $filter_or_class_or_alias
                && $existingFilter->element->component::class !== $filter_or_class_or_alias,
        );

        return $this->withFilters($filters);
    }

    /**
     * @param array<string, FilterCompound> $filters
     */
    public function withFilters(array $filters): self
    {
        return new self(
            driver: $this->driver,
            type: $this->type,
            dc: $this->dc,
            filters: $filters,
            config: $this->config,
            source: $this->source,
            failures: $this->failures,
            catalog: $this->catalog,
        );
    }

    public function withFailure(FilterFailure $failure): self
    {
        return new self(
            driver: $this->driver,
            type: $this->type,
            dc: $this->dc,
            filters: $this->filters,
            config: $this->config,
            source: $this->source,
            failures: [...$this->failures, $failure],
            catalog: $this->catalog,
        );
    }

    /**
     * @param class-string<FilterElementInterface> $class
     */
    public function hasFilterInstance(string $class): bool
    {
        foreach ($this->filters as $filter)
        {
            if ($filter->element->component instanceof $class) {
                return true;
            }
        }

        return false;
    }

    public function getAutoItemField(): string
    {
        $dc = $this->dc;

        return DcaHelper::tryGetColumnName(
            $dc,
            (string) ($this->config['fieldAutoItem'] ?? ''),
            DcaHelper::tryGetColumnName($dc, 'alias', 'id'),
        );
    }

    /**
     * The list without its exclusive filters: what applies when no output is named.
     *
     * Keeps config, source and failures; a list with failures fails in every derivation.
     */
    public function whole(): self
    {
        return $this->keepingFilters(static fn (FilterCompound $filter): bool => !$filter->isExclusive());
    }

    /**
     * The list with the filters that apply to the output.
     *
     * Keeps config, source and failures; a list with failures fails in every derivation.
     */
    public function forOutput(Output $output): self
    {
        return $this->keepingFilters(static fn (FilterCompound $filter): bool => $filter->appliesTo($output));
    }

    /**
     * @param \Closure(FilterCompound): bool $keep
     */
    private function keepingFilters(\Closure $keep): self
    {
        // array_filter keeps the keys, which numeric aliases (row ids) depend on.
        $filters = \array_filter($this->filters, $keep);

        return \count($filters) === \count($this->filters) ? $this : $this->withFilters($filters);
    }
}
