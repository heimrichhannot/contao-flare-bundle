<?php

declare(strict_types=1);

namespace HeimrichHannot\FlareBundle\Tests\Integration\ContaoCalendar;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use HeimrichHannot\FlareBundle\Engine\Context\AggregationContext;
use HeimrichHannot\FlareBundle\Engine\Context\InteractiveContext;
use HeimrichHannot\FlareBundle\Engine\Loader\AggregationLoaderConfig;
use HeimrichHannot\FlareBundle\Engine\Loader\InteractiveLoaderConfig;
use HeimrichHannot\FlareBundle\Event\ModifyListQueryStructEvent;
use HeimrichHannot\FlareBundle\EventListener\QueryStructModifier\ConditionsModifierListener;
use HeimrichHannot\FlareBundle\EventListener\QueryStructModifier\PageModifierListener;
use HeimrichHannot\FlareBundle\EventListener\QueryStructModifier\SelectModifierListener;
use HeimrichHannot\FlareBundle\Filter\Resolver\FilterInvokerResolver;
use HeimrichHannot\FlareBundle\FilterElement\CalendarCurrentElement;
use HeimrichHannot\FlareBundle\Integration\ContaoCalendar\EventListener\CountEventsModifierListener;
use HeimrichHannot\FlareBundle\Integration\ContaoCalendar\EventListener\DoNotPaginateModifierListener;
use HeimrichHannot\FlareBundle\Integration\ContaoCalendar\ListType\EventsListType;
use HeimrichHannot\FlareBundle\Integration\ContaoCalendar\Loader\EventsAggregationLoader;
use HeimrichHannot\FlareBundle\Integration\ContaoCalendar\Loader\EventsInteractiveLoader;
use HeimrichHannot\FlareBundle\Paginator\PaginatorConfig;
use HeimrichHannot\FlareBundle\Query\Executor\FilterExecutor;
use HeimrichHannot\FlareBundle\Query\Executor\ListQueryDirector;
use HeimrichHannot\FlareBundle\Query\Factory\FilterQueryBuilderFactory;
use HeimrichHannot\FlareBundle\Query\Factory\ListExecutionContextFactory;
use HeimrichHannot\FlareBundle\Query\Factory\QueryBuilderFactory;
use HeimrichHannot\FlareBundle\Registry\Descriptor\FilterElementDescriptor;
use HeimrichHannot\FlareBundle\Registry\Descriptor\ListTypeDescriptor;
use HeimrichHannot\FlareBundle\Registry\FilterElementRegistry;
use HeimrichHannot\FlareBundle\Registry\FilterInvokerRegistry;
use HeimrichHannot\FlareBundle\Registry\ListTypeRegistry;
use HeimrichHannot\FlareBundle\Specification\FilterDefinition;
use HeimrichHannot\FlareBundle\Specification\ListSpecification;
use HeimrichHannot\FlareBundle\Util\DateTimeHelper;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Component\DependencyInjection\Container;
use Symfony\Component\EventDispatcher\EventDispatcher;
use Symfony\Component\Validator\Validation;

final class EventsNoSpanTest extends TestCase
{
    private Connection $db;
    private ListQueryDirector $director;
    private ListSpecification $list;

    protected function setUp(): void
    {
        $this->db = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        $this->db->executeStatement('CREATE TABLE tl_calendar_events (
            id INTEGER PRIMARY KEY, startTime INTEGER, endTime INTEGER,
            recurring INTEGER DEFAULT 0, recurrences INTEGER, repeatEach TEXT, repeatEnd INTEGER
        )');

        $dispatcher = new EventDispatcher();
        foreach ([
            new SelectModifierListener($this->db),
            new ConditionsModifierListener($this->db),
            new PageModifierListener(),
            new DoNotPaginateModifierListener(),
            new CountEventsModifierListener($this->db),
        ] as $listener) {
            $dispatcher->addListener(ModifyListQueryStructEvent::class, $listener);
        }

        $types = new ListTypeRegistry();
        $types->add(EventsListType::TYPE, new ListTypeDescriptor(new EventsListType()));
        $filters = new FilterElementRegistry();
        $filters->add(CalendarCurrentElement::TYPE, new FilterElementDescriptor(new CalendarCurrentElement()));
        $this->director = new ListQueryDirector(
            $dispatcher,
            new FilterExecutor(
                $dispatcher,
                $filters,
                new FilterInvokerResolver(new FilterInvokerRegistry(), $filters, new Container()),
                new FilterQueryBuilderFactory($this->db),
            ),
            new ListExecutionContextFactory($types, $dispatcher),
            new QueryBuilderFactory(Validation::createValidator(), $this->db),
            new NullLogger(),
        );

        $this->list = new ListSpecification(EventsListType::TYPE, EventsListType::DATA_CONTAINER);
        $this->db->insert('tl_calendar_events', [
            'id' => 1,
            'startTime' => $this->timestamp('2026-12-20'),
            'endTime' => $this->timestamp('2026-12-22'),
        ]);
    }

    public function testNoSpanAppliesBeforeCountingAndPaging(): void
    {
        $this->db->insert('tl_calendar_events', [
            'id' => 2,
            'startTime' => $this->timestamp('2026-12-23'),
            'endTime' => $this->timestamp('2026-12-23'),
        ]);

        self::assertSame(4, $this->total());
        self::assertSame(['2026-12-21'], $this->pageDates(2));

        $this->list->noSpan = true;
        self::assertSame(2, $this->total());
        self::assertSame(['2026-12-20'], $this->pageDates(1));
        self::assertSame(['2026-12-23'], $this->pageDates(2));
        self::assertSame([], $this->pageDates(3));
    }

    public function testRunningEventRemainsVisibleThroughItsLastDay(): void
    {
        $this->list->noSpan = true;
        $filter = new FilterDefinition(CalendarCurrentElement::TYPE, true);
        $filter->hasExtendedEvents = true;
        $filter->stopAt = '';
        $this->list->getFilters()->add($filter);

        foreach (['2026-12-20', '2026-12-21', '2026-12-22'] as $day) {
            $filter->startAt = $day . ' ' . DateTimeHelper::getTimeZone()->getName();
            self::assertSame(1, $this->total());
            self::assertSame(['2026-12-20'], $this->pageDates(1));
        }

        $filter->startAt = '2026-12-23 ' . DateTimeHelper::getTimeZone()->getName();
        self::assertSame(0, $this->total());
        self::assertSame([], $this->pageDates(1));
    }

    public function testNoSpanRetainsSeparateWeeklyOccurrences(): void
    {
        $this->list->noSpan = true;
        $this->db->update('tl_calendar_events', [
            'recurring' => 1,
            'recurrences' => 1,
            'repeatEach' => \serialize(['value' => 1, 'unit' => 'weeks']),
            'repeatEnd' => $this->timestamp('2026-12-29'),
        ], ['id' => 1]);

        self::assertSame(2, $this->total());
        self::assertSame(['2026-12-27'], $this->pageDates(2));
    }

    private function timestamp(string $day): int
    {
        return (new \DateTimeImmutable($day, DateTimeHelper::getTimeZone()))->getTimestamp();
    }

    private function total(): int
    {
        $config = new AggregationLoaderConfig($this->list, new AggregationContext(), []);

        return (new EventsAggregationLoader($config, $this->director))->fetchCount();
    }

    private function pageDates(int $page): array
    {
        $context = new InteractiveContext(new PaginatorConfig(itemsPerPage: 1, currentPage: $page));
        $config = new InteractiveLoaderConfig($this->list, $context, []);

        $entries = (new EventsInteractiveLoader($config, $this->director))->fetchEntries();

        return \array_column($entries, '_flare_event_group');
    }
}
