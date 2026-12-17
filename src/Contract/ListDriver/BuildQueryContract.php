<?php

declare(strict_types=1);

namespace HeimrichHannot\FlareBundle\Contract\ListDriver;

use HeimrichHannot\FlareBundle\Query\Catalog\TableCatalogBuilderInterface;
use HeimrichHannot\FlareBundle\Query\Catalog\TableCatalogContext;
use HeimrichHannot\FlareBundle\Query\ListQueryBuilderInterface;
use HeimrichHannot\FlareBundle\Query\ListQueryContext;
use HeimrichHannot\FlareBundle\Query\SqlQueryStruct;
use HeimrichHannot\FlareBundle\Query\TableAliasRegistry;

interface BuildQueryContract
{
    public function buildTableRegistry(TableAliasRegistry $registry): void;

    public function buildBaseQuery(SqlQueryStruct $struct): void;

    /**
     * Declares the tables of the list: its joins and column definitions.
     */
    public function buildTableCatalog(TableCatalogBuilderInterface $builder, TableCatalogContext $context): void;

    /**
     * Contributes to the query of the list: base conditions, AND-ed with the filters, and the values of the
     * parameters of the joins and column definitions the driver declared in {@see self::buildTableCatalog()}.
     *
     * Runs once per query build, before the build-query event. It sees the list, not an intent: what it adds
     * applies to every query of the list.
     */
    public function buildQuery(ListQueryBuilderInterface $builder, ListQueryContext $context): void;
}
