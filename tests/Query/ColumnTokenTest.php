<?php

declare(strict_types=1);

namespace HeimrichHannot\FlareBundle\Tests\Query;

use HeimrichHannot\FlareBundle\Query\ColumnToken;
use PHPUnit\Framework\TestCase;

final class ColumnTokenTest extends TestCase
{
    public function testNameAndPhysicalTokens(): void
    {
        self::assertSame('{{main.title}}', ColumnToken::name('main', 'title'));
        self::assertSame('{{=main.title}}', ColumnToken::physical('main', 'title'));
    }

    public function testParseAndAliases(): void
    {
        $sql = '{{main.a}} = {{=arch.b}} OR {{main.c}} > 1';

        self::assertSame([
            ['alias' => 'main', 'column' => 'a', 'physical' => false],
            ['alias' => 'arch', 'column' => 'b', 'physical' => true],
            ['alias' => 'main', 'column' => 'c', 'physical' => false],
        ], ColumnToken::parse($sql));
        self::assertSame(['main', 'arch'], ColumnToken::aliases($sql));
    }

    public function testReplaceTouchesTokensOnly(): void
    {
        $sql = '{single} {{ main.a }} {{main.a :p {{main';

        self::assertSame($sql, ColumnToken::replace($sql, static fn (): string => 'X'));
        self::assertSame([], ColumnToken::parse($sql));
        self::assertSame([], ColumnToken::aliases($sql));

        self::assertSame(
            'a.`x` = :p AND `b`.`y` {single}',
            ColumnToken::replace(
                '{{=a.x}} = :p AND {{b.y}} {single}',
                static fn (string $alias, string $column, bool $physical): string => $physical
                    ? "{$alias}.`{$column}`"
                    : "`{$alias}`.`{$column}`",
            ),
        );

        // One pass: what the closure returns is not scanned again.
        self::assertSame('{{main.b}}', ColumnToken::replace('{{main.a}}', static fn (): string => '{{main.b}}'));
    }
}
