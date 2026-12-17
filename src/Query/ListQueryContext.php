<?php

declare(strict_types=1);

namespace HeimrichHannot\FlareBundle\Query;

use HeimrichHannot\FlareBundle\List\ListCompound;

/**
 * The value-free handover to a driver's `buildQuery()` and to the build-query event: the list. No intent, no
 * purpose, no filter values.
 */
final readonly class ListQueryContext
{
    /**
     * @internal Created by the query build lifecycle only; a driver or listener reads it.
     *
     * @param ListCompound $list The list the query is built for.
     */
    public function __construct(public ListCompound $list) {}
}
