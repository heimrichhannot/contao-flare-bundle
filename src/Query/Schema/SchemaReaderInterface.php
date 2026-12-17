<?php

declare(strict_types=1);

namespace HeimrichHannot\FlareBundle\Query\Schema;

use HeimrichHannot\FlareBundle\Exception\FlareException;

/**
 * The port through which the query side reads a table's columns from the database schema.
 *
 * The service behind it is the {@see MemoizedSchemaReader}: it reads each table once per request, and a table that
 * cannot be read or has no columns is a {@see FlareException}. Only a raw reader behind it (the
 * {@see ConnectionSchemaReader}, a test's fake) may let any exception of its read escape or return no columns.
 */
interface SchemaReaderInterface
{
    /**
     * @return array<string, string> column name => raw type, in the table's order
     *
     * @throws FlareException if the table cannot be read or has no columns
     * @throws \Exception from a raw reader only, see above
     */
    public function columns(string $table): array;
}
