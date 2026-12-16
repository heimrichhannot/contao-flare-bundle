<?php

declare(strict_types=1);

namespace HeimrichHannot\FlareSandbox\Tests\Sync;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;

/**
 * An in-memory SQLite database with two minimal synced tables and the state table.
 */
final class SyncDatabase
{
    /** In this order: a failure in the second must leave the first unchanged. */
    public const SYNCED_TABLES = ['tl_page', 'tl_news'];

    public static function create(): Connection
    {
        $connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);

        $connection->executeStatement(
            "CREATE TABLE tl_page (id INTEGER PRIMARY KEY, tstamp INTEGER NOT NULL DEFAULT 0, "
            . "title VARCHAR(255) NOT NULL DEFAULT '', alias VARCHAR(255) NOT NULL DEFAULT '', "
            . "dns VARCHAR(255) NOT NULL DEFAULT '')",
        );
        $connection->executeStatement(
            "CREATE TABLE tl_news (id INTEGER PRIMARY KEY, tstamp INTEGER NOT NULL DEFAULT 0, "
            . "pid INTEGER NOT NULL DEFAULT 0, headline VARCHAR(255) NOT NULL DEFAULT '')",
        );
        $connection->executeStatement(
            'CREATE TABLE tl_sandbox_state (id INTEGER PRIMARY KEY AUTOINCREMENT, tstamp INTEGER NOT NULL DEFAULT 0, '
            . 'name VARCHAR(64) NOT NULL, value TEXT DEFAULT NULL)',
        );
        $connection->executeStatement('CREATE UNIQUE INDEX name ON tl_sandbox_state (name)');

        return $connection;
    }
}
