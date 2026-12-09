<?php

declare(strict_types=1);

namespace HeimrichHannot\FlareBundle\Integration\ContaoCalendar\ListDriver;

use HeimrichHannot\FlareBundle\Contao\DataContainer\Builder\DcaBuilderInterface;
use HeimrichHannot\FlareBundle\Contao\DcaContext;
use HeimrichHannot\FlareBundle\DependencyInjection\Attribute\AsListDriver;
use HeimrichHannot\FlareBundle\Filter\Element\PublishedFilterElement;
use HeimrichHannot\FlareBundle\Filter\Factory\FilterCompoundFactory;
use HeimrichHannot\FlareBundle\List\ListCompoundBuilder;
use HeimrichHannot\FlareBundle\List\Driver\AbstractListDriver;
use HeimrichHannot\FlareBundle\Query\JoinTypeEnum;
use HeimrichHannot\FlareBundle\Query\Catalog\TableCatalog;
use HeimrichHannot\FlareBundle\Query\Catalog\TableCatalogBuilderInterface;
use HeimrichHannot\FlareBundle\Query\Catalog\TableCatalogContext;
use HeimrichHannot\FlareBundle\Query\SqlJoinStruct;
use HeimrichHannot\FlareBundle\Query\TableAliasRegistry;

#[AsListDriver(type: self::TYPE, dataContainer: self::DATA_CONTAINER)]
class EventsListDriver extends AbstractListDriver
{
    public const TYPE = 'flare_events';
    public const DATA_CONTAINER = 'tl_calendar_events';
    public const ALIAS_ARCHIVE = 'events_archive';

    public function __construct(
        private readonly FilterCompoundFactory $filterCompoundFactory,
    ) {}

    public function resolveDcTable(string $type, array $config, array $attributes): string
    {
        return self::DATA_CONTAINER;
    }

    public function buildDca(DcaBuilderInterface $builder, DcaContext $context): void
    {
        $builder->suffix(static function (string $suffix): string {
            if (!$suffix) {
                return $suffix;
            }

            $suffix = (string) \str_replace('sortSettings', '', $suffix);
            $suffix = \preg_replace('/(?:^|;)\{[^}]*},*(?:;|$)/', ';', $suffix);
            $suffix = \preg_replace('/;{2,}/', ';', $suffix);

            return \trim($suffix, ';');
        });
    }

    public function buildTableRegistry(TableAliasRegistry $registry): void
    {
        $fromAlias = TableAliasRegistry::ALIAS_MAIN;

        $registry->registerJoin(new SqlJoinStruct(
            fromAlias: $fromAlias,
            joinType: JoinTypeEnum::INNER,
            table: 'tl_calendar',
            joinAlias: self::ALIAS_ARCHIVE,
            condition: $registry->makeJoinOn(self::ALIAS_ARCHIVE, 'id', $fromAlias, 'pid')
        ));
    }

    public function buildTableCatalog(TableCatalogBuilderInterface $builder, TableCatalogContext $context): void
    {
        $builder->join(self::ALIAS_ARCHIVE, 'tl_calendar')
            ->inner()
            ->on(\sprintf(
                '%s = %s',
                $builder->physical(self::ALIAS_ARCHIVE, 'id'),
                $builder->physical(TableCatalog::ALIAS_MAIN, 'pid'),
            ));
    }

    public function buildList(ListCompoundBuilder $builder): void
    {
        if ($builder->hasFilterInstance(PublishedFilterElement::class)) {
            return;
        }

        $builder->addFilter($this->filterCompoundFactory->create(
            element: PublishedFilterElement::TYPE,
            config: [
                'published_field' => 'published',
                'start_field' => 'start',
                'stop_field' => 'stop',
                'invert' => false,
            ],
        ));
    }
}
