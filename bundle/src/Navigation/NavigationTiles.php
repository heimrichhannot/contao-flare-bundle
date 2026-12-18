<?php

declare(strict_types=1);

namespace HeimrichHannot\FlareSandbox\Navigation;

/**
 * The list pages as tiles for the Sandbox navigation element: an icon by the lists' tables (one shared icon, else
 * `layers`), the multi-list gradient for pages with more than one list, and each list with the label rule applied.
 */
final class NavigationTiles
{
    public const TABLE_ICONS = [
        'tl_news' => 'newspaper',
        'tl_calendar_events' => 'calendar',
        'tl_member' => 'users',
        'tl_faq' => 'message-circle',
        'tl_page' => 'network',
        'tl_files' => 'folder',
        'tl_sandbox_job' => 'briefcase',
    ];

    public const FALLBACK_ICON = 'list';
    public const MIXED_ICON = 'layers';

    /**
     * @param list<ListPage> $pages
     *
     * @return list<array{title: string, path: string, icon: string, multi: bool, count: int,
     *     lists: list<array{title: string, typeLabel: string, showLabel: bool, missing: bool}>}>
     */
    public static function of(array $pages): array
    {
        return array_map(
            static fn (ListPage $page): array => [
                'title' => $page->title,
                'path' => $page->path,
                'icon' => self::icon($page->lists),
                'multi' => count($page->lists) > 1,
                'count' => count($page->lists),
                'lists' => array_map(
                    static fn (ListRef $list): array => [
                        'title' => $list->title,
                        'typeLabel' => $list->typeLabel,
                        'showLabel' => $list->showsTypeLabel(),
                        'missing' => $list->missing,
                    ],
                    $page->lists,
                ),
            ],
            $pages,
        );
    }

    /**
     * @param list<ListRef> $lists
     */
    private static function icon(array $lists): string
    {
        $icons = array_unique(array_map(
            static fn (ListRef $list): string => self::TABLE_ICONS[$list->table] ?? self::FALLBACK_ICON,
            $lists,
        ));

        return match (count($icons)) {
            0 => self::FALLBACK_ICON,
            1 => reset($icons),
            default => self::MIXED_ICON,
        };
    }
}
