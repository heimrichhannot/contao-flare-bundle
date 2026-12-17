<?php

declare(strict_types=1);

namespace HeimrichHannot\FlareBundle\Event;

use HeimrichHannot\FlareBundle\Query\ListQueryContext;
use HeimrichHannot\FlareBundle\Query\QueryParameterBuilderInterface;
use Symfony\Contracts\EventDispatcher\Event;

/**
 * Dispatched when a list's query is built, after the list driver's buildQuery() hook. Listeners may fill the
 * parameters of the joins and column definitions they declared themselves in the table catalog event, not those of
 * the driver. Also dispatched per type as the named event `flare.list_driver.{type}.build_query`.
 */
class ListDriverBuildQueryEvent extends Event
{
    public function __construct(
        public readonly QueryParameterBuilderInterface $builder,
        public readonly ListQueryContext $context,
    ) {}
}
