<?php

declare(strict_types=1);

namespace HeimrichHannot\FlareSandbox\Tests\Navigation;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;

/**
 * An in-memory SQLite database with the four tables the list page finder reads, reduced to the columns it uses. Flags
 * and time bounds are untyped, so a test can store them 4.13-style (`'1'`/`''`) or 5.x-style (`1`/`0`).
 */
final class NavigationDatabase
{
    public static function create(): Connection
    {
        $connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);

        $connection->executeStatement(
            "CREATE TABLE tl_page (id INTEGER PRIMARY KEY, pid INTEGER NOT NULL DEFAULT 0, sorting INTEGER NOT NULL "
            . "DEFAULT 0, type VARCHAR(64) NOT NULL DEFAULT 'regular', title VARCHAR(255) NOT NULL DEFAULT '', "
            . "published DEFAULT '', start DEFAULT '', stop DEFAULT '')",
        );
        $connection->executeStatement(
            'CREATE TABLE tl_article (id INTEGER PRIMARY KEY, pid INTEGER NOT NULL DEFAULT 0, sorting INTEGER NOT NULL '
            . "DEFAULT 0, published DEFAULT '', start DEFAULT '', stop DEFAULT '')",
        );
        $connection->executeStatement(
            'CREATE TABLE tl_content (id INTEGER PRIMARY KEY, pid INTEGER NOT NULL DEFAULT 0, ptable VARCHAR(64) NOT '
            . "NULL DEFAULT '', sorting INTEGER NOT NULL DEFAULT 0, type VARCHAR(64) NOT NULL DEFAULT '', "
            . "invisible DEFAULT '', start DEFAULT '', stop DEFAULT '', flare_listId INTEGER NOT NULL DEFAULT 0)",
        );
        $connection->executeStatement(
            "CREATE TABLE tl_flare_list (id INTEGER PRIMARY KEY, title VARCHAR(255) NOT NULL DEFAULT '', "
            . "type VARCHAR(64) NOT NULL DEFAULT '', dc VARCHAR(64) NOT NULL DEFAULT '')",
        );

        return $connection;
    }

    /**
     * The common fixture: root page 1, regular page 2 "News" under it, article 10 on page 2, list view element 100 in
     * it showing list 1 "News" (`flare_news`, `tl_news`). Everything published.
     */
    public static function withNewsPage(): Connection
    {
        $connection = self::create();
        $connection->insert('tl_page', ['id' => 1, 'type' => 'root', 'title' => 'Root', 'published' => '1']);
        $connection->insert('tl_page', ['id' => 2, 'pid' => 1, 'title' => 'News', 'published' => '1']);
        $connection->insert('tl_article', ['id' => 10, 'pid' => 2, 'published' => '1']);
        $connection->insert('tl_content', [
            'id' => 100, 'pid' => 10, 'ptable' => 'tl_article', 'type' => 'flare_listview', 'flare_listId' => 1,
        ]);
        $connection->insert('tl_flare_list', ['id' => 1, 'title' => 'News', 'type' => 'flare_news', 'dc' => 'tl_news']);

        return $connection;
    }
}
