<?php

declare(strict_types=1);

namespace HeimrichHannot\FlareBundle\Tests\Fixture\Query;

use Psr\Log\AbstractLogger;

/**
 * The logger of DBAL's logging middleware ({@see \Doctrine\DBAL\Logging\Middleware}): records every statement the
 * connection executes, once, with its parameters. The middleware logs a query without parameters with the context
 * key `sql`, a prepared statement with `sql`, `params` and `types`; messages without `sql` (connecting,
 * disconnecting, transactions) are not statements.
 */
final class StatementLog extends AbstractLogger
{
    /** @var list<array{sql: string, params: array<array-key, mixed>}> */
    private array $statements = [];

    public function log($level, string|\Stringable $message, array $context = []): void
    {
        if (!isset($context['sql'])) {
            return;
        }

        $this->statements[] = [
            'sql' => (string) $context['sql'],
            'params' => \is_array($context['params'] ?? null) ? $context['params'] : [],
        ];
    }

    /**
     * @return list<array{sql: string, params: array<array-key, mixed>}> The executed statements in their order.
     */
    public function statements(): array
    {
        return $this->statements;
    }

    /**
     * The number of executed `SELECT` and `PRAGMA` statements; with $naming, only of those whose SQL contains it.
     */
    public function count(?string $naming = null): int
    {
        $count = 0;

        foreach ($this->statements as $statement)
        {
            $sql = \ltrim($statement['sql']);

            if (!\preg_match('/^(?:SELECT|PRAGMA)\b/i', $sql)) {
                continue;
            }

            if ($naming === null || \str_contains($sql, $naming)) {
                ++$count;
            }
        }

        return $count;
    }

    public function reset(): void
    {
        $this->statements = [];
    }
}
