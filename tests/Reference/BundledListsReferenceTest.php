<?php

declare(strict_types=1);

namespace HeimrichHannot\FlareBundle\Tests\Reference;

use HeimrichHannot\FlareBundle\Engine\Intent\InteractiveIntent;
use HeimrichHannot\FlareBundle\Filter\Element\PublishedFilterElement;
use HeimrichHannot\FlareBundle\Filter\Element\TimeWindowFilterElement;
use HeimrichHannot\FlareBundle\Filter\FilterCompound;
use HeimrichHannot\FlareBundle\Integration\ContaoCalendar\ListDriver\EventsListDriver;
use HeimrichHannot\FlareBundle\List\Driver\NewsListDriver;
use HeimrichHannot\FlareBundle\List\Entry\Entry;
use HeimrichHannot\FlareBundle\List\ListCompound;
use HeimrichHannot\FlareBundle\Paginator\PaginatorConfig;
use HeimrichHannot\FlareBundle\Sort\SortOrder;
use HeimrichHannot\FlareBundle\Sort\SortOrderSequence;
use HeimrichHannot\FlareBundle\Tests\Filter\Element\StubsContaoDcaTrait;
use HeimrichHannot\FlareBundle\Tests\Fixture\Query\TagsTablesFixture;
use PHPUnit\Framework\TestCase;

/**
 * What the bundled lists return — ids, counts and order — on the query chain before the query refactor, over the rows
 * of {@see BundledListsTrait}. Unsorted lists compare their ids sorted.
 *
 * With the environment variable `FLARE_REFERENCE_DUMP=<path>`, the statements every case executed are written to
 * that file as Markdown (rewritten on every run, cases in the order they ran); without it nothing is written.
 */
final class BundledListsReferenceTest extends TestCase
{
    use BundledListsTrait;
    use StubsContaoDcaTrait;

    private const DUMP_VARIABLE = 'FLARE_REFERENCE_DUMP';

    /** The Markdown sections of the cases run so far, for the dump. */
    private static string $dump = '';

    /** The time the case started: a bound parameter from then until its end is the request time. */
    private int $startedAt = 0;

    protected function setUp(): void
    {
        $this->createBundledConnection();

        // what Contao's DCA declares for the columns the time window picks
        $this->stubDca('tl_calendar_events', ['fields' => [
            'startTime' => ['sql' => 'bigint(20) NULL'],
            'endTime' => ['sql' => 'bigint(20) NULL'],
            'recurring' => ['sql' => ['type' => 'boolean', 'default' => false]],
            'recurrences' => ['sql' => 'smallint(5) unsigned NOT NULL default 0'],
            'repeatEnd' => ['sql' => 'int(10) unsigned NOT NULL default 0'],
        ]]);

        $this->startedAt = \time();
    }

    protected function tearDown(): void
    {
        if (\getenv(self::DUMP_VARIABLE)) {
            self::$dump .= $this->dumpSection();
        }
    }

    public static function tearDownAfterClass(): void
    {
        $path = \getenv(self::DUMP_VARIABLE);

        if (!$path || self::$dump === '') {
            return;
        }

        \file_put_contents($path, self::dumpHeader() . self::$dump);
        self::$dump = '';
    }

    public function testGenericListUnfiltered(): void
    {
        $list = $this->createList();
        $intent = self::intent();

        self::assertSame([1, 2, 3, 4, 5], self::sorted($this->idsOf($list, $intent)));
        self::assertSame(5, $this->totalOf($list, $intent));
    }

    public function testGenericListPublishedOnly(): void
    {
        $list = $this->createList(self::publishedOnly());
        $intent = self::intent();

        self::assertSame([1, 3, 4], self::sorted($this->idsOf($list, $intent)));
        self::assertSame(3, $this->totalOf($list, $intent));
    }

    public function testNewsUnfiltered(): void
    {
        $list = $this->createBundledList(NewsListDriver::TYPE);
        $intent = self::intent();

        self::assertSame([1, 2, 3, 4, 5], self::sorted($this->idsOf($list, $intent)));
        self::assertSame(5, $this->totalOf($list, $intent));
    }

    public function testNewsPublished(): void
    {
        $list = $this->createBundledList(NewsListDriver::TYPE, [$this->publishedFilter()]);
        $intent = self::intent();

        self::assertSame([1, 2, 3, 5], self::sorted($this->idsOf($list, $intent)));
        self::assertSame(4, $this->totalOf($list, $intent));
    }

    public function testNewsArchiveFilterDropsOrphans(): void
    {
        $list = $this->createBundledList(NewsListDriver::TYPE, [$this->archiveTitleFilter('A')]);
        $intent = self::intent();

        self::assertSame([1, 2], self::sorted($this->idsOf($list, $intent)));
        self::assertSame(2, $this->totalOf($list, $intent));
    }

    public function testNewsSortedByHeadline(): void
    {
        $list = $this->createBundledList(NewsListDriver::TYPE);
        $intent = self::intent(SortOrder::of('main', 'headline'));

        // SQLite compares bytes: upper case before lower case
        self::assertSame([3, 1, 4, 5, 2], $this->idsOf($list, $intent));
        self::assertSame(5, $this->totalOf($list, $intent));
    }

    public function testNewsPublishedSortedByDateDesc(): void
    {
        $list = $this->createBundledList(NewsListDriver::TYPE, [$this->publishedFilter()]);
        $intent = self::intent(SortOrder::of('main', 'date', SortOrder::DESC));

        self::assertSame([5, 1, 3, 2], $this->idsOf($list, $intent));
        self::assertSame(4, $this->totalOf($list, $intent));
    }

    public function testNewsSecondPage(): void
    {
        $list = $this->createBundledList(NewsListDriver::TYPE, [$this->publishedFilter()]);
        $intent = self::intent(SortOrder::of('main', 'headline'), perPage: 2, page: 2);

        self::assertSame([5, 2], $this->idsOf($list, $intent));
        self::assertSame(4, $this->totalOf($list, $intent));
    }

    public function testOnlyTheNewsListHoldsTheTagsTablesInItsCatalog(): void
    {
        $news = $this->createBundledList(NewsListDriver::TYPE);
        $events = $this->createBundledList(EventsListDriver::TYPE);

        self::assertTrue($news->catalog->has(TagsTablesFixture::TAGS_ALIAS));
        self::assertSame(TagsTablesFixture::JOIN_TABLE, $news->catalog->table(TagsTablesFixture::JOIN_ALIAS));
        self::assertSame('tl_cfg_tag', $news->catalog->table(TagsTablesFixture::TAGS_ALIAS));
        self::assertNotContains(TagsTablesFixture::JOIN_ALIAS, $news->catalog->visibleAliases());
        self::assertFalse($events->catalog->has(TagsTablesFixture::TAGS_ALIAS));
        self::assertFalse($events->catalog->has(TagsTablesFixture::JOIN_ALIAS));
    }

    public function testOneTagsFilter(): void
    {
        $list = $this->createBundledList(NewsListDriver::TYPE, [$this->tagsFilter(1)]);
        $intent = self::intent();

        self::assertSame([1, 3], self::sorted($this->idsOf($list, $intent)));
        self::assertSame(2, $this->totalOf($list, $intent));
    }

    public function testOneTagsFilterWithTwoTags(): void
    {
        $list = $this->createBundledList(NewsListDriver::TYPE, [$this->tagsFilter(1, 2)]);
        $intent = self::intent();

        self::assertSame([1, 3], self::sorted($this->idsOf($list, $intent)));
        self::assertSame(2, $this->totalOf($list, $intent));
    }

    public function testTwoTagsFilters(): void
    {
        $list = $this->createBundledList(NewsListDriver::TYPE, [$this->tagsFilter(1), $this->tagsFilter(2)]);
        $intent = self::intent();

        // both filters restrict the same joined tag row, which cannot be tag 1 and tag 2 at once
        self::assertSame([], $this->idsOf($list, $intent));
        self::assertSame(0, $this->totalOf($list, $intent));
    }

    public function testEventsUnfiltered(): void
    {
        $list = $this->createBundledList(EventsListDriver::TYPE);
        $intent = self::intent();

        self::assertSame([
            [4, '2001-02-26'],
            [4, '2001-03-05'],
            [3, '2001-03-05'],
            [2, '2001-03-09'],
            [2, '2001-03-10'],
            [2, '2001-03-11'],
            [4, '2001-03-12'],
            [3, '2001-03-12'],
            [1, '2001-03-14'],
            [4, '2001-03-19'],
            [3, '2001-03-19'],
            [3, '2001-03-26'],
            [5, '2099-01-01'],
        ], $this->occurrencesOf($list, $intent));
        self::assertSame(13, $this->totalOf($list, $intent));
    }

    public function testEventsTimeWindow(): void
    {
        $list = $this->createBundledList(EventsListDriver::TYPE, [$this->timeWindowFilter(recurrence: false)]);
        $intent = self::intent();

        // only the rows starting or overlapping in the window, but each with all its occurrences
        self::assertSame([
            [2, '2001-03-09'],
            [2, '2001-03-10'],
            [2, '2001-03-11'],
            [1, '2001-03-14'],
        ], $this->occurrencesOf($list, $intent));
        self::assertSame(4, $this->totalOf($list, $intent));
    }

    public function testEventsTimeWindowWithRecurrence(): void
    {
        $list = $this->createBundledList(EventsListDriver::TYPE, [$this->timeWindowFilter(recurrence: true)]);
        $intent = self::intent();

        // the recurring rows join, each with all its occurrences
        self::assertSame([
            [4, '2001-02-26'],
            [4, '2001-03-05'],
            [3, '2001-03-05'],
            [2, '2001-03-09'],
            [2, '2001-03-10'],
            [2, '2001-03-11'],
            [4, '2001-03-12'],
            [3, '2001-03-12'],
            [1, '2001-03-14'],
            [4, '2001-03-19'],
            [3, '2001-03-19'],
            [3, '2001-03-26'],
        ], $this->occurrencesOf($list, $intent));
        self::assertSame(12, $this->totalOf($list, $intent));
    }

    public function testEventsSecondPage(): void
    {
        $list = $this->createBundledList(EventsListDriver::TYPE);
        $intent = self::intent(perPage: 5, page: 2);

        // occurrences 6 to 10 of the unfiltered list
        self::assertSame([
            [2, '2001-03-11'],
            [4, '2001-03-12'],
            [3, '2001-03-12'],
            [1, '2001-03-14'],
            [4, '2001-03-19'],
        ], $this->occurrencesOf($list, $intent));
        self::assertSame(13, $this->totalOf($list, $intent));
    }

    /**
     * The list view's intent: form `f`, sorted by $sort if given, $perPage entries per page (0: all) and page $page.
     */
    private static function intent(?SortOrder $sort = null, int $perPage = 0, int $page = 1): InteractiveIntent
    {
        return new InteractiveIntent(
            paginatorConfig: new PaginatorConfig(itemsPerPage: $perPage, currentPage: $page),
            formName: 'f',
            sortOrderSequence: $sort !== null ? new SortOrderSequence([$sort]) : null,
        );
    }

    /**
     * The `flare_published` filter as the News and Events drivers add it.
     */
    private function publishedFilter(): FilterCompound
    {
        return $this->bundledFilter(PublishedFilterElement::TYPE, 'published', [
            'published_field' => 'published',
            'start_field' => 'start',
            'stop_field' => 'stop',
            'invert' => false,
        ]);
    }

    /**
     * A `flare_time_window` filter on the events' times, 2001-03-10 00:00 – 2001-03-20 00:00 UTC, overlapping with
     * the end; with $recurrence, also over the recurrence columns.
     */
    private function timeWindowFilter(bool $recurrence): FilterCompound
    {
        $utc = new \DateTimeZone('UTC');
        $config = [
            'start_at' => new \DateTimeImmutable('2001-03-10 00:00', $utc),
            'stop_at' => new \DateTimeImmutable('2001-03-20 00:00', $utc),
            'start_field' => 'startTime',
            'stop_field' => 'endTime',
            'overlap' => true,
        ];

        if ($recurrence) {
            $config += [
                'use_recurrence' => true,
                'recurring_field' => 'recurring',
                'recurrences_field' => 'recurrences',
                'repeat_end_field' => 'repeatEnd',
            ];
        }

        return $this->bundledFilter(TimeWindowFilterElement::TYPE, 'time_window', $config);
    }

    /**
     * The occurrences the list view shows: the row id and the event group (the date) of each entry, in their order.
     *
     * @return list<array{int, string}>
     */
    private function occurrencesOf(ListCompound $list, InteractiveIntent $intent): array
    {
        return \array_map(
            static fn (Entry $entry): array => [(int) $entry->row['id'], (string) $entry->row['_flare_event_group']],
            \iterator_to_array($this->entriesOf($list, $intent), false),
        );
    }

    /**
     * @param list<int> $ids
     *
     * @return list<int>
     */
    private static function sorted(array $ids): array
    {
        \sort($ids);

        return $ids;
    }

    private static function dumpHeader(): string
    {
        return <<<'MD'
            # Query SQL before the query refactor

            Generated by `tests/Reference/BundledListsReferenceTest.php` with `FLARE_REFERENCE_DUMP=<path>`: the
            statements every reference case executed on the old query chain (`ModifyListQueryStructEvent` listeners),
            SQLite in memory, in their order, each followed by its parameters as JSON. `"<now>"` stands for a parameter
            bound to the request time (`time()`).

            MD;
    }

    /**
     * The case's section: its statements, each as an `sql` block followed by its parameters as a JSON line.
     */
    private function dumpSection(): string
    {
        $section = "\n## {$this->getName(false)}\n";

        foreach ($this->statementLog->statements() as $statement)
        {
            $params = \array_map($this->maskRequestTime(...), $statement['params']);
            $json = \json_encode($params, \JSON_UNESCAPED_SLASHES | \JSON_UNESCAPED_UNICODE | \JSON_THROW_ON_ERROR);

            $section .= "\n```sql\n{$statement['sql']}\n```\n\nParameters: `{$json}`\n";
        }

        return $section;
    }

    /**
     * A parameter bound to the request time becomes `<now>`, so that the dump is the same on every run.
     */
    private function maskRequestTime(mixed $value): mixed
    {
        return \is_int($value) && $value >= $this->startedAt && $value <= \time() ? '<now>' : $value;
    }
}
