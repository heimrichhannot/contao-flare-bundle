<?php

declare(strict_types=1);

namespace HeimrichHannot\FlareSandbox\Sync;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;

/**
 * This instance's sync state in `tl_sandbox_state`, one row per name: `fingerprint`, `generation`, `last_error`,
 * `last_warnings` (JSON list) and, on the lead, `followers` (JSON: follower => generation, error, warnings).
 */
final class State
{
    private const TABLE = 'tl_sandbox_state';

    public function __construct(private readonly Connection $connection)
    {
    }

    public function get(string $name): ?string
    {
        $value = $this->connection->fetchOne(sprintf('SELECT value FROM %s WHERE name = ?', self::TABLE), [$name]);

        return false === $value || null === $value ? null : (string) $value;
    }

    public function set(string $name, string $value): void
    {
        $this->ensure($name);
        $this->connection->executeStatement(
            sprintf('UPDATE %s SET value = ?, tstamp = ? WHERE name = ?', self::TABLE),
            [$value, time(), $name],
        );
    }

    /**
     * Adds one to the numeric value (a missing one counts as 0) in one statement and returns the result. Concurrent
     * increments wait for each other (the row is locked until the surrounding transaction ends).
     */
    public function increment(string $name): int
    {
        $this->ensure($name);
        $this->connection->beginTransaction();

        try {
            $this->connection->executeStatement(
                sprintf('UPDATE %s SET value = COALESCE(value, 0) + 1, tstamp = ? WHERE name = ?', self::TABLE),
                [time(), $name],
            );
            $value = (int) $this->get($name);
            $this->connection->commit();
        } catch (\Throwable $e) {
            $this->connection->rollBack();

            throw $e;
        }

        return $value;
    }

    /**
     * Runs the work in a transaction whose first statement locks the row of the name, so works that lock the same
     * name run one after the other, and each one's reads (on MariaDB's REPEATABLE READ: its read view) start after
     * the previous one committed. Call it outside a transaction.
     *
     * @template T
     * @param \Closure(): T $work
     * @return T
     */
    public function exclusively(string $name, \Closure $work): mixed
    {
        // Outside the transaction: a read before the lock would fix an older read view.
        $this->ensure($name);
        $this->connection->beginTransaction();

        try {
            $this->connection->executeStatement(sprintf('UPDATE %s SET tstamp = ? WHERE name = ?', self::TABLE), [
                time(),
                $name,
            ]);
            $result = $work();
            $this->connection->commit();
        } catch (\Throwable $e) {
            $this->connection->rollBack();

            throw $e;
        }

        return $result;
    }

    /** Inserts the row when it is missing; a concurrent insert of the same name is fine. */
    private function ensure(string $name): void
    {
        if (false !== $this->connection->fetchOne(sprintf('SELECT 1 FROM %s WHERE name = ?', self::TABLE), [$name])) {
            return;
        }

        try {
            $this->connection->insert(self::TABLE, ['name' => $name, 'value' => null, 'tstamp' => time()]);
        } catch (UniqueConstraintViolationException) {
        }
    }
}
