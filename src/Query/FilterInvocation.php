<?php

declare(strict_types=1);

namespace HeimrichHannot\FlareBundle\Query;

use HeimrichHannot\FlareBundle\Filter\FilterEffect;

/**
 * The result of invoking one filter with one value.
 *
 * - `$effect`: the effect the element built.
 * - `$conditions`: the conditions of each proposition of the effect's formula, in the formula's order, unprefixed.
 */
final readonly class FilterInvocation
{
    /**
     * @param list<FilterConditions> $conditions One per proposition, in the formula's order, unprefixed.
     *
     * @internal Created by the {@see Executor\FilterInvoker} only.
     */
    public function __construct(public FilterEffect $effect, public array $conditions) {}
}
