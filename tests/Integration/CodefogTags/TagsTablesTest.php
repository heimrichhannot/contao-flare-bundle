<?php

declare(strict_types=1);

namespace HeimrichHannot\FlareBundle\Tests\Integration\CodefogTags;

use HeimrichHannot\FlareBundle\Integration\CodefogTags\TagsTables;
use HeimrichHannot\FlareBundle\Query\Catalog\TableCatalog;
use HeimrichHannot\FlareBundle\Query\Catalog\TableCatalogBuilder;
use HeimrichHannot\FlareBundle\Query\JoinTypeEnum;
use PHPUnit\Framework\TestCase;

final class TagsTablesTest extends TestCase
{
    public function testDeclaresTheRelationAndTheTagsTable(): void
    {
        $builder = new TableCatalogBuilder('tl_news');

        $names = TagsTables::declare($builder->forEvent(), 'tl_news');
        $catalog = $builder->build();

        self::assertSame([
            'joinTable' => 'tl_cfg_tag_news',
            'joinAlias' => 'codefog_tags_news_join',
            'tagsAlias' => 'codefog_tags_news',
        ], $names);

        $join = $catalog->get('codefog_tags_news_join');
        self::assertSame('tl_cfg_tag_news', $join->table);
        self::assertTrue($join->hidden);
        self::assertTrue($join->multiplying);
        self::assertFalse($join->mandatory);
        self::assertSame(TableCatalog::ALIAS_MAIN, $join->join?->from);
        self::assertSame(JoinTypeEnum::LEFT, $join->join->type);
        self::assertSame('{{=codefog_tags_news_join.news_id}} = {{=main.id}}', $join->join->condition);

        $tags = $catalog->get('codefog_tags_news');
        self::assertSame('tl_cfg_tag', $tags->table);
        self::assertFalse($tags->hidden);
        self::assertFalse($tags->multiplying);
        self::assertSame('codefog_tags_news_join', $tags->join?->from);
        self::assertSame(JoinTypeEnum::LEFT, $tags->join->type);
        self::assertSame('{{=codefog_tags_news.id}} = {{=codefog_tags_news_join.cfg_tag_id}}', $tags->join->condition);

        self::assertFalse($catalog->isOuterJoinable('codefog_tags_news_join'));
        self::assertFalse($catalog->isOuterJoinable('codefog_tags_news'));
        self::assertSame('codefog_tags_news_join', $catalog->toManyRoot('codefog_tags_news'));
        self::assertSame('codefog_tags_news_join', $catalog->toManyRoot('codefog_tags_news_join'));
        self::assertContains('codefog_tags_news', $catalog->visibleAliases());
        self::assertNotContains('codefog_tags_news_join', $catalog->visibleAliases());
    }

    public function testNamesFollowTheTable(): void
    {
        $builder = new TableCatalogBuilder('tl_calendar_events');

        $names = TagsTables::declare($builder->forEvent(), 'tl_calendar_events');

        self::assertSame([
            'joinTable' => 'tl_cfg_tag_calendar_events',
            'joinAlias' => 'codefog_tags_calendar_events_join',
            'tagsAlias' => 'codefog_tags_calendar_events',
        ], $names);
        self::assertSame(
            ['main', 'codefog_tags_calendar_events_join', 'codefog_tags_calendar_events'],
            $builder->build()->aliases(),
        );
    }
}
