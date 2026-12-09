<?php

declare(strict_types=1);

namespace HeimrichHannot\FlareBundle\Query\Catalog;

/**
 * Who declared an alias or a column definition.
 */
enum Declarer
{
    /** The list driver, through {@see TableCatalogBuilderInterface}. */
    case Driver;

    /** An integration, in an event, through {@see TableDeclarationBuilderInterface}. */
    case Event;
}
