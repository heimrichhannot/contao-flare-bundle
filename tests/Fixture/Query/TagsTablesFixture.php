<?php

declare(strict_types=1);

namespace HeimrichHannot\FlareBundle\Tests\Fixture\Query;

use Codefog\TagsBundle\Manager\ManagerInterface;
use HeimrichHannot\FlareBundle\Event\QueryBaseInitializedEvent;
use HeimrichHannot\FlareBundle\Integration\CodefogTags\CfgTagsJoinAttribute;
use HeimrichHannot\FlareBundle\Integration\CodefogTags\EventListener\RegisterTagsTablesListener;
use HeimrichHannot\FlareBundle\Integration\CodefogTags\Registry\CfgTagsJoinsRegistry;
use HeimrichHannot\FlareBundle\Query\JoinTypeEnum;
use HeimrichHannot\FlareBundle\Query\SqlJoinStruct;
use HeimrichHannot\FlareBundle\Query\TableAliasRegistry;

/**
 * Registers for a list on `tl_news` what {@see RegisterTagsTablesListener} registers for a news tags field, without
 * Codefog Tags: the hidden join `codefog_tags_news_join` (`tl_cfg_tag_news`, LEFT, `news_id = main.id`), the join
 * `codefog_tags_news` (`tl_cfg_tag`, LEFT, `id = codefog_tags_news_join.cfg_tag_id`) and the
 * {@see CfgTagsJoinsRegistry} entry of `codefog_tags_news`. The entry needs a Codefog tags manager: without one
 * (Codefog Tags is not installed in the dev environment) only the joins are registered — the query reads only them.
 */
final readonly class TagsTablesFixture
{
    public const TABLE = 'tl_news';
    public const JOIN_TABLE = 'tl_cfg_tag_news';
    public const JOIN_ALIAS = 'codefog_tags_news_join';
    public const TAGS_ALIAS = 'codefog_tags_news';

    public function __construct(
        public CfgTagsJoinsRegistry $joins = new CfgTagsJoinsRegistry(),
        private ?ManagerInterface   $manager = null,
    ) {}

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

        if ($this->manager === null) {
            return;
        }

        $this->joins->register(self::TAGS_ALIAS, new CfgTagsJoinAttribute(
            joinTable: self::JOIN_TABLE,
            joinAlias: self::JOIN_ALIAS,
            tagsField: 'tags',
            dcTable: self::TABLE,
            manager: $this->manager,
        ));
    }
}
