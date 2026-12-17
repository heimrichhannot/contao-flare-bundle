<?php

declare(strict_types=1);

namespace HeimrichHannot\FlareSandbox\Navigation;

use Doctrine\DBAL\Connection;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Finds the pages that show a FLARE list view: published regular pages (on a published root) with a published
 * article holding a visible `flare_listview` element, directly or nested in visible elements. Reads the four tables
 * once each and applies Contao's publication rules in PHP, so 4.13's `'1'`/`''` and 5.x's `1`/`0` flags both count.
 */
final class ListPageFinder
{
    private const LIST_VIEW = 'flare_listview';

    public function __construct(
        private readonly Connection $connection,
        private readonly PagePaths $paths,
        private readonly TranslatorInterface $translator,
    ) {
    }

    /**
     * @return list<ListPage> in page tree order (roots by sorting, depth-first)
     */
    public function find(?int $now = null): array
    {
        $now ??= time();

        $pages = $this->children('tl_page');
        $articles = $this->children('tl_article');
        $elements = $this->elementChildren();
        $lists = $this->lists();

        $found = [];
        $visited = [];

        $walkPages = function (int $pid, bool $rootLive) use (
            &$walkPages, &$found, &$visited, $pages, $articles, $elements, $lists, $now,
        ): void {
            foreach ($pages[$pid] ?? [] as $page) {
                $id = (int) $page['id'];

                if (isset($visited[$id])) {
                    continue;
                }

                $visited[$id] = true;
                $live = 0 === $pid ? $this->isLive($page, $now) : $rootLive;

                if ($live && 'regular' === $page['type'] && $this->isLive($page, $now)) {
                    $refs = [];

                    foreach ($articles[$id] ?? [] as $article) {
                        if ($this->isLive($article, $now)) {
                            $this->collect($elements, 'tl_article', (int) $article['id'], $lists, $now, $refs, []);
                        }
                    }

                    $path = [] === $refs ? null : $this->paths->path($id);

                    if (null !== $path) {
                        $found[] = new ListPage($id, (string) $page['title'], $path, $refs);
                    }
                }

                $walkPages($id, $live);
            }
        };

        $walkPages(0, false);

        return $found;
    }

    /**
     * Collects the lists of the visible list view elements under a parent, depth-first by sorting.
     *
     * @param array<string, list<array<string, mixed>>> $elements children keyed by "ptable:pid"
     * @param array<int, ListRef>                       $lists
     * @param list<ListRef>                             $refs
     * @param array<int, true>                          $ancestors element ids on the current path (loop guard)
     */
    private function collect(
        array $elements,
        string $ptable,
        int $pid,
        array $lists,
        int $now,
        array &$refs,
        array $ancestors,
    ): void {
        foreach ($elements[$ptable . ':' . $pid] ?? [] as $element) {
            $id = (int) $element['id'];

            if (isset($ancestors[$id]) || $this->isSet($element['invisible'] ?? '') || !$this->inTime($element, $now)) {
                continue;
            }

            if (self::LIST_VIEW === $element['type']) {
                $refs[] = $lists[(int) $element['flare_listId']] ?? ListRef::missing();
            }

            $this->collect($elements, 'tl_content', $id, $lists, $now, $refs, $ancestors + [$id => true]);
        }
    }

    /**
     * @return array<int, list<array<string, mixed>>> rows keyed by pid, each sorted by sorting, then id
     */
    private function children(string $table): array
    {
        $children = [];

        foreach ($this->sorted($table) as $row) {
            $children[(int) $row['pid']][] = $row;
        }

        return $children;
    }

    /**
     * @return array<string, list<array<string, mixed>>> elements keyed by "tl_article:pid" or "tl_content:pid"
     */
    private function elementChildren(): array
    {
        $children = [];

        foreach ($this->sorted('tl_content') as $row) {
            $ptable = '' === (string) $row['ptable'] ? 'tl_article' : (string) $row['ptable'];
            $children[$ptable . ':' . (int) $row['pid']][] = $row;
        }

        return $children;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function sorted(string $table): array
    {
        $rows = $this->connection->fetchAllAssociative('SELECT * FROM ' . $table);

        usort(
            $rows,
            static fn (array $a, array $b): int => [(int) $a['sorting'], (int) $a['id']]
                <=> [(int) $b['sorting'], (int) $b['id']],
        );

        return $rows;
    }

    /**
     * @return array<int, ListRef>
     */
    private function lists(): array
    {
        $lists = [];

        foreach ($this->connection->fetchAllAssociative('SELECT * FROM tl_flare_list') as $row) {
            $type = (string) $row['type'];
            $lists[(int) $row['id']] = new ListRef(
                (int) $row['id'],
                (string) $row['title'],
                $type,
                $this->translator->trans($type, [], 'flare_list_driver', 'en'),
                (string) $row['dc'],
                false,
            );
        }

        return $lists;
    }

    /**
     * @param array<string, mixed> $row a page or article
     */
    private function isLive(array $row, int $now): bool
    {
        return $this->isSet($row['published'] ?? '') && $this->inTime($row, $now);
    }

    /**
     * @param array<string, mixed> $row
     */
    private function inTime(array $row, int $now): bool
    {
        $start = (string) ($row['start'] ?? '');
        $stop = (string) ($row['stop'] ?? '');

        return ('' === $start || (int) $start <= $now) && ('' === $stop || (int) $stop > $now);
    }

    private function isSet(mixed $flag): bool
    {
        return '1' === (string) $flag;
    }
}
