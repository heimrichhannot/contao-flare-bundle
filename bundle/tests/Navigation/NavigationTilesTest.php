<?php

declare(strict_types=1);

namespace HeimrichHannot\FlareSandbox\Tests\Navigation;

use HeimrichHannot\FlareSandbox\Navigation\ListPage;
use HeimrichHannot\FlareSandbox\Navigation\ListRef;
use HeimrichHannot\FlareSandbox\Navigation\NavigationTiles;
use PHPUnit\Framework\TestCase;

final class NavigationTilesTest extends TestCase
{
    public function testTheIconFollowsTheTable(): void
    {
        $tables = ['tl_news', 'tl_calendar_events', 'tl_member', 'tl_faq', 'tl_page', 'tl_files', 'tl_product'];
        $pages = array_map(static fn (string $table): ListPage => self::page([self::list('L', 'L', $table)]), $tables);
        $pages[] = self::page([ListRef::missing()]);

        self::assertSame(
            ['newspaper', 'calendar', 'users', 'message-circle', 'network', 'folder', 'list', 'list'],
            array_column(NavigationTiles::of($pages), 'icon'),
        );
    }

    public function testJobPostingsGetTheBriefcase(): void
    {
        $tile = NavigationTiles::of([self::page([self::list('Jobs', 'Generic', 'tl_sandbox_job')])])[0];

        self::assertSame('briefcase', $tile['icon']);
    }

    public function testOneListIsAFlameTile(): void
    {
        $tile = NavigationTiles::of([self::page([self::list('News', 'News', 'tl_news')])])[0];

        self::assertSame('News page', $tile['title']);
        self::assertSame('/news', $tile['path']);
        self::assertFalse($tile['multi']);
        self::assertSame(1, $tile['count']);
    }

    public function testSeveralListsAreMulti(): void
    {
        $tiles = NavigationTiles::of([
            self::page([self::list('A', 'News', 'tl_news'), self::list('B', 'News', 'tl_news')]),
            self::page([self::list('A', 'News', 'tl_news'), self::list('B', 'Events', 'tl_calendar_events')]),
        ]);

        self::assertTrue($tiles[0]['multi']);
        self::assertSame(2, $tiles[0]['count']);
        self::assertSame('newspaper', $tiles[0]['icon']);
        self::assertSame('layers', $tiles[1]['icon']);
    }

    public function testTheLabelRuleIsPassedOn(): void
    {
        $tile = NavigationTiles::of([
            self::page([self::list('News', 'News', 'tl_news'), self::list('Calendar', 'Events', 'tl_calendar_events')]),
        ])[0];

        self::assertSame(
            [
                ['title' => 'News', 'typeLabel' => 'News', 'showLabel' => false, 'missing' => false],
                ['title' => 'Calendar', 'typeLabel' => 'Events', 'showLabel' => true, 'missing' => false],
            ],
            $tile['lists'],
        );
    }

    /**
     * @param list<ListRef> $lists
     */
    private static function page(array $lists): ListPage
    {
        return new ListPage(2, 'News page', '/news', $lists);
    }

    private static function list(string $title, string $label, string $table): ListRef
    {
        return new ListRef(1, $title, 'flare_x', $label, $table, false);
    }
}
