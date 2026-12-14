<?php

declare(strict_types=1);

namespace HeimrichHannot\FlareBundle\Contao;

use HeimrichHannot\FlareBundle\Filter\Element\FilterElementInterface;
use HeimrichHannot\FlareBundle\Filter\ElementContext;
use HeimrichHannot\FlareBundle\Model\FilterModel;
use HeimrichHannot\FlareBundle\Model\ListModel;
use HeimrichHannot\FlareBundle\Query\Catalog\TableCatalog;

/**
 * Backend configuration context: the record being edited plus lazy access to the
 * list's table catalog (table aliases, target tables).
 */
final class DcaContext
{
    private TableCatalog|false|null $tableCatalog = null;
    private ElementContext|false|null $elementContext = null;

    /**
     * @param \Closure(): ?TableCatalog $tableCatalogFactory
     * @param \Closure(): ?ElementContext|null $elementContextFactory
     */
    public function __construct(
        public readonly string                  $table,
        public readonly string                  $type,
        public readonly ListModel               $listModel,
        public readonly ?FilterModel            $filterModel,
        private readonly \Closure               $tableCatalogFactory,
        public readonly ?FilterElementInterface $element = null,
        private readonly ?\Closure              $elementContextFactory = null,
    ) {}

    /**
     * The list's table catalog; null if the list cannot be built.
     */
    public function getTableCatalog(): ?TableCatalog
    {
        $this->tableCatalog ??= ($this->tableCatalogFactory)() ?? false;

        return $this->tableCatalog ?: null;
    }

    /**
     * The backend context: the edited filter, or null when it cannot be built.
     */
    public function getElementContext(): ?ElementContext
    {
        $this->elementContext ??= $this->elementContextFactory?->__invoke() ?? false;

        return $this->elementContext ?: null;
    }

    /**
     * @return array<string, string> Table names by alias, the hidden aliases included; empty without a catalog.
     */
    public function getTables(): array
    {
        $catalog = $this->getTableCatalog();
        $tables = [];

        foreach ($catalog?->aliases() ?? [] as $alias) {
            $tables[$alias] = $catalog->get($alias)->table;
        }

        return $tables;
    }

    /**
     * The table the filter's conditions target: the configured target alias' table,
     * falling back to the list's data container.
     */
    public function getTargetTable(): string
    {
        $targetAlias = (string) ($this->filterModel->targetAlias ?? '');

        return $this->getTableCatalog()?->table($targetAlias) ?: $this->listModel->dc;
    }
}
