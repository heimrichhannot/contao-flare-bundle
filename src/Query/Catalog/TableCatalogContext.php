<?php

declare(strict_types=1);

namespace HeimrichHannot\FlareBundle\Query\Catalog;

/**
 * The value-free handover to a driver's `buildTableCatalog()` and to the catalog event: the list's type, its data
 * container and its resolved config. No intent, no filter values.
 */
final readonly class TableCatalogContext
{
    /**
     * @internal Created by the list's build lifecycle only; a driver or listener reads it.
     *
     * @param string $type The list's registered type.
     * @param string $dc The list's data container table, the table of `main`.
     * @param array<string, mixed> $config The list's resolved config.
     */
    public function __construct(
        public string $type,
        public string $dc,
        public array $config,
    ) {}
}
