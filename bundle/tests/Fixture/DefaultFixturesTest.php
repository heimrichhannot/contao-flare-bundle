<?php

declare(strict_types=1);

namespace HeimrichHannot\FlareSandbox\Tests\Fixture;

use HeimrichHannot\FlareSandbox\Fixture\FixtureReader;
use HeimrichHannot\FlareSandbox\Record\Dataset;
use HeimrichHannot\FlareSandbox\Record\NeutralRecord;
use HeimrichHannot\FlareSandbox\Reference\ReferenceResolver;
use PHPUnit\Framework\TestCase;

/**
 * The shipped sample data (`fixtures/default/`, mounted at /fixtures in the tools container): enough entries to page
 * through, the hidden cases, and every filter element that ships with FLARE in use. Works on the unresolved records,
 * so references are `@alias:name` strings.
 */
final class DefaultFixturesTest extends TestCase
{
    private const DIR = '/fixtures/default';
    private const INT32_MAX = 2147483647;

    private static Dataset $dataset;

    public static function setUpBeforeClass(): void
    {
        self::$dataset = (new FixtureReader())->read(self::DIR, '/nonexistent', [], false);
    }

    public function testFiveDepartments(): void
    {
        self::assertSame(
            [
                'engineering' => 'Engineering',
                'product' => 'Product & Design',
                'sales' => 'Sales & Marketing',
                'operations' => 'Operations',
                'success' => 'Customer Success',
            ],
            array_map(
                static fn (NeutralRecord $r): string => $r->values['title'],
                self::byName('tl_sandbox_job_archive'),
            ),
        );
    }

    public function testTwentyJobPostingsAreVisible(): void
    {
        self::assertCount(20, self::visiblePostings());
    }

    public function testEveryHiddenCaseIsThere(): void
    {
        $now = time();
        $cases = ['filled' => [], 'future' => [], 'expired' => [], 'unpublished' => []];

        foreach (self::records('tl_sandbox_job') as $posting) {
            $v = $posting->values;
            $published = true === ($v['published'] ?? false);
            $started = '' === (string) ($v['start'] ?? '') || (int) $v['start'] <= $now;
            $running = '' === (string) ($v['stop'] ?? '') || (int) $v['stop'] > $now;
            $open = self::vacancies($posting) > 0;

            match (true) {
                $published && $started && $running && !$open => $cases['filled'][] = $posting,
                $published && !$started && $running && $open => $cases['future'][] = $posting,
                $published && $started && !$running && $open => $cases['expired'][] = $posting,
                !$published && $started && $running && $open => $cases['unpublished'][] = $posting,
                default => null,
            };
        }

        foreach ($cases as $case => $postings) {
            self::assertNotEmpty($postings, $case);
        }

        foreach ($cases['filled'] as $posting) {
            // The Engineering list has no vacancies filter: it would link a filled posting to a reader that 404s.
            self::assertNotSame('@job_archive:engineering', $posting->values['pid'], $posting->name);
        }
    }

    public function testHiddenPostingsUseVisibleCities(): void
    {
        $visible = self::visiblePostings();
        $visibleCities = array_unique(array_map(
            static fn (NeutralRecord $r): string => $r->values['location'],
            $visible,
        ));

        foreach (array_diff_key(self::byName('tl_sandbox_job'), $visible) as $hidden) {
            self::assertContains($hidden->values['location'], $visibleCities, $hidden->name);
        }
    }

    public function testEveryDepartmentHasVisiblePostingsEngineeringTheMost(): void
    {
        $counts = array_count_values(array_map(
            static fn (NeutralRecord $r): string => $r->values['pid'],
            self::visiblePostings(),
        ));

        foreach (array_keys(self::byName('tl_sandbox_job_archive')) as $department) {
            self::assertGreaterThan(0, $counts['@job_archive:' . $department] ?? 0, $department);
        }

        arsort($counts);
        self::assertSame('@job_archive:engineering', array_key_first($counts));
        self::assertGreaterThan(array_values($counts)[1], $counts['@job_archive:engineering']);
    }

    public function testEveryEmploymentTypeIsUsed(): void
    {
        $types = array_unique(array_map(
            static fn (NeutralRecord $r): string => $r->values['employmentType'],
            self::records('tl_sandbox_job'),
        ));
        sort($types);

        self::assertSame(['contract', 'full_time', 'internship', 'part_time', 'working_student'], $types);
    }

    public function testLocationsAndRemoteVary(): void
    {
        $departmentsByCity = [];
        $remote = 0;

        foreach (self::visiblePostings() as $posting) {
            $departmentsByCity[$posting->values['location']][$posting->values['pid']] = true;
            $remote += true === ($posting->values['remote'] ?? false) ? 1 : 0;
        }

        self::assertNotEmpty($departmentsByCity, 'visible postings');
        self::assertGreaterThanOrEqual(2, max(array_map('count', $departmentsByCity)), 'a city in several departments');
        self::assertGreaterThanOrEqual(3, $remote, 'remote postings');
        self::assertGreaterThanOrEqual(3, 20 - $remote, 'on-site postings');
    }

    public function testEachPostingOwnsThreeOrFourContentElements(): void
    {
        $counts = [];

        foreach (self::records('tl_content') as $element) {
            $pid = (string) ($element->values['pid'] ?? '');

            if (str_starts_with($pid, '@job:')) {
                $counts[substr($pid, 5)] = ($counts[substr($pid, 5)] ?? 0) + 1;
            }
        }

        foreach (array_keys(self::byName('tl_sandbox_job')) as $name) {
            self::assertContains($counts[$name] ?? 0, [3, 4], $name);
        }
    }

    public function testTitlesAndAliasesAreUnique(): void
    {
        $postings = self::records('tl_sandbox_job');

        foreach (['title', 'alias'] as $column) {
            $values = array_map(static fn (NeutralRecord $r): string => $r->values[$column], $postings);
            self::assertSame(array_unique($values), $values, $column);
        }
    }

    public function testTimesFitTheSigned32BitRange(): void
    {
        foreach (['tl_sandbox_job' => ['date'], 'tl_news' => ['date', 'time']] as $table => $columns) {
            foreach (self::records($table) as $record) {
                foreach ($columns as $column) {
                    self::assertLessThanOrEqual(self::INT32_MAX, (int) ($record->values[$column] ?? 0), $record->name);
                }
            }
        }
    }

    public function testTheJobsListShowsFourPerPageNewestFirst(): void
    {
        self::assertSame(4, self::listView('jobs')->values['flare_itemsPerPage']);
        self::assertSame(
            [['column' => 'date', 'direction' => 'DESC']],
            self::byName('tl_flare_list')['jobs']->values['sortSettings'],
        );
    }

    public function testEveryBundledFilterElementIsUsed(): void
    {
        $used = array_unique(array_map(
            static fn (NeutralRecord $r): string => $r->values['type'],
            array_filter(
                self::records('tl_flare_filter'),
                static fn (NeutralRecord $r): bool => true === ($r->values['published'] ?? false),
            ),
        ));

        foreach ([
            'flare_published', 'flare_archive', 'flare_search_keywords', 'flare_dateRange', 'flare_bool',
            'flare_dcaSelectField', 'flare_fieldValueChoice', 'flare_equation_simple', 'flare_relation_belongsTo',
            'flare_time_window',
        ] as $type) {
            self::assertContains($type, $used);
        }
    }

    public function testThreeNewsArchives(): void
    {
        self::assertSame(
            ['company' => 'Company', 'product' => 'Product', 'community' => 'Community'],
            array_map(static fn (NeutralRecord $r): string => $r->values['title'], self::byName('tl_news_archive')),
        );
    }

    public function testAtLeastTwentyFiveNewsAreVisibleFiveInEveryArchive(): void
    {
        $visible = self::visibleNews();
        self::assertGreaterThanOrEqual(25, \count($visible));

        $counts = array_count_values(array_map(static fn (NeutralRecord $r): string => $r->values['pid'], $visible));

        foreach (array_keys(self::byName('tl_news_archive')) as $archive) {
            self::assertGreaterThanOrEqual(5, $counts['@news_archive:' . $archive] ?? 0, $archive);
        }
    }

    public function testTheFutureNewsStays(): void
    {
        $future = array_filter(
            self::records('tl_news'),
            static fn (NeutralRecord $r): bool => '' !== (string) ($r->values['start'] ?? '')
                && (int) $r->values['start'] > time(),
        );

        self::assertCount(1, $future);
    }

    public function testFourToSixNewsAreFeatured(): void
    {
        $featured = array_filter(
            self::visibleNews(),
            static fn (NeutralRecord $r): bool => true === ($r->values['featured'] ?? false),
        );

        self::assertGreaterThanOrEqual(4, \count($featured));
        self::assertLessThanOrEqual(6, \count($featured));
    }

    public function testNewsHeadlinesAreUniqueAndNoPlaceholders(): void
    {
        $headlines = array_map(
            static fn (NeutralRecord $r): string => $r->values['headline'],
            self::records('tl_news'),
        );
        self::assertSame(array_unique($headlines), $headlines);

        foreach ([...$headlines, ...array_map(
            static fn (NeutralRecord $r): string => (string) ($r->values['teaser'] ?? ''),
            self::records('tl_news'),
        )] as $text) {
            foreach (['Sandbox news', 'Lorem', 'ipsum'] as $placeholder) {
                self::assertStringNotContainsStringIgnoringCase($placeholder, $text);
            }
        }
    }

    public function testTheNewsListShowsFivePerPageNewestFirst(): void
    {
        self::assertSame(5, self::listView('news')->values['flare_itemsPerPage']);
        self::assertSame(
            [['column' => 'date', 'direction' => 'DESC']],
            self::byName('tl_flare_list')['news']->values['sortSettings'] ?? null,
        );
    }

    public function testTheNewsListFiltersByArchiveDateAndFeatured(): void
    {
        $filters = self::filtersOf('news');

        self::assertSame(
            ['@news_archive:company', '@news_archive:product', '@news_archive:community'],
            $filters['flare_archive']->values['elm_whitelistParents'],
        );
        self::assertSame('date', $filters['flare_dateRange']->values['elm_fieldGeneric'] ?? null);
        self::assertSame('featured', $filters['flare_bool']->values['elm_fieldGeneric'] ?? null);
    }

    public function testEveryNewsOwnsTwoToFourContentElements(): void
    {
        $counts = [];

        foreach (self::records('tl_content') as $element) {
            $pid = (string) ($element->values['pid'] ?? '');

            if (str_starts_with($pid, '@news:')) {
                $counts[substr($pid, 6)] = ($counts[substr($pid, 6)] ?? 0) + 1;
            }
        }

        foreach (array_keys(self::visibleNews()) as $name) {
            self::assertContains($counts[$name] ?? 0, [2, 3, 4], $name);
        }
    }

    public function testNewsBodiesMixTextListsAndTables(): void
    {
        $types = [];

        foreach (self::records('tl_content') as $element) {
            if (str_starts_with((string) ($element->values['pid'] ?? ''), '@news:')) {
                $types[$element->values['type']] = true;
            }
        }

        self::assertSame(['list', 'table', 'text'], array_values(array_intersect(
            ['list', 'table', 'text'],
            array_keys($types),
        )));
    }

    public function testEventsHaveAPublishedFilter(): void
    {
        self::assertArrayHasKey('flare_published', self::filtersOf('events'));
    }

    /** A typo in an `@alias:name` reference fails here instead of in `make reset`. */
    public function testEveryReferenceResolves(): void
    {
        $resolver = new ReferenceResolver();
        $count = 0;

        foreach ($resolver->assignIds(self::$dataset)->tables() as $table) {
            foreach (self::records($table) as $record) {
                $resolver->resolve($record);
                ++$count;
            }
        }

        self::assertGreaterThan(0, $count);
    }

    /** @return list<NeutralRecord> */
    private static function records(string $table): array
    {
        return \in_array($table, self::$dataset->tables(), true) ? self::$dataset->records($table) : [];
    }

    /** @return array<string, NeutralRecord> */
    private static function byName(string $table): array
    {
        $byName = [];

        foreach (self::records($table) as $record) {
            $byName[$record->name] = $record;
        }

        return $byName;
    }

    /** The row's value, or the column's default (1) when the fixture leaves it out. */
    private static function vacancies(NeutralRecord $posting): int
    {
        return (int) ($posting->values['vacancies'] ?? 1);
    }

    /** @return array<string, NeutralRecord> published, started, not stopped, open positions */
    private static function visiblePostings(): array
    {
        return array_filter(self::byName('tl_sandbox_job'), static fn (NeutralRecord $r): bool => self::isVisible($r)
            && self::vacancies($r) > 0);
    }

    private static function isVisible(NeutralRecord $record): bool
    {
        $v = $record->values;
        $now = time();

        return true === ($v['published'] ?? false)
            && ('' === (string) ($v['start'] ?? '') || (int) $v['start'] <= $now)
            && ('' === (string) ($v['stop'] ?? '') || (int) $v['stop'] > $now);
    }

    /** @return array<string, NeutralRecord> the list's published filters by type (the last one of a type wins) */
    private static function filtersOf(string $list): array
    {
        $filters = [];

        foreach (self::records('tl_flare_filter') as $filter) {
            $ofList = ($filter->values['pid'] ?? null) === '@list:' . $list;

            if ($ofList && true === ($filter->values['published'] ?? false)) {
                $filters[$filter->values['type']] = $filter;
            }
        }

        return $filters;
    }

    /** @return array<string, NeutralRecord> */
    private static function visibleNews(): array
    {
        return array_filter(self::byName('tl_news'), static fn (NeutralRecord $r): bool => self::isVisible($r));
    }

    private static function listView(string $list): NeutralRecord
    {
        foreach (self::records('tl_content') as $element) {
            if (($element->values['type'] ?? null) === 'flare_listview'
                && ($element->values['flare_listId'] ?? null) === '@list:' . $list) {
                return $element;
            }
        }

        self::fail('no list view for list ' . $list);
    }
}
