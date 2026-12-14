<?php

declare(strict_types=1);

namespace HeimrichHannot\FlareBundle\Tests\Contao;

use HeimrichHannot\FlareBundle\Contao\DcaContext;
use HeimrichHannot\FlareBundle\Model\FilterModel;
use HeimrichHannot\FlareBundle\Model\ListModel;
use HeimrichHannot\FlareBundle\Query\Catalog\TableCatalog;
use HeimrichHannot\FlareBundle\Query\Catalog\TableCatalogBuilder;
use HeimrichHannot\FlareBundle\Tests\Fixture\FilterModelFixture;
use HeimrichHannot\FlareBundle\Tests\Fixture\ListModelFixture;
use PHPUnit\Framework\TestCase;

final class DcaContextTest extends TestCase
{
    public function testTheCatalogIsBuiltOnceOnFirstUse(): void
    {
        $calls = 0;
        $catalog = TableCatalog::ofMain('tl_news');

        $context = $this->context(function () use (&$calls, $catalog): TableCatalog {
            ++$calls;

            return $catalog;
        });

        self::assertSame(0, $calls);
        self::assertSame($catalog, $context->getTableCatalog());
        self::assertSame($catalog, $context->getTableCatalog());
        $context->getTables();
        $context->getTargetTable();
        self::assertSame(1, $calls);
    }

    public function testAListThatCannotBeBuiltHasNoCatalogAndNoTables(): void
    {
        $calls = 0;

        $context = $this->context(function () use (&$calls): ?TableCatalog {
            ++$calls;

            return null;
        });

        self::assertNull($context->getTableCatalog());
        self::assertNull($context->getTableCatalog());
        self::assertSame([], $context->getTables());
        self::assertSame(1, $calls);
    }

    public function testTablesByAliasIncludeTheHiddenAliases(): void
    {
        $builder = new TableCatalogBuilder('tl_news');
        $builder->join('news_archive', 'tl_news_archive')->on('1 = 1');
        $builder->join('relation', 'tl_relation')->hidden()->on('1 = 1');

        $context = $this->context(static fn (): TableCatalog => $builder->build());

        self::assertSame(
            ['main' => 'tl_news', 'news_archive' => 'tl_news_archive', 'relation' => 'tl_relation'],
            $context->getTables(),
        );
    }

    public function testTheTargetTableFollowsTheStoredTargetAlias(): void
    {
        $builder = new TableCatalogBuilder('tl_news');
        $builder->join('news_archive', 'tl_news_archive')->on('1 = 1');
        $factory = static fn (): TableCatalog => $builder->build();

        self::assertSame('tl_news_archive', $this->context($factory, 'news_archive')->getTargetTable());
        self::assertSame('tl_news', $this->context($factory, 'main')->getTargetTable());
        self::assertSame('tl_list_dc', $this->context($factory, '')->getTargetTable());
        self::assertSame('tl_list_dc', $this->context($factory, 'unknown')->getTargetTable());

        $withoutCatalog = $this->context(static fn (): ?TableCatalog => null, 'news_archive');
        self::assertSame('tl_list_dc', $withoutCatalog->getTargetTable());
    }

    /**
     * @param \Closure(): ?TableCatalog $catalogFactory
     */
    private function context(\Closure $catalogFactory, string $targetAlias = ''): DcaContext
    {
        $list = new ListModelFixture(['dc' => 'tl_list_dc']);
        $filter = new FilterModelFixture(['targetAlias' => $targetAlias]);

        return new DcaContext(
            table: FilterModel::getTable(),
            type: 'test',
            listModel: $list,
            filterModel: $filter,
            tableCatalogFactory: $catalogFactory,
        );
    }
}
