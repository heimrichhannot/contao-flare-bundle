<?php

declare(strict_types=1);

namespace HeimrichHannot\FlareBundle\Tests\Integration\CodefogTags\EventListener;

use HeimrichHannot\FlareBundle\Event\ListDriverBuildTableCatalogEvent;
use HeimrichHannot\FlareBundle\Integration\CodefogTags\EventListener\DeclareTagsTablesListener;
use HeimrichHannot\FlareBundle\Integration\CodefogTags\Registry\CfgTagsJoinsRegistry;
use HeimrichHannot\FlareBundle\Integration\CodefogTags\Registry\CfgTagsManagersRegistry;
use HeimrichHannot\FlareBundle\Integration\CodefogTags\Registry\CfgTagsManagersResolver;
use HeimrichHannot\FlareBundle\Query\Catalog\TableCatalog;
use HeimrichHannot\FlareBundle\Query\Catalog\TableCatalogBuilder;
use HeimrichHannot\FlareBundle\Query\Catalog\TableCatalogContext;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\NullLogger;

final class DeclareTagsTablesListenerTest extends TestCase
{
    public function testATableWithoutTagsFieldsDeclaresAndRegistersNothing(): void
    {
        $joins = new CfgTagsJoinsRegistry();
        $managers = new CfgTagsManagersRegistry();
        $managers->set('tl_calendar_events', 'tags', 'some.manager');

        $resolver = new CfgTagsManagersResolver($managers, $this->createStub(ContainerInterface::class));

        $listener = new DeclareTagsTablesListener(
            tagsJoins: $joins,
            managersRegistry: $managers,
            managersResolver: $resolver,
            logger: new NullLogger(),
        );

        $builder = new TableCatalogBuilder('tl_news');
        $listener(new ListDriverBuildTableCatalogEvent(
            $builder->forEvent(),
            new TableCatalogContext('flare_news', 'tl_news', []),
        ));

        self::assertSame([TableCatalog::ALIAS_MAIN], $builder->build()->aliases());
        self::assertSame([], $joins->all());
    }
}
