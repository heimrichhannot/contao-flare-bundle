<?php

declare(strict_types=1);

namespace HeimrichHannot\FlareBundle\Tests\Query\Catalog;

use HeimrichHannot\FlareBundle\Exception\TableCatalogError;
use HeimrichHannot\FlareBundle\Query\Catalog\Declarer;
use HeimrichHannot\FlareBundle\Query\Catalog\TableCatalog;
use HeimrichHannot\FlareBundle\Query\Catalog\TableCatalogBuilder;
use PHPUnit\Framework\TestCase;

final class TableCatalogTest extends TestCase
{
    public function testAnUnknownAliasIsAbsentOrAnError(): void
    {
        $catalog = TableCatalog::ofMain('tl_news');

        self::assertFalse($catalog->has('nope'));
        self::assertNull($catalog->table('nope'));
        self::assertNull($catalog->definition('nope', 'id'));
        self::assertSame([], $catalog->definitions('nope'));

        foreach (['get', 'isOuterJoinable', 'toManyRoot', 'closure'] as $method) {
            try {
                $catalog->{$method}('nope');
                self::fail("{$method}() must reject an unknown alias.");
            } catch (TableCatalogError $e) {
                self::assertStringContainsString('nope', $e->getMessage());
            }
        }
    }

    public function testOfMainRejectsAnInvalidTable(): void
    {
        $this->expectException(TableCatalogError::class);

        TableCatalog::ofMain('tl news');
    }

    public function testMainHasNoJoinAndNoFlags(): void
    {
        $main = TableCatalog::ofMain('tl_news')->get('main');

        self::assertSame('main', $main->alias);
        self::assertSame('tl_news', $main->table);
        self::assertNull($main->join);
        self::assertFalse($main->multiplying);
        self::assertFalse($main->mandatory);
        self::assertFalse($main->hidden);
        self::assertSame(Declarer::Driver, $main->declarer);
    }

    public function testTheAliasListsKeepTheCatalogOrder(): void
    {
        $builder = new TableCatalogBuilder('tl_news');
        $builder->join('a', 'tl_a')->on($builder->physical('a', 'pid') . ' = ' . $builder->physical('main', 'id'))
            ->hidden();
        $builder->join('b', 'tl_b')->on($builder->physical('b', 'pid') . ' = ' . $builder->physical('main', 'id'))
            ->mandatory();
        $builder->join('c', 'tl_c')->on($builder->physical('c', 'pid') . ' = ' . $builder->physical('main', 'id'));

        $catalog = $builder->build();

        self::assertSame(['main', 'a', 'b', 'c'], $catalog->aliases());
        self::assertSame(['main', 'b', 'c'], $catalog->visibleAliases());
        self::assertSame(['b'], $catalog->mandatoryAliases());
    }

    public function testAForwardReferenceIsOrderedAfterWhatItNeeds(): void
    {
        $builder = new TableCatalogBuilder('tl_news');
        $builder->join('tags', 'tl_tags')->from('rel')
            ->on($builder->physical('tags', 'id') . ' = ' . $builder->physical('rel', 'tag'));
        $builder->join('other', 'tl_other')
            ->on($builder->physical('other', 'pid') . ' = ' . $builder->physical('main', 'id'));
        $builder->join('rel', 'tl_rel')->multiplying()
            ->on($builder->physical('rel', 'pid') . ' = ' . $builder->physical('main', 'id'));

        $catalog = $builder->build();

        self::assertSame(['main', 'rel', 'tags', 'other'], $catalog->aliases());
        self::assertSame(['rel'], $catalog->closure('tags'));
        self::assertSame('rel', $catalog->toManyRoot('tags'));
    }
}
