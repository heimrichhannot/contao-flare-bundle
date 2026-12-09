<?php

declare(strict_types=1);

namespace HeimrichHannot\FlareBundle\Query\Catalog\Factory;

use HeimrichHannot\FlareBundle\Contract\ListDriver\BuildQueryContract;
use HeimrichHannot\FlareBundle\Event\ListDriverBuildTableCatalogEvent;
use HeimrichHannot\FlareBundle\Exception\FlareException;
use HeimrichHannot\FlareBundle\List\Driver\ListDriverInterface;
use HeimrichHannot\FlareBundle\Query\Catalog\TableCatalog;
use HeimrichHannot\FlareBundle\Query\Catalog\TableCatalogBuilder;
use HeimrichHannot\FlareBundle\Query\Catalog\TableCatalogContext;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

/**
 * Builds a list's {@see TableCatalog}: the driver's `buildTableCatalog()` hook, then the
 * {@see ListDriverBuildTableCatalogEvent}, then validation.
 *
 * @internal Called by {@see \HeimrichHannot\FlareBundle\List\Factory\ListCompoundFactory} only.
 */
final readonly class TableCatalogFactory
{
    public function __construct(
        private EventDispatcherInterface $eventDispatcher,
    ) {}

    /**
     * @param array<string, mixed> $config The list's resolved config.
     *
     * @throws FlareException from the hook or a listener, unwrapped
     */
    public function create(ListDriverInterface $driver, string $type, string $dc, array $config): TableCatalog
    {
        $builder = new TableCatalogBuilder($dc);
        $context = new TableCatalogContext($type, $dc, $config);

        if ($driver instanceof BuildQueryContract) {
            $driver->buildTableCatalog($builder, $context);
        }

        $this->eventDispatcher->dispatch(new ListDriverBuildTableCatalogEvent($builder->forEvent(), $context));

        return $builder->build();
    }
}
