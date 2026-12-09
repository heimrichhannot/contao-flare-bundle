<?php

declare(strict_types=1);

namespace HeimrichHannot\FlareBundle\Contract\ListDriver;

use HeimrichHannot\FlareBundle\Query\Catalog\TableCatalogBuilderInterface;
use HeimrichHannot\FlareBundle\Query\Catalog\TableCatalogContext;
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
}
