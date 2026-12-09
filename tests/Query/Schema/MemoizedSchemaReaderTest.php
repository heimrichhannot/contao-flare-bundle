<?php

declare(strict_types=1);

namespace HeimrichHannot\FlareBundle\Tests\Query\Schema;

use HeimrichHannot\FlareBundle\Exception\FlareException;
use HeimrichHannot\FlareBundle\Query\Schema\MemoizedSchemaReader;
use HeimrichHannot\FlareBundle\Query\Schema\SchemaReaderInterface;
use HeimrichHannot\FlareBundle\Tests\Fixture\Query\ArraySchemaReader;
use PHPUnit\Framework\TestCase;

final class MemoizedSchemaReaderTest extends TestCase
{
    public function testReadsATableOncePerRequest(): void
    {
        $inner = new ArraySchemaReader(['tl_x' => ['id' => 'int']]);
        $reader = new MemoizedSchemaReader($inner);

        self::assertSame(['id' => 'int'], $reader->columns('tl_x'));
        self::assertSame(['id' => 'int'], $reader->columns('tl_x'));
        self::assertSame(1, $inner->reads);

        $reader->reset();

        self::assertSame(['id' => 'int'], $reader->columns('tl_x'));
        self::assertSame(2, $inner->reads);
    }

    public function testAFailingReadIsAFlareException(): void
    {
        $failure = new \RuntimeException('connection lost');
        $inner = new class ($failure) implements SchemaReaderInterface {
            public int $calls = 0;

            public function __construct(private readonly \Throwable $failure)
            {
            }

            public function columns(string $table): array
            {
                ++$this->calls;

                if ($this->calls === 1) {
                    throw $this->failure;
                }

                return ['id' => 'int'];
            }
        };
        $reader = new MemoizedSchemaReader($inner);

        try {
            $reader->columns('tl_x');
            self::fail('A FlareException was expected.');
        } catch (FlareException $e) {
            self::assertSame($failure, $e->getPrevious());
            self::assertStringContainsString('tl_x', $e->getMessage());
        }

        self::assertSame(['id' => 'int'], $reader->columns('tl_x'));
        self::assertSame(2, $inner->calls);
    }

    public function testAFlareExceptionOfTheInnerReaderPassesThrough(): void
    {
        $failure = new FlareException('no such table');
        $reader = new MemoizedSchemaReader(new class ($failure) implements SchemaReaderInterface {
            public function __construct(private readonly FlareException $failure)
            {
            }

            public function columns(string $table): array
            {
                throw $this->failure;
            }
        });

        try {
            $reader->columns('tl_x');
            self::fail('A FlareException was expected.');
        } catch (FlareException $e) {
            self::assertSame($failure, $e);
        }
    }

    public function testATableWithoutColumnsIsAFlareException(): void
    {
        $inner = new ArraySchemaReader([]);
        $reader = new MemoizedSchemaReader($inner);

        try {
            $reader->columns('tl_x');
            self::fail('A FlareException was expected.');
        } catch (FlareException $e) {
            self::assertStringContainsString('tl_x', $e->getMessage());
        }

        try {
            $reader->columns('tl_x');
            self::fail('A FlareException was expected.');
        } catch (FlareException) {
            self::assertSame(2, $inner->reads);
        }
    }
}
