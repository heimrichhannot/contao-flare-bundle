<?php

declare(strict_types=1);

namespace HeimrichHannot\FlareBundle\Query\Schema;

use HeimrichHannot\FlareBundle\Exception\FlareException;
use Symfony\Contracts\Service\ResetInterface;

/**
 * Reads each table once per request and owns the failure semantics of the port: any failure of the inner reader,
 * and a table without columns, is a {@see FlareException}. Neither is memoized.
 *
 * @internal The service behind {@see SchemaReaderInterface}; inject the interface.
 */
final class MemoizedSchemaReader implements SchemaReaderInterface, ResetInterface
{
    /** @var array<string, array<string, string>> */
    private array $columns = [];

    public function __construct(private readonly SchemaReaderInterface $inner)
    {
    }

    public function columns(string $table): array
    {
        if (isset($this->columns[$table])) {
            return $this->columns[$table];
        }

        try {
            $columns = $this->inner->columns($table);
        } catch (FlareException $e) {
            throw $e;
        } catch (\Exception $e) {
            throw new FlareException("Cannot read the columns of table '{$table}'.", previous: $e);
        }

        if ($columns === []) {
            throw new FlareException("Table '{$table}' has no columns.");
        }

        return $this->columns[$table] = $columns;
    }

    public function reset(): void
    {
        $this->columns = [];
    }
}
