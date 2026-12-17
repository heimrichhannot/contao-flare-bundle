<?php

declare(strict_types=1);

namespace HeimrichHannot\FlareBundle\Query\Executor;

use Doctrine\DBAL\Query\QueryBuilder;
use HeimrichHannot\FlareBundle\Event\ModifyListQueryStructEvent;
use HeimrichHannot\FlareBundle\Exception\AbortFilteringException;
use HeimrichHannot\FlareBundle\Exception\FilterException;
use HeimrichHannot\FlareBundle\Exception\FlareException;
use HeimrichHannot\FlareBundle\Filter\ElementContext;
use HeimrichHannot\FlareBundle\List\FilterFailure;
use HeimrichHannot\FlareBundle\Query\Factory\ListExecutionContextFactory;
use HeimrichHannot\FlareBundle\Query\Factory\QueryBuilderFactory;
use HeimrichHannot\FlareBundle\Query\FilterConditions;
use HeimrichHannot\FlareBundle\Query\FilterInvocation;
use HeimrichHannot\FlareBundle\Query\ListQueryConfig;
use Psr\Log\LoggerInterface;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

readonly class ListQueryDirector
{
    public function __construct(
        private EventDispatcherInterface    $eventDispatcher,
        private FilterInvoker               $filterInvoker,
        private ListExecutionContextFactory $listExecutionContextFactory,
        private QueryBuilderFactory         $queryBuilderFactory,
        private LoggerInterface             $logger,
    ) {}

    /**
     * Creates a query builder based on the provided list query configuration.
     *
     * A list that recorded failures while it was built has failed as a whole: it is never queried, for any intent.
     *
     * @param ListQueryConfig $config Configuration for creating the query.
     * @return QueryBuilder|null Returns the constructed query builder, or null if filtering is aborted.
     *
     * @throws FlareException When an error occurs while creating the ListExecutionContext.
     * @throws FilterException When the list has failed, or a filter without a control fails.
     */
    public function createQueryBuilder(ListQueryConfig $config): ?QueryBuilder
    {
        if ($failures = $config->list->failures) {
            throw FilterFailure::toListException($failures, $config->list->source ?? 'list inlined', __METHOD__);
        }

        try
        {
            $executionContext = $this->listExecutionContextFactory->create($config->list);

            $registry = $executionContext->tableAliasRegistry;
            $struct = $executionContext->queryStruct;

            $invocations = $this->invokeFilters($config);
            $filterQueries = $this->flatten($invocations);

            $event = new ModifyListQueryStructEvent(
                filterQueries: $filterQueries,
                config: $config,
                tableAliasRegistry: $registry,
                queryStruct: $struct,
            );

            /** @var ModifyListQueryStructEvent $event */
            $event = $this->eventDispatcher->dispatch($event);

            return $this->queryBuilderFactory->create($event->queryStruct);
        }
        catch (AbortFilteringException $e)
        {
            $this->logger->debug($e->getMessage(), [
                'method' => __METHOD__,
                'exception' => $e->getTraceAsString(),
            ]);
            return null;
        }
    }

    /**
     * Invokes every filter of the list with its value and collects the invocations.
     *
     * The value is taken by the filter's role: with a control, only the form's value map applies;
     * without one, the filter's fixed value applies for every intent.
     *
     * A failing filter fails by what it bounds. A filter with a control that fails with
     * a value is retried without it: the element's own config (e.g. a whitelist) still bounds the
     * whole list, only the user's or initial value is dropped with a warning (fail open). A filter
     * that fails without a value, or a filter without a control, fails the list (fail closed).
     *
     * @return list<FilterInvocation> one per filter, in the list's order
     *
     * @throws AbortFilteringException
     * @throws FilterException
     * @throws FlareException
     */
    public function invokeFilters(ListQueryConfig $options): array
    {
        $invocations = [];
        $list = $options->list;
        $values = $options->filterValues;

        foreach ($list->filters as $filter)
        {
            $value = $filter->control !== null ? ($values[$filter->alias] ?? null) : $filter->value;
            $context = new ElementContext($list, $filter);

            try
            {
                $invocation = $this->filterInvoker->invoke($context, $value);
            }
            catch (FilterException $e)
            {
                if ($filter->control === null || $value === null) {
                    throw $e;
                }

                // Throws if the element's config is broken regardless of the value: fail closed.
                $invocation = $this->filterInvoker->invoke($context, null);

                $this->logger->warning(\sprintf(
                    '[FLARE] Filter "%s" (%s) failed with its value, which is dropped: %s',
                    $filter->alias,
                    $filter->source ?: 'filter inlined',
                    $e->getMessage(),
                ), ['method' => __METHOD__, 'exception' => $e]);
            }

            $invocations[] = $invocation;
        }

        return $invocations;
    }

    /**
     * Temporary (rewritten with the compile step): the old chain takes one flat list of conditions, each prefixed
     * with its filter's and its proposition's position.
     *
     * @param list<FilterInvocation> $invocations
     * @return FilterConditions[]
     */
    private function flatten(array $invocations): array
    {
        $filterQueries = [];

        foreach ($invocations as $f => $invocation)
        {
            foreach ($invocation->conditions as $p => $conditions) {
                $filterQueries[] = $conditions->prefixed(\sprintf('%d_%d', $f + 1, $p + 1));
            }
        }

        return $filterQueries;
    }
}
