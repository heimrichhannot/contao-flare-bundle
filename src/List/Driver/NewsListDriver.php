<?php

declare(strict_types=1);

namespace HeimrichHannot\FlareBundle\List\Driver;

use HeimrichHannot\FlareBundle\Contao\DataContainer\Builder\DcaBuilderInterface;
use HeimrichHannot\FlareBundle\Contao\DcaContext;
use HeimrichHannot\FlareBundle\DependencyInjection\Attribute\AsListDriver;
use HeimrichHannot\FlareBundle\Filter\Element\PublishedFilterElement;
use HeimrichHannot\FlareBundle\Filter\Factory\FilterCompoundFactory;
use HeimrichHannot\FlareBundle\List\ListCompoundBuilder;
use HeimrichHannot\FlareBundle\Query\JoinTypeEnum;
use HeimrichHannot\FlareBundle\Query\Catalog\TableCatalog;
use HeimrichHannot\FlareBundle\Query\Catalog\TableCatalogBuilderInterface;
use HeimrichHannot\FlareBundle\Query\Catalog\TableCatalogContext;
use HeimrichHannot\FlareBundle\Query\SqlJoinStruct;
use HeimrichHannot\FlareBundle\Query\TableAliasRegistry;

#[AsListDriver(type: self::TYPE, dataContainer: self::DATA_CONTAINER)]
class NewsListDriver extends AbstractListDriver
{
    public const TYPE = 'flare_news';
    public const DATA_CONTAINER = 'tl_news';
    public const ALIAS_ARCHIVE = 'news_archive';

    public function __construct(
        private readonly FilterCompoundFactory $filterCompoundFactory,
    ) {}

    public function resolveDcTable(string $type, array $config, array $attributes): string
    {
        return self::DATA_CONTAINER;
    }

    public function buildDca(DcaBuilderInterface $builder, DcaContext $context): void
    {
        $builder->palette('{filter_legend},');
    }

    public function buildTableRegistry(TableAliasRegistry $registry): void
    {
        $registry->registerJoin(new SqlJoinStruct(
            fromAlias: TableAliasRegistry::ALIAS_MAIN,
            joinType: JoinTypeEnum::INNER,
            table: 'tl_news_archive',
            joinAlias: self::ALIAS_ARCHIVE,
            condition: $registry->makeJoinOn(self::ALIAS_ARCHIVE, 'id', TableAliasRegistry::ALIAS_MAIN, 'pid')
        ));
    }

    public function buildTableCatalog(TableCatalogBuilderInterface $builder, TableCatalogContext $context): void
    {
        $builder->join(self::ALIAS_ARCHIVE, 'tl_news_archive')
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
