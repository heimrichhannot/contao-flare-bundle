<?php

declare(strict_types=1);

namespace HeimrichHannot\FlareBundle\Tests\Fixture\Query;

use HeimrichHannot\FlareBundle\Query\Schema\SchemaReaderInterface;

/**
 * A schema reader answering from an array and counting its reads. An unknown table has no columns.
 */
final class ArraySchemaReader implements SchemaReaderInterface
{
    public int $reads = 0;

    /**
     * @param array<string, array<string, string>> $tables table => (column => raw type)
     */
    public function __construct(private readonly array $tables)
    {
    }

    public function columns(string $table): array
    {
        ++$this->reads;

        return $this->tables[$table] ?? [];
    }
}
