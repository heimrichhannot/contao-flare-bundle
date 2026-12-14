<?php

declare(strict_types=1);

namespace HeimrichHannot\FlareBundle\Tests\Query;

use HeimrichHannot\FlareBundle\Exception\QueryCompileError;
use HeimrichHannot\FlareBundle\Query\Catalog\TableCatalog;
use HeimrichHannot\FlareBundle\Query\Catalog\TableCatalogBuilder;
use HeimrichHannot\FlareBundle\Query\ListQueryBuilder;
use PHPUnit\Framework\TestCase;

final class ListQueryBuilderTest extends TestCase
{
    /**
     * `a` (join, parameter `lang`) and `Title` (definition, parameter `p`) are the driver's; `b` (join, parameter
     * `x`) and `sub` (definition, parameter `q`) are an integration's.
     */
    private static function catalog(): TableCatalog
    {
        $builder = new TableCatalogBuilder('tl_test');
        $builder->join('a', 'tl_a')->on('{{=a.id}} = {{=main.pid}} AND {{=a.lang}} = :lang')->parameters('lang');
        $builder->define('main', 'Title')->expression('CONCAT({{=main.title}}, :p)')->parameters('p');

        $event = $builder->forEvent();
        $event->join('b', 'tl_b')->on('{{=b.id}} = {{=main.pid}} AND {{=b.x}} = :x')->parameters('x');
        $event->define('main', 'sub')->expression('CONCAT({{=main.sub}}, :q)')->parameters('q');

        return $builder->build();
    }

    public function testCollectsBaseConditionsInCallOrder(): void
    {
        $builder = new ListQueryBuilder(self::catalog());
        $first = \sprintf('%s = :id', $builder->physical('main', 'id'));
        $second = \sprintf('%s > 0', $builder->physical('main', 'pid'));

        $builder->where($first, ['id' => 5], ['id' => 'integer'])->where($second);

        self::assertSame(
            [
                ['sql' => '{{=main.id}} = :id', 'parameters' => ['id' => 5], 'types' => ['id' => 'integer']],
                ['sql' => '{{=main.pid}} > 0', 'parameters' => [], 'types' => []],
            ],
            $builder->build()->conditions,
        );
    }

    public function testFillsADeclaredJoinParameter(): void
    {
        $builder = new ListQueryBuilder(self::catalog());

        $builder->joinParameter('a', 'lang', 'de', 'string');
        $blocks = $builder->build();

        self::assertTrue($blocks->hasJoinParameter('a', 'lang'));
        self::assertSame(['de', 'string'], $blocks->joinParameter('a', 'lang'));
        self::assertFalse($blocks->hasJoinParameter('b', 'x'));
    }

    public function testFillsADeclaredColumnParameter(): void
    {
        $builder = new ListQueryBuilder(self::catalog());

        $builder->columnParameter('main', 'Title', 'p', '!', 'string');
        $blocks = $builder->build();

        self::assertTrue($blocks->hasColumnParameter('main', 'Title', 'p'));
        self::assertSame(['!', 'string'], $blocks->columnParameter('main', 'Title', 'p'));
        self::assertFalse($blocks->hasColumnParameter('main', 'sub', 'q'));
    }

    public function testAColumnParameterIsStoredUnderTheDeclaredSpelling(): void
    {
        $builder = new ListQueryBuilder(self::catalog());

        $builder->columnParameter('main', 'TITLE', 'p', '!');
        $blocks = $builder->build();

        self::assertTrue($blocks->hasColumnParameter('main', 'Title', 'p'));
        self::assertSame(['!', null], $blocks->columnParameter('main', 'Title', 'p'));
    }

    public function testTheEventsBuilderSharesTheCollection(): void
    {
        $builder = new ListQueryBuilder(self::catalog());

        $builder->forEvent()->joinParameter('b', 'x', 1);
        $builder->forEvent()->columnParameter('main', 'sub', 'q', 2);
        $blocks = $builder->build();

        self::assertSame([1, null], $blocks->joinParameter('b', 'x'));
        self::assertSame([2, null], $blocks->columnParameter('main', 'sub', 'q'));
    }

    public function testNullIsAValue(): void
    {
        $builder = new ListQueryBuilder(self::catalog());

        $builder->joinParameter('a', 'lang', null);
        $blocks = $builder->build();

        self::assertTrue($blocks->hasJoinParameter('a', 'lang'));
        self::assertSame([null, null], $blocks->joinParameter('a', 'lang'));
    }

    public function testAnUndeclaredParameterIsAnError(): void
    {
        $builder = new ListQueryBuilder(self::catalog());

        $this->expectException(QueryCompileError::class);
        $this->expectExceptionMessage('"nope"');

        $builder->joinParameter('a', 'nope', 1);
    }

    public function testAnUndeclaredColumnParameterIsAnError(): void
    {
        $builder = new ListQueryBuilder(self::catalog());

        $this->expectException(QueryCompileError::class);
        $this->expectExceptionMessage('"nope"');

        $builder->columnParameter('main', 'Title', 'nope', 1);
    }

    public function testMainHasNoJoinParameters(): void
    {
        $builder = new ListQueryBuilder(self::catalog());

        foreach ([$builder, $builder->forEvent()] as $either) {
            try {
                $either->joinParameter('main', 'lang', 1);
                self::fail('main is not a join.');
            } catch (QueryCompileError $error) {
                self::assertSame('The alias "main" is not a join; it has no parameter "lang".', $error->getMessage());
            }
        }
    }

    public function testOnlyTheDriverAddsBaseConditions(): void
    {
        $builder = new ListQueryBuilder(self::catalog());
        $event = $builder->forEvent();
        \assert($event instanceof ListQueryBuilder);

        try {
            $event->where('1 = 1');
            self::fail('The event\'s builder must not take base conditions.');
        } catch (QueryCompileError) {
            self::assertSame([], $builder->build()->conditions);
        }
    }

    public function testAnUnknownAliasOrDefinitionIsAnError(): void
    {
        $builder = new ListQueryBuilder(self::catalog());

        foreach ([
            static fn () => $builder->joinParameter('zzz', 'lang', 1),
            static fn () => $builder->columnParameter('zzz', 'Title', 'p', 1),
            static fn () => $builder->columnParameter('main', 'missing', 'p', 1),
        ] as $call) {
            try {
                $call();
                self::fail('An unknown alias or definition must throw.');
            } catch (QueryCompileError) {
                self::assertTrue(true);
            }
        }
    }

    public function testASecondValueIsAnError(): void
    {
        $builder = new ListQueryBuilder(self::catalog());
        $builder->joinParameter('a', 'lang', 'de');

        $this->expectException(QueryCompileError::class);

        $builder->joinParameter('a', 'lang', 'de');
    }

    public function testASecondColumnValueIsAnError(): void
    {
        $builder = new ListQueryBuilder(self::catalog());
        $builder->columnParameter('main', 'Title', 'p', 'x');

        $this->expectException(QueryCompileError::class);

        $builder->columnParameter('main', 'title', 'p', 'y');
    }

    public function testTheDriverCannotFillAnIntegrationsParameter(): void
    {
        $builder = new ListQueryBuilder(self::catalog());

        foreach ([
            static fn () => $builder->joinParameter('b', 'x', 1),
            static fn () => $builder->columnParameter('main', 'sub', 'q', 1),
        ] as $call) {
            try {
                $call();
                self::fail('The driver must not fill an integration\'s parameter.');
            } catch (QueryCompileError) {
                self::assertTrue(true);
            }
        }
    }

    public function testAnIntegrationCannotFillTheDriversParameter(): void
    {
        $builder = (new ListQueryBuilder(self::catalog()))->forEvent();

        foreach ([
            static fn () => $builder->joinParameter('a', 'lang', 1),
            static fn () => $builder->columnParameter('main', 'Title', 'p', 1),
        ] as $call) {
            try {
                $call();
                self::fail('An integration must not fill the driver\'s parameter.');
            } catch (QueryCompileError) {
                self::assertTrue(true);
            }
        }
    }

    public function testReadingAMissingParameterIsAnError(): void
    {
        $blocks = (new ListQueryBuilder(self::catalog()))->build();

        foreach ([
            static fn () => $blocks->joinParameter('a', 'lang'),
            static fn () => $blocks->columnParameter('main', 'Title', 'p'),
        ] as $call) {
            try {
                $call();
                self::fail('Reading a parameter without a value must throw.');
            } catch (QueryCompileError) {
                self::assertTrue(true);
            }
        }
    }

    public function testPhysicalWritesATokenForAKnownAlias(): void
    {
        $builder = new ListQueryBuilder(self::catalog());

        self::assertSame('{{=a.id}}', $builder->physical('a', 'id'));

        foreach ([
            static fn () => $builder->physical('zzz', 'id'),
            static fn () => $builder->physical('a', 'bad-column'),
            static fn () => $builder->physical('a', "id\n"),
        ] as $call) {
            try {
                $call();
                self::fail('An unknown alias or an invalid column must throw.');
            } catch (QueryCompileError) {
                self::assertTrue(true);
            }
        }
    }
}
