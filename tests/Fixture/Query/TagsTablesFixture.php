<?php

declare(strict_types=1);

namespace HeimrichHannot\FlareBundle\Tests\Fixture\Query;

use HeimrichHannot\FlareBundle\Event\ListDriverBuildTableCatalogEvent;
use HeimrichHannot\FlareBundle\Event\QueryBaseInitializedEvent;
use HeimrichHannot\FlareBundle\Integration\CodefogTags\EventListener\DeclareTagsTablesListener;
use HeimrichHannot\FlareBundle\Integration\CodefogTags\EventListener\RegisterTagsTablesListener;
use HeimrichHannot\FlareBundle\Integration\CodefogTags\TagsTables;
use HeimrichHannot\FlareBundle\Query\JoinTypeEnum;
use HeimrichHannot\FlareBundle\Query\SqlJoinStruct;
use HeimrichHannot\FlareBundle\Query\TableAliasRegistry;

/**
 * Provides for a list on `tl_news` the tables of a news tags field, without Codefog Tags: the hidden join
 * `codefog_tags_news_join` (`tl_cfg_tag_news`, LEFT, `news_id = main.id`) and the join `codefog_tags_news`
 * (`tl_cfg_tag`, LEFT, `id = codefog_tags_news_join.cfg_tag_id`).
 *
 * {@see self::declare()} declares them into the table catalog, as {@see DeclareTagsTablesListener} does;
 * {@see self::__invoke()} registers them on the old query chain, as {@see RegisterTagsTablesListener} does (until the
 * chain is removed). Neither registers a `CfgTagsJoinsRegistry` entry: that needs a Codefog tags manager, and the
 * query reads only the tables.
 */
final readonly class TagsTablesFixture
{
    public const TABLE = 'tl_news';
    public const JOIN_TABLE = 'tl_cfg_tag_news';
    public const JOIN_ALIAS = 'codefog_tags_news_join';
    public const TAGS_ALIAS = 'codefog_tags_news';

    public function declare(ListDriverBuildTableCatalogEvent $event): void
    {
        if ($event->context->dc !== self::TABLE) {
            return;
        }

        TagsTables::declare($event->builder, self::TABLE);
    }

    public function __invoke(QueryBaseInitializedEvent $event): void
    {
        if ($event->list->dc !== self::TABLE) {
            return;
        }

        $registry = $event->registry;
        $fromAlias = TableAliasRegistry::ALIAS_MAIN;

        $registry->registerJoin(new SqlJoinStruct(
            fromAlias: $fromAlias,
            joinType: JoinTypeEnum::LEFT,
            table: self::JOIN_TABLE,
            joinAlias: self::JOIN_ALIAS,
            condition: $registry->makeJoinOn(self::JOIN_ALIAS, 'news_id', $fromAlias, 'id'),
        ), hidden: true);

        $registry->registerJoin(new SqlJoinStruct(
            fromAlias: self::JOIN_ALIAS,
            joinType: JoinTypeEnum::LEFT,
            table: 'tl_cfg_tag',
            joinAlias: self::TAGS_ALIAS,
            condition: $registry->makeJoinOn(self::TAGS_ALIAS, 'id', self::JOIN_ALIAS, 'cfg_tag_id'),
        ));
    }
}
