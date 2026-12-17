<?php

declare(strict_types=1);

namespace HeimrichHannot\FlareBundle\Tests\Query\Catalog;

use HeimrichHannot\FlareBundle\Config\SchemaResolver;
use HeimrichHannot\FlareBundle\Config\SourceTransformer;
use HeimrichHannot\FlareBundle\Event\ListDriverBuildTableCatalogEvent;
use HeimrichHannot\FlareBundle\EventListener\NamedDispatch\ListDriverBuildTableCatalogListener;
use HeimrichHannot\FlareBundle\Exception\FlareException;
use HeimrichHannot\FlareBundle\Filter\Factory\FilterCompoundFactory;
use HeimrichHannot\FlareBundle\Filter\Resolver\FilterOptionsResolver;
use HeimrichHannot\FlareBundle\Filter\Resolver\FilterTransformerResolver;
use HeimrichHannot\FlareBundle\Integration\ContaoCalendar\ListDriver\EventsListDriver;
use HeimrichHannot\FlareBundle\List\Driver\AbstractListDriver;
use HeimrichHannot\FlareBundle\List\Driver\ListDriverInterface;
use HeimrichHannot\FlareBundle\List\Driver\NewsListDriver;
use HeimrichHannot\FlareBundle\Query\Catalog\Declarer;
use HeimrichHannot\FlareBundle\Query\Catalog\Factory\TableCatalogFactory;
use HeimrichHannot\FlareBundle\Query\Catalog\TableCatalog;
use HeimrichHannot\FlareBundle\Query\Catalog\TableCatalogBuilderInterface;
use HeimrichHannot\FlareBundle\Query\Catalog\TableCatalogContext;
use HeimrichHannot\FlareBundle\Query\JoinTypeEnum;
use HeimrichHannot\FlareBundle\Registry\FilterControlRegistry;
use HeimrichHannot\FlareBundle\Registry\FilterElementRegistry;
use PHPUnit\Framework\TestCase;
use Symfony\Component\EventDispatcher\EventDispatcher;

final class TableCatalogFactoryTest extends TestCase
{
    private static function declaringDriver(string $alias = 'a'): ListDriverInterface
    {
        return new class($alias) extends AbstractListDriver {
            public function __construct(private readonly string $alias) {}

            public function buildTableCatalog(TableCatalogBuilderInterface $builder, TableCatalogContext $context): void
            {
                $builder->join($this->alias, 'tl_' . $this->alias)
                    ->on($builder->physical($this->alias, 'id') . ' = ' . $builder->physical('main', 'pid'));
            }
        };
    }

    private static function bareDriver(): ListDriverInterface
    {
        return new class implements ListDriverInterface {
            public function resolveDcTable(string $type, array $config, array $attributes): string
            {
                return 'tl_test';
            }
        };
    }

    public function testDriverDeclaresThenListenersExtend(): void
    {
        $dispatcher = new EventDispatcher();
        $dispatcher->addListener(
            ListDriverBuildTableCatalogEvent::class,
            static function (ListDriverBuildTableCatalogEvent $event): void {
                $event->builder->join('b', 'tl_b')
                    ->on($event->builder->physical('b', 'id') . ' = ' . $event->builder->physical('main', 'pid'));
            },
        );

        $catalog = (new TableCatalogFactory($dispatcher))->create(self::declaringDriver(), 'test_list', 'tl_test', []);

        self::assertSame(['main', 'a', 'b'], $catalog->aliases());
        self::assertSame(Declarer::Driver, $catalog->get('a')->declarer);
        self::assertSame(Declarer::Event, $catalog->get('b')->declarer);
    }

    public function testTheEventIsAlsoDispatchedUnderItsNamedAlias(): void
    {
        $dispatcher = new EventDispatcher();
        $dispatcher->addListener(
            ListDriverBuildTableCatalogEvent::class,
            new ListDriverBuildTableCatalogListener($dispatcher),
            -200,
        );

        $own = 0;
        $other = 0;
        $dispatcher->addListener('flare.list_driver.test_list.table_catalog', static function () use (&$own): void {
            ++$own;
        });
        $dispatcher->addListener('flare.list_driver.other.table_catalog', static function () use (&$other): void {
            ++$other;
        });

        (new TableCatalogFactory($dispatcher))->create(self::declaringDriver(), 'test_list', 'tl_test', []);

        self::assertSame(1, $own);
        self::assertSame(0, $other);
    }

    public function testADriverWithoutTheContractGetsMainOnly(): void
    {
        $catalog = (new TableCatalogFactory(new EventDispatcher()))->create(
            self::bareDriver(),
            'test_list',
            'tl_test',
            [],
        );

        self::assertSame(['main'], $catalog->aliases());
        self::assertSame('tl_test', $catalog->table('main'));
    }

    public function testAFlareExceptionFromTheHookPropagates(): void
    {
        $exception = new FlareException('from the hook');
        $driver = new class($exception) extends AbstractListDriver {
            public function __construct(private readonly FlareException $exception) {}

            public function buildTableCatalog(TableCatalogBuilderInterface $builder, TableCatalogContext $context): void
            {
                throw $this->exception;
            }
        };

        try {
            (new TableCatalogFactory(new EventDispatcher()))->create($driver, 'test_list', 'tl_test', []);
            self::fail('The hook\'s exception must propagate.');
        } catch (FlareException $caught) {
            self::assertSame($exception, $caught);
        }
    }

    public function testAFlareExceptionFromAListenerPropagates(): void
    {
        $exception = new FlareException('from a listener');
        $dispatcher = new EventDispatcher();
        $dispatcher->addListener(
            ListDriverBuildTableCatalogEvent::class,
            static function () use ($exception): void {
                throw $exception;
            },
        );

        try {
            (new TableCatalogFactory($dispatcher))->create(self::bareDriver(), 'test_list', 'tl_test', []);
            self::fail('The listener\'s exception must propagate.');
        } catch (FlareException $caught) {
            self::assertSame($exception, $caught);
        }
    }

    public function testNewsAndEventsDeclareTheirArchiveJoins(): void
    {
        $filters = new FilterCompoundFactory(
            new FilterElementRegistry(),
            new FilterControlRegistry(),
            new FilterOptionsResolver(new SchemaResolver()),
            new FilterTransformerResolver(new SourceTransformer(), new EventDispatcher()),
        );
        $factory = new TableCatalogFactory(new EventDispatcher());

        foreach ([
            ['news_archive', 'tl_news_archive', new NewsListDriver($filters), 'tl_news'],
            ['events_archive', 'tl_calendar', new EventsListDriver($filters), 'tl_calendar_events'],
        ] as [$alias, $table, $driver, $dc]) {
            $catalog = $factory->create($driver, 'bundled', $dc, []);
            $archive = $catalog->get($alias);

            self::assertSame($table, $archive->table);
            self::assertSame(JoinTypeEnum::INNER, $archive->join?->type);
            self::assertSame(TableCatalog::ALIAS_MAIN, $archive->join->from);
            self::assertFalse($archive->multiplying);
            self::assertFalse($archive->mandatory);
            self::assertFalse($archive->hidden);
            self::assertSame(Declarer::Driver, $archive->declarer);
            self::assertSame("{{={$alias}.id}} = {{=main.pid}}", $archive->join->condition);
        }
    }
}
