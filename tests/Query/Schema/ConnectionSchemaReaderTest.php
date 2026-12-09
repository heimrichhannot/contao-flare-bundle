<?php

declare(strict_types=1);

namespace HeimrichHannot\FlareBundle\Tests\Query\Schema;

use Doctrine\DBAL\Connection;
use HeimrichHannot\FlareBundle\Exception\FlareException;
use HeimrichHannot\FlareBundle\Query\Schema\ConnectionSchemaReader;
use PHPUnit\Framework\TestCase;

final class ConnectionSchemaReaderTest extends TestCase
{
    public function testReadsNamesAndRawTypesInTableOrder(): void
    {
        $connection = $this->createMock(Connection::class);
        $connection->method('quoteIdentifier')->willReturnCallback(static fn (string $id): string => "`{$id}`");
        $connection->expects(self::once())
            ->method('fetchAllAssociative')
            ->with(self::identicalTo('SHOW COLUMNS FROM `tl_x`'))
            ->willReturn([
                ['Field' => 'id', 'Type' => 'int(10) unsigned', 'Null' => 'NO'],
                ['Field' => 'state', 'Type' => "enum('a','b')", 'Null' => 'YES'],
                ['Field' => 'shape', 'Type' => 'geometry', 'Null' => 'YES'],
            ]);

        $columns = (new ConnectionSchemaReader($connection))->columns('tl_x');

        self::assertSame(['id', 'state', 'shape'], \array_keys($columns));
        self::assertSame(
            ['id' => 'int(10) unsigned', 'state' => "enum('a','b')", 'shape' => 'geometry'],
            $columns,
        );
    }

    public function testInvalidTableNameIsRejected(): void
    {
        $connection = $this->createMock(Connection::class);
        $connection->expects(self::never())->method('fetchAllAssociative');
        $connection->expects(self::never())->method('executeQuery');

        $this->expectException(FlareException::class);
        $this->expectExceptionMessage('tl_x; DROP');

        (new ConnectionSchemaReader($connection))->columns('tl_x; DROP');
    }
}
