<?php

declare(strict_types=1);

namespace HeimrichHannot\FlareBundle\Query\Executor;

use HeimrichHannot\FlareBundle\Exception\AbortFilteringException;
use HeimrichHannot\FlareBundle\Exception\FilterException;
use HeimrichHannot\FlareBundle\Exception\FlareException;
use HeimrichHannot\FlareBundle\Filter\ElementContext;
use HeimrichHannot\FlareBundle\Filter\Factory\FilterEffectFactory;
use HeimrichHannot\FlareBundle\Filter\FilterCompound;
use HeimrichHannot\FlareBundle\Filter\Value\ValueInterface;
use HeimrichHannot\FlareBundle\Query\Factory\FilterQueryBuilderFactory;
use HeimrichHannot\FlareBundle\Query\FilterInvocation;
use HeimrichHannot\FlareBundle\Util\CreatesFilterExceptionTrait;

/**
 * Applies one filter with one value: the element's effect and the conditions of each of its propositions. Shared by
 * the {@see ListQueryDirector} and the backend's check for broken filters.
 *
 * @internal
 */
final readonly class FilterInvoker
{
    use CreatesFilterExceptionTrait;

    public function __construct(
        private FilterEffectFactory       $filterEffectFactory,
        private FilterQueryBuilderFactory $filterQueryBuilderFactory,
    ) {}

    /**
     * Builds the filter's effect with the given value and the conditions of each of its propositions, in the
     * formula's order and with unprefixed parameters.
     *
     * @throws AbortFilteringException
     * @throws FilterException Wrapped with the filter's source; also if the filter or one of its predicates targets
     *                         an alias the list's catalog does not have.
     * @throws FlareException
     */
    public function invoke(ElementContext $context, ?ValueInterface $value): FilterInvocation
    {
        $filter = $context->filter;
        $catalog = $context->list->catalog;

        $target = $this->filterEffectFactory->resolveTargetAlias($context);

        if (!$catalog->has($target)) {
            throw $this->staleTarget($target, $filter);
        }

        try
        {
            $effect = $this->filterEffectFactory->create($context, $value);
        }
        catch (\Exception $e)
        {
            throw $this->wrapFilterFailure($e, $filter, $filter->element->component::class . '::buildEffect');
        }

        $conditions = [];

        foreach ($effect->formula->propositions as $proposition)
        {
            if (!$catalog->has($proposition->targetAlias)) {
                throw $this->staleTarget($proposition->targetAlias, $filter);
            }

            $filterQueryBuilder = $this->filterQueryBuilderFactory->create($proposition->targetAlias);

            try
            {
                $proposition->predicate->buildConditions($filterQueryBuilder, $proposition->options);
            }
            catch (\Exception $e)
            {
                throw $this->wrapFilterFailure($e, $filter, $proposition->predicateClass . '::buildConditions');
            }

            $conditions[] = $filterQueryBuilder->build(null);
        }

        return new FilterInvocation($effect, $conditions);
    }

    private function staleTarget(string $alias, FilterCompound $filter): FilterException
    {
        $method = self::class . '::invoke';
        $message = \sprintf('The target alias "%s" is not a table of this list.', $alias);

        return $this->createFilterException(new FilterException($message, method: $method), $filter, $method);
    }

    /**
     * The exception to rethrow for a failure while applying a filter: a {@see FilterException} is
     * wrapped with the filter's source, any other {@see FlareException} (incl. aborting) passes through
     * unchanged, and other exceptions become a {@see FilterException}. Errors (`\Error`) are programming
     * errors and are never caught.
     */
    private function wrapFilterFailure(\Exception $e, FilterCompound $filter, string $method): FlareException
    {
        return match (true) {
            $e instanceof FilterException => $this->createFilterException($e, $filter, $method),
            $e instanceof FlareException => $e,
            default => FilterException::wrap($e, $filter, $method),
        };
    }
}
