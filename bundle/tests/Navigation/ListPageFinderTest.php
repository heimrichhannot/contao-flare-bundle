<?php

declare(strict_types=1);

namespace HeimrichHannot\FlareSandbox\Tests\Navigation;

use Doctrine\DBAL\Connection;
use HeimrichHannot\FlareSandbox\Navigation\ListPage;
use HeimrichHannot\FlareSandbox\Navigation\ListPageFinder;
use HeimrichHannot\FlareSandbox\Navigation\ListRef;
use HeimrichHannot\FlareSandbox\Navigation\PagePaths;
use PHPUnit\Framework\TestCase;
use Symfony\Contracts\Translation\TranslatorInterface;

final class ListPageFinderTest extends TestCase
{
    private const NOW = 1_000_000;

    public function testAPublishedListViewMakesAListPage(): void
    {
        self::assertEquals(
            [new ListPage(2, 'News', '/p2', [new ListRef(1, 'News', 'flare_news', 'News', 'tl_news', false)])],
            $this->find(NavigationDatabase::withNewsPage()),
        );
    }

    /**
     * @dataProvider provideUnpublished
     */
    public function testUnpublishedOrOutOfTimeIsLeftOut(string $table, int $id, string $column, string $value): void
    {
        $connection = NavigationDatabase::withNewsPage();
        $connection->update($table, [$column => $value], ['id' => $id]);

        self::assertSame([], $this->find($connection));
    }

    /**
     * @return iterable<string, array{string, int, string, string}>
     */
    public static function provideUnpublished(): iterable
    {
        yield 'page unpublished' => ['tl_page', 2, 'published', ''];
        yield 'article unpublished' => ['tl_article', 10, 'published', ''];
        yield 'element invisible' => ['tl_content', 100, 'invisible', '1'];
        yield 'page not started' => ['tl_page', 2, 'start', '2000000'];
        yield 'article stopped' => ['tl_article', 10, 'stop', '999999'];
        yield 'element not started' => ['tl_content', 100, 'start', '2000000'];
        yield 'root unpublished' => ['tl_page', 1, 'published', ''];
    }

    public function testFiveStyleFlagsCount(): void
    {
        $connection = NavigationDatabase::withNewsPage();
        $connection->update('tl_page', ['published' => 1], ['id' => 2]);
        $connection->update('tl_article', ['published' => 1], ['id' => 10]);
        $connection->update('tl_content', ['invisible' => 0], ['id' => 100]);

        self::assertCount(1, $this->find($connection));
    }

    public function testAnEmptyPtableMeansTheArticle(): void
    {
        $connection = NavigationDatabase::withNewsPage();
        $connection->update('tl_content', ['ptable' => ''], ['id' => 100]);
        self::assertCount(1, $this->find($connection));

        $connection->update('tl_content', ['ptable' => 'tl_news'], ['id' => 100]);
        self::assertSame([], $this->find($connection));
    }

    public function testNestedElementsCountWhenEveryAncestorIsPublished(): void
    {
        $connection = NavigationDatabase::withNewsPage();
        $connection->update('tl_content', ['type' => 'element_group', 'flare_listId' => 0], ['id' => 100]);
        $connection->insert('tl_content', [
            'id' => 101, 'pid' => 100, 'ptable' => 'tl_content', 'type' => 'flare_listview', 'flare_listId' => 1,
        ]);
        self::assertCount(1, $this->find($connection));

        $connection->update('tl_content', ['invisible' => '1'], ['id' => 100]);
        self::assertSame([], $this->find($connection));
    }

    public function testAParentLoopIsIgnored(): void
    {
        $connection = NavigationDatabase::withNewsPage();
        $connection->delete('tl_content', ['id' => 100]);
        $connection->insert('tl_content', [
            'id' => 101, 'pid' => 102, 'ptable' => 'tl_content', 'type' => 'flare_listview', 'flare_listId' => 1,
        ]);
        $connection->insert('tl_content', [
            'id' => 102, 'pid' => 101, 'ptable' => 'tl_content', 'type' => 'flare_listview', 'flare_listId' => 1,
        ]);

        self::assertSame([], $this->find($connection));
    }

    public function testOnlyRegularPagesCount(): void
    {
        $connection = NavigationDatabase::withNewsPage();
        $connection->update('tl_page', ['type' => 'error_404'], ['id' => 2]);

        self::assertSame([], $this->find($connection));
    }

    public function testAMissingListIsKeptAndMarked(): void
    {
        $connection = NavigationDatabase::withNewsPage();
        $connection->update('tl_content', ['flare_listId' => 99], ['id' => 100]);

        $pages = $this->find($connection);

        self::assertCount(1, $pages);
        self::assertEquals([ListRef::missing()], $pages[0]->lists);
    }

    public function testPagesFollowTheTreeAndListsTheElementOrder(): void
    {
        $connection = NavigationDatabase::withNewsPage();
        $connection->update('tl_page', ['sorting' => 128], ['id' => 1]);
        $connection->update('tl_article', ['sorting' => 128], ['id' => 10]);
        $connection->insert('tl_flare_list', [
            'id' => 2, 'title' => 'Events', 'type' => 'flare_events', 'dc' => 'tl_calendar_events',
        ]);

        // Root 5 sorts before root 1; page 6 under it, page 3 under page 2.
        $connection->insert('tl_page', ['id' => 5, 'type' => 'root', 'sorting' => 64, 'published' => '1']);
        $connection->insert('tl_page', ['id' => 6, 'pid' => 5, 'title' => 'Six', 'published' => '1']);
        $connection->insert('tl_page', ['id' => 3, 'pid' => 2, 'title' => 'Three', 'published' => '1']);
        $connection->insert('tl_article', ['id' => 60, 'pid' => 6, 'published' => '1']);
        $connection->insert('tl_article', ['id' => 30, 'pid' => 3, 'published' => '1']);
        $this->insertListView($connection, 600, 60, 'tl_article', 0, 1);
        $this->insertListView($connection, 300, 30, 'tl_article', 0, 1);

        // On page 2: article 11 (sorting 64) with list 2; article 10 (sorting 128) with a group at 64 holding list 1
        // (element 100 moves into it), then list 2 at 128.
        $connection->insert('tl_article', ['id' => 11, 'pid' => 2, 'sorting' => 64, 'published' => '1']);
        $this->insertListView($connection, 110, 11, 'tl_article', 0, 2);
        $connection->insert('tl_content', [
            'id' => 200, 'pid' => 10, 'ptable' => 'tl_article', 'sorting' => 64, 'type' => 'element_group',
        ]);
        $connection->update('tl_content', ['pid' => 200, 'ptable' => 'tl_content'], ['id' => 100]);
        $this->insertListView($connection, 201, 10, 'tl_article', 128, 2);

        $pages = $this->find($connection);

        self::assertSame([6, 2, 3], array_map(static fn (ListPage $page): int => $page->id, $pages));
        self::assertSame([2, 1, 2], array_map(static fn (ListRef $list): ?int => $list->id, $pages[1]->lists));
    }

    public function testAPageWithoutAPathIsLeftOut(): void
    {
        // E.g. a page that requires an item: Contao builds no URL for it without one.
        $paths = new class implements PagePaths {
            public function path(int $pageId): ?string
            {
                return null;
            }
        };

        self::assertSame([], $this->find(NavigationDatabase::withNewsPage(), $paths));
    }

    public function testTheTypeLabelComesFromTheTranslator(): void
    {
        $connection = NavigationDatabase::withNewsPage();
        $connection->update('tl_flare_list', ['type' => 'flare_custom'], ['id' => 1]);

        self::assertSame('flare_custom', $this->find($connection)[0]->lists[0]->typeLabel);
    }

    /**
     * @return list<ListPage>
     */
    private function find(Connection $connection, ?PagePaths $paths = null): array
    {
        $paths ??= new class implements PagePaths {
            public function path(int $pageId): ?string
            {
                return '/p' . $pageId;
            }
        };

        $translator = $this->createMock(TranslatorInterface::class);
        $translator->method('trans')->willReturnCallback(
            static fn (string $id): string => ['flare_news' => 'News', 'flare_events' => 'Events'][$id] ?? $id,
        );

        return (new ListPageFinder($connection, $paths, $translator))->find(self::NOW);
    }

    private function insertListView(
        Connection $connection,
        int $id,
        int $pid,
        string $ptable,
        int $sorting,
        int $list,
    ): void
    {
        $connection->insert('tl_content', [
            'id' => $id, 'pid' => $pid, 'ptable' => $ptable, 'sorting' => $sorting, 'type' => 'flare_listview',
            'flare_listId' => $list,
        ]);
    }
}
