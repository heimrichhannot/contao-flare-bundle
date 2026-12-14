<?php

declare(strict_types=1);

namespace HeimrichHannot\FlareBundle\Tests\Reference;

use Doctrine\DBAL\Configuration;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Logging\Middleware;
use HeimrichHannot\FlareBundle\Config\SchemaResolver;
use HeimrichHannot\FlareBundle\Config\SourceTransformer;
use HeimrichHannot\FlareBundle\DependencyInjection\Attribute\AsFilterElement;
use HeimrichHannot\FlareBundle\DependencyInjection\Attribute\AsListDriver;
use HeimrichHannot\FlareBundle\Engine\Intent\InteractiveIntent;
use HeimrichHannot\FlareBundle\Engine\View\InteractiveView;
use HeimrichHannot\FlareBundle\Enum\SqlEquationOperator;
use HeimrichHannot\FlareBundle\Event\ModifyListQueryStructEvent;
use HeimrichHannot\FlareBundle\Event\ListDriverBuildTableCatalogEvent;
use HeimrichHannot\FlareBundle\Event\QueryBaseInitializedEvent;
use HeimrichHannot\FlareBundle\Filter\Element\FilterElementInterface;
use HeimrichHannot\FlareBundle\Filter\Element\PublishedFilterElement;
use HeimrichHannot\FlareBundle\Filter\Element\SimpleEquationFilterElement;
use HeimrichHannot\FlareBundle\Filter\Element\TimeWindowFilterElement;
use HeimrichHannot\FlareBundle\Filter\Factory\FilterCompoundFactory;
use HeimrichHannot\FlareBundle\Filter\FilterCompound;
use HeimrichHannot\FlareBundle\Filter\Resolver\FilterOptionsResolver;
use HeimrichHannot\FlareBundle\Filter\Resolver\FilterTransformerResolver;
use HeimrichHannot\FlareBundle\Filter\Value\Choice\ValueChoice;
use HeimrichHannot\FlareBundle\Filter\Value\ChoiceValue;
use HeimrichHannot\FlareBundle\Filter\Value\ValueInterface;
use HeimrichHannot\FlareBundle\Integration\CodefogTags\FilterElement\CodefogTagsChoiceFilterElement;
use HeimrichHannot\FlareBundle\Integration\CodefogTags\Registry\CfgTagsJoinsRegistry;
use HeimrichHannot\FlareBundle\Integration\ContaoCalendar\EventListener\CountEventsModifierListener;
use HeimrichHannot\FlareBundle\Integration\ContaoCalendar\EventListener\DoNotPaginateModifierListener;
use HeimrichHannot\FlareBundle\Integration\ContaoCalendar\ListDriver\EventsListDriver;
use HeimrichHannot\FlareBundle\Integration\ContaoCalendar\Projector\EventsAggregationProjector;
use HeimrichHannot\FlareBundle\Integration\ContaoCalendar\Projector\EventsInteractiveProjector;
use HeimrichHannot\FlareBundle\List\Driver\ListDriverInterface;
use HeimrichHannot\FlareBundle\List\Driver\NewsListDriver;
use HeimrichHannot\FlareBundle\List\Entry\Entry;
use HeimrichHannot\FlareBundle\List\Entry\EntryCollection;
use HeimrichHannot\FlareBundle\List\Factory\ListCompoundFactory;
use HeimrichHannot\FlareBundle\List\ListCompound;
use HeimrichHannot\FlareBundle\List\Resolver\ListDriverResolver;
use HeimrichHannot\FlareBundle\List\Resolver\ListOptionsResolver;
use HeimrichHannot\FlareBundle\List\Resolver\ListTransformerResolver;
use HeimrichHannot\FlareBundle\Query\Catalog\Factory\TableCatalogFactory;
use HeimrichHannot\FlareBundle\Registry\FilterControlRegistry;
use HeimrichHannot\FlareBundle\Registry\FilterElementRegistry;
use HeimrichHannot\FlareBundle\Registry\ListDriverRegistry;
use HeimrichHannot\FlareBundle\Tests\Engine\EnginePipelineTrait;
use HeimrichHannot\FlareBundle\Tests\Fixture\Query\StatementLog;
use HeimrichHannot\FlareBundle\Tests\Fixture\Query\TagsTablesFixture;
use Psr\Log\NullLogger;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\EventDispatcher\EventDispatcher;

/**
 * Runs the bundled lists — the generic DC list on `tl_test`, News, Events and a Codefog tags filter on News — through
 * the real engine pipeline ({@see EnginePipelineTrait}) against SQLite in memory, with every executed statement
 * recorded in {@see $statementLog}. For {@see \PHPUnit\Framework\TestCase}s; call {@see createBundledConnection()}
 * first.
 *
 * The rows (later tasks reuse them; change them only together with every expectation):
 *
 * - `tl_test(id, published)`: `(1,1)`, `(2,0)`, `(3,1)`, `(4,1)`, `(5,0)` ({@see self::BUNDLED_TEST_ROWS}).
 * - `tl_news_archive(id, title)`: `(1,'A')`, `(2,'B')`.
 * - `tl_news(id, pid, headline, alias, date, published)`: `(1,1,'Charlie','charlie',300,'1')`,
 *   `(2,1,'alpha','alpha',100,'1')`, `(3,2,'Bravo','bravo',200,'1')`, `(4,2,'Delta','delta',200,'')`,
 *   `(5,9,'Echo','echo',400,'1')` — row 5 has no archive; `start`/`stop` are `''`.
 * - `tl_cfg_tag(id, name)`: `(1,'red')`, `(2,'green')`, `(3,'blue')`.
 * - `tl_cfg_tag_news(cfg_tag_id, news_id)`: `(1,1)`, `(2,1)`, `(1,3)`, `(3,2)`, `(7,5)` — tag 7 does not exist.
 * - `tl_calendar(id, title)`: `(1,'Cal')`.
 * - `tl_calendar_events`, all in calendar 1, times in UTC (every start at 12:00, so the date of an occurrence is the
 *   same in every time zone from UTC−11 to UTC+11), `start`/`stop` `''`:
 *   1. `Single day`: 2001-03-14 12:00–14:00, published.
 *   2. `Three days`: 2001-03-09 12:00 – 2001-03-11 18:00, published.
 *   3. `Weekly three times`: 2001-03-05 12:00–13:00, recurring weekly, `recurrences` 3, `repeatEnd` 2001-03-26
 *      13:00 (what Contao computes: the end plus three weeks), published.
 *   4. `Weekly unlimited`: 2001-02-26 12:00–13:00, recurring weekly, `recurrences` 0, `repeatEnd` set to
 *      2001-03-19 13:00, published. Contao writes 4294967295 for an unlimited event; the near `repeatEnd` keeps the
 *      occurrence expansion (which stops at `repeatEnd`) short, while SQL treats the event as unlimited.
 *   5. `Unpublished`: 2099-01-01 12:00–13:00, not published.
 */
trait BundledListsTrait
{
    use EnginePipelineTrait;

    /** The rows of `tl_test`: 1, 3 and 4 published. */
    private const BUNDLED_TEST_ROWS = [
        ['id' => 1, 'published' => 1],
        ['id' => 2, 'published' => 0],
        ['id' => 3, 'published' => 1],
        ['id' => 4, 'published' => 1],
        ['id' => 5, 'published' => 0],
    ];

    /** Every statement the connection of {@see createBundledConnection()} executed after its setup. */
    protected StatementLog $statementLog;

    private ?Connection $bundledConnection = null;

    private ?EventDispatcher $bundledDispatcher = null;

    private ?FilterCompoundFactory $bundledFilterFactory = null;

    private ?ListCompoundFactory $bundledListFactory = null;

    /** @var \WeakMap<ListCompound, \WeakMap<InteractiveIntent, InteractiveView>>|null */
    private ?\WeakMap $bundledViews = null;

    /**
     * SQLite in memory with the statement log attached, the tables and rows above, and the old query chain on the
     * dispatcher: the generic query modifiers ({@see createListQueryDirector()}), the Calendar modifiers with the
     * priorities of their {@see AsEventListener} attributes and the {@see TagsTablesFixture} (priority 250, as
     * Codefog's listener). The log is reset after the setup. Once per test.
     */
    protected function createBundledConnection(): Connection
    {
        $this->statementLog = new StatementLog();
        $configuration = (new Configuration())->setMiddlewares([new Middleware($this->statementLog)]);

        $connection = $this->createConnection(self::BUNDLED_TEST_ROWS, $configuration);
        $this->createNewsTables($connection);
        $this->createEventsTables($connection);

        $dispatcher = $this->bundledDispatcher();

        foreach ([new DoNotPaginateModifierListener(), new CountEventsModifierListener($connection)] as $listener) {
            $attribute = (new \ReflectionClass($listener))->getAttributes(AsEventListener::class)[0]->newInstance();
            $dispatcher->addListener(ModifyListQueryStructEvent::class, $listener, $attribute->priority);
        }

        $tagsTables = new TagsTablesFixture();
        $dispatcher->addListener(QueryBaseInitializedEvent::class, $tagsTables, 250);
        $dispatcher->addListener(ListDriverBuildTableCatalogEvent::class, $tagsTables->declare(...), 250);

        $this->createListQueryDirector($connection, $dispatcher);
        $this->statementLog->reset();

        return $this->bundledConnection = $connection;
    }

    /**
     * A list of a bundled type (`flare_news`, `flare_events`) through {@see ListCompoundFactory::create()}: the
     * driver's `buildList()` does not run, so the list has exactly $filters (keyed by their alias).
     *
     * @param list<FilterCompound> $filters
     * @param array<string, mixed> $config
     */
    protected function createBundledList(string $type, array $filters = [], array $config = []): ListCompound
    {
        $keyed = [];
        foreach ($filters as $filter) {
            $keyed[$filter->alias] = $filter;
        }

        return $this->bundledListFactory()->create($type, $keyed, $config);
    }

    /**
     * The row ids of the entries the list view shows for $intent, in their order.
     *
     * @return list<int>
     */
    protected function idsOf(ListCompound $list, InteractiveIntent $intent): array
    {
        return \array_map(
            static fn (Entry $entry): int => (int) $entry->row['id'],
            \iterator_to_array($this->entriesOf($list, $intent), false),
        );
    }

    /**
     * The total the list view counts for $intent.
     */
    protected function totalOf(ListCompound $list, InteractiveIntent $intent): int
    {
        return $this->viewOf($list, $intent)->getCount();
    }

    /**
     * The entries the list view shows for $intent.
     */
    protected function entriesOf(ListCompound $list, InteractiveIntent $intent): EntryCollection
    {
        return $this->viewOf($list, $intent)->getEntries();
    }

    /**
     * A fixed `cfg_tags_choice` filter on the tags of News (target `codefog_tags_news`) with the value $tagIds, under
     * the alias `tags_<ids>`. Its targeting is forced: the pipeline's element registry does not know the type, whose
     * registration marks it as targeted in production.
     */
    protected function tagsFilter(int ...$tagIds): FilterCompound
    {
        $choices = \array_map(static fn (int $id): ValueChoice => new ValueChoice((string) $id), $tagIds);

        return $this->bundledFilterFactory()->create(
            element: CodefogTagsChoiceFilterElement::TYPE,
            alias: 'tags_' . \implode('_', $tagIds),
            value: new ChoiceValue($choices),
            targetAlias: TagsTablesFixture::TAGS_ALIAS,
            targetingForced: true,
        );
    }

    /**
     * A fixed `flare_equation_simple` filter `title = $title` on the archive of News (target `news_archive`), under
     * the alias `archive`.
     */
    protected function archiveTitleFilter(string $title): FilterCompound
    {
        return $this->bundledFilterFactory()->create(
            element: SimpleEquationFilterElement::TYPE,
            alias: 'archive',
            config: ['left' => 'title', 'operator' => SqlEquationOperator::EQUALS, 'right' => $title],
            targetAlias: NewsListDriver::ALIAS_ARCHIVE,
        );
    }

    /**
     * A fixed filter of a bundled element type (`flare_equation_simple`, `flare_published`, `flare_time_window`,
     * `cfg_tags_choice`) through the real {@see FilterCompoundFactory}.
     *
     * @param array<string, mixed> $config
     */
    protected function bundledFilter(
        string          $type,
        string          $alias,
        array           $config = [],
        ?ValueInterface $value = null,
    ): FilterCompound {
        return $this->bundledFilterFactory()->create(element: $type, alias: $alias, config: $config, value: $value);
    }

    /**
     * The list view of $list for $intent through the projector registry (the Events projectors included), projected
     * once per list and intent instance, so that the entries and the total come from one projection.
     */
    private function viewOf(ListCompound $list, InteractiveIntent $intent): InteractiveView
    {
        $this->bundledViews ??= new \WeakMap();
        $this->bundledViews[$list] ??= new \WeakMap();

        if (isset($this->bundledViews[$list][$intent])) {
            return $this->bundledViews[$list][$intent];
        }

        $connection = $this->bundledConnection
            ?? throw new \LogicException('Call createBundledConnection() before projecting a list.');

        $registry = $this->createProjectorRegistry(
            $connection,
            $this->bundledDispatcher(),
            self::pageQuery($intent),
            extraProjectors: [EventsInteractiveProjector::class, EventsAggregationProjector::class],
        );

        $view = $registry->getProjectorFor($list, $intent)->project($list, $intent);
        self::assertInstanceOf(InteractiveView::class, $view);

        return $this->bundledViews[$list][$intent] = $view;
    }

    /**
     * The request query that selects the intent's page, under the parameter the projector reads it from: the intent's
     * page parameter, else `<form name>_page`.
     *
     * @return array<string, int>
     */
    private static function pageQuery(InteractiveIntent $intent): array
    {
        $param = $intent->getPaginatorQueryParameter() ?: $intent->getFormName();

        if ($param === $intent->getFormName()) {
            $param .= '_page';
        }

        return [$param => $intent->getPaginatorConfig()->getCurrentPageNumber()];
    }

    private function createNewsTables(Connection $connection): void
    {
        $connection->executeStatement('CREATE TABLE tl_news_archive (id INTEGER PRIMARY KEY, title TEXT DEFAULT \'\')');
        $connection->executeStatement(<<<'SQL'
            CREATE TABLE tl_news (
                id INTEGER PRIMARY KEY, pid INTEGER DEFAULT 0, headline TEXT DEFAULT '', alias TEXT DEFAULT '',
                date INTEGER DEFAULT 0, published TEXT DEFAULT '', start TEXT DEFAULT '', stop TEXT DEFAULT ''
            )
            SQL);
        $connection->executeStatement('CREATE TABLE tl_cfg_tag (id INTEGER PRIMARY KEY, name TEXT DEFAULT \'\')');
        $connection->executeStatement('CREATE TABLE tl_cfg_tag_news (cfg_tag_id INTEGER, news_id INTEGER)');

        foreach ([[1, 'A'], [2, 'B']] as [$id, $title]) {
            $connection->insert('tl_news_archive', ['id' => $id, 'title' => $title]);
        }

        foreach ([
            [1, 1, 'Charlie', 'charlie', 300, '1'],
            [2, 1, 'alpha', 'alpha', 100, '1'],
            [3, 2, 'Bravo', 'bravo', 200, '1'],
            [4, 2, 'Delta', 'delta', 200, ''],
            [5, 9, 'Echo', 'echo', 400, '1'],
        ] as [$id, $pid, $headline, $alias, $date, $published]) {
            $connection->insert('tl_news', [
                'id' => $id,
                'pid' => $pid,
                'headline' => $headline,
                'alias' => $alias,
                'date' => $date,
                'published' => $published,
            ]);
        }

        foreach ([[1, 'red'], [2, 'green'], [3, 'blue']] as [$id, $name]) {
            $connection->insert('tl_cfg_tag', ['id' => $id, 'name' => $name]);
        }

        foreach ([[1, 1], [2, 1], [1, 3], [3, 2], [7, 5]] as [$tagId, $newsId]) {
            $connection->insert('tl_cfg_tag_news', ['cfg_tag_id' => $tagId, 'news_id' => $newsId]);
        }
    }

    private function createEventsTables(Connection $connection): void
    {
        $connection->executeStatement('CREATE TABLE tl_calendar (id INTEGER PRIMARY KEY, title TEXT DEFAULT \'\')');
        $connection->executeStatement(<<<'SQL'
            CREATE TABLE tl_calendar_events (
                id INTEGER PRIMARY KEY, pid INTEGER DEFAULT 0, title TEXT DEFAULT '', alias TEXT DEFAULT '',
                published TEXT DEFAULT '', start TEXT DEFAULT '', stop TEXT DEFAULT '', startTime INTEGER NULL,
                endTime INTEGER NULL, recurring INTEGER DEFAULT 0, repeatEach TEXT DEFAULT '',
                recurrences INTEGER DEFAULT 0, repeatEnd INTEGER DEFAULT 0
            )
            SQL);

        $connection->insert('tl_calendar', ['id' => 1, 'title' => 'Cal']);

        $weekly = \serialize(['unit' => 'weeks', 'value' => '1']);

        foreach ([
            [1, 'Single day', '2001-03-14 12:00', '2001-03-14 14:00', '1', '', 0, null],
            [2, 'Three days', '2001-03-09 12:00', '2001-03-11 18:00', '1', '', 0, null],
            [3, 'Weekly three times', '2001-03-05 12:00', '2001-03-05 13:00', '1', $weekly, 3, '2001-03-26 13:00'],
            [4, 'Weekly unlimited', '2001-02-26 12:00', '2001-02-26 13:00', '1', $weekly, 0, '2001-03-19 13:00'],
            [5, 'Unpublished', '2099-01-01 12:00', '2099-01-01 13:00', '', '', 0, null],
        ] as [$id, $title, $start, $end, $published, $repeatEach, $recurrences, $repeatEnd]) {
            $connection->insert('tl_calendar_events', [
                'id' => $id,
                'pid' => 1,
                'title' => $title,
                'alias' => \strtolower(\str_replace(' ', '-', $title)),
                'published' => $published,
                'startTime' => self::utc($start),
                'endTime' => self::utc($end),
                'recurring' => $repeatEach !== '' ? 1 : 0,
                'repeatEach' => $repeatEach,
                'recurrences' => $recurrences,
                'repeatEnd' => $repeatEnd !== null ? self::utc($repeatEnd) : 0,
            ]);
        }
    }

    /**
     * The Unix timestamp of a `Y-m-d H:i` time in UTC.
     */
    protected static function utc(string $time): int
    {
        return (new \DateTimeImmutable($time, new \DateTimeZone('UTC')))->getTimestamp();
    }

    private function bundledDispatcher(): EventDispatcher
    {
        return $this->bundledDispatcher ??= new EventDispatcher();
    }

    private function bundledFilterFactory(): FilterCompoundFactory
    {
        if ($this->bundledFilterFactory !== null) {
            return $this->bundledFilterFactory;
        }

        $dispatcher = $this->bundledDispatcher();
        $elements = new FilterElementRegistry();

        foreach ([
            new SimpleEquationFilterElement(),
            new PublishedFilterElement(),
            new TimeWindowFilterElement(),
            new CodefogTagsChoiceFilterElement(
                new CfgTagsJoinsRegistry(),
                new NullLogger(),
            ),
        ] as $element) {
            $attribute = self::elementAttribute($element);
            $elements->add($element, $attribute, $attribute->type);
        }

        return $this->bundledFilterFactory = new FilterCompoundFactory(
            filterElementRegistry: $elements,
            filterControlRegistry: new FilterControlRegistry(),
            filterOptionsResolver: new FilterOptionsResolver(new SchemaResolver()),
            filterTransformerResolver: new FilterTransformerResolver(new SourceTransformer(), $dispatcher),
        );
    }

    private function bundledListFactory(): ListCompoundFactory
    {
        if ($this->bundledListFactory !== null) {
            return $this->bundledListFactory;
        }

        $registry = new ListDriverRegistry();

        foreach ([
            new NewsListDriver($this->bundledFilterFactory()),
            new EventsListDriver($this->bundledFilterFactory()),
        ] as $driver) {
            $attribute = self::driverAttribute($driver);
            $registry->add($driver, $attribute, $attribute->type);
        }

        return $this->bundledListFactory = new ListCompoundFactory(
            $registry,
            new ListOptionsResolver(new SchemaResolver()),
            new ListTransformerResolver(new SourceTransformer(), $this->bundledDispatcher()),
            new ListDriverResolver($registry),
            new TableCatalogFactory($this->bundledDispatcher()),
        );
    }

    private static function elementAttribute(FilterElementInterface $element): AsFilterElement
    {
        return (new \ReflectionClass($element))->getAttributes(AsFilterElement::class)[0]->newInstance();
    }

    private static function driverAttribute(ListDriverInterface $driver): AsListDriver
    {
        return (new \ReflectionClass($driver))->getAttributes(AsListDriver::class)[0]->newInstance();
    }
}
