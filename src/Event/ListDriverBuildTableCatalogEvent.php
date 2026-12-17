<?php

declare(strict_types=1);

namespace HeimrichHannot\FlareBundle\Event;

use HeimrichHannot\FlareBundle\Query\Catalog\TableCatalogContext;
use HeimrichHannot\FlareBundle\Query\Catalog\TableDeclarationBuilderInterface;
use Symfony\Contracts\EventDispatcher\Event;

/**
 * Dispatched while a list's table catalog is being built, after the list driver's buildTableCatalog() hook and
 * before the declarations are validated. Listeners may declare further joins and column definitions — also per type
 * via the named event `flare.list_driver.{type}.table_catalog`.
 */
class ListDriverBuildTableCatalogEvent extends Event
{
    public function __construct(
        public readonly TableDeclarationBuilderInterface $builder,
        public readonly TableCatalogContext $context,
    ) {}
}
