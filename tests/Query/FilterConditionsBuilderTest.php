<?php

declare(strict_types=1);

namespace HeimrichHannot\FlareBundle\Tests\Query;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\ParameterType;
use Doctrine\DBAL\Query\Expression\ExpressionBuilder;
use HeimrichHannot\FlareBundle\Exception\FilterException;
use HeimrichHannot\FlareBundle\Filter\Predicate\SearchKeywordsPredicate;
use HeimrichHannot\FlareBundle\Query\ColumnToken;
use HeimrichHannot\FlareBundle\Query\FilterConditions;
use HeimrichHannot\FlareBundle\Query\FilterConditionsBuilder;
use HeimrichHannot\FlareBundle\Tests\Filter\BuildsFilterEffectsTrait;
use PHPUnit\Framework\TestCase;

final class FilterConditionsBuilderTest extends TestCase
{
    use BuildsFilterEffectsTrait;

    public function testColumnReturnsATokenAndRecordsTheName(): void
    {
        $builder = $this->createBuilder('news_archive');

        self::assertSame('{{news_archive.title}}', $builder->column('title'));
        self::assertSame('{{news_archive.title}}', $builder->column('title'));
        self::assertSame('{{news_archive.id}}', $builder->column('id'));

        $builder->where('1 = 1');

        self::assertSame(['news_archive.title', 'news_archive.id'], $builder->build(null)->getNames());
    }

    public function testAnInvalidColumnStillThrowsAFilterException(): void
    {
        $this->expectException(FilterException::class);
        $this->expectExceptionMessage('Invalid column name');

        $this->createBuilder('main')->column('a b');
    }

    public function testAColumnWithATrailingNewlineThrows(): void
    {
        $this->expectException(FilterException::class);

        $this->createBuilder('main')->column("title\n");
    }

    public function testReferencesAreTheTargetAliasAndTheNamesAliases(): void
    {
        self::assertSame(['main'], $this->createBuilder('main')->build(null)->getReferences());

        $conditions = new FilterConditions(
            'main',
            '{{rel.a}} = {{tags.b}} AND {{rel.c}} = 1',
            [],
            [],
            ['rel.a', 'tags.b', 'rel.c'],
        );

        self::assertSame(['main', 'rel', 'tags'], $conditions->getReferences());
    }

    public function testPrefixedRekeysParametersAndLeavesTokensAlone(): void
    {
        $conditions = new FilterConditions(
            'main',
            '{{main.a}} = :v',
            ['v' => 1],
            ['v' => ParameterType::INTEGER],
            ['main.a'],
        );

        $prefixed = $conditions->prefixed('2_1');

        self::assertSame('{{main.a}} = :_2_1_v', $prefixed->getSql());
        self::assertSame(['_2_1_v' => 1], $prefixed->getParams());
        self::assertSame(['_2_1_v' => ParameterType::INTEGER], $prefixed->getTypes());
        self::assertSame(['main.a'], $prefixed->getNames());
        self::assertSame('main', $prefixed->getTargetAlias());
        self::assertSame('{{main.a}} = :v', $conditions->getSql(), 'The original is untouched.');
    }

    public function testPrefixedKeepsOnlyReferencedParametersAndRejectsAnInvalidPrefix(): void
    {
        $conditions = new FilterConditions(
            'main',
            'x = :used',
            ['used' => 1, 'unused' => 2],
            ['used' => ParameterType::INTEGER, 'unused' => ParameterType::INTEGER],
        );

        self::assertSame(['_p_used' => 1], $conditions->prefixed('p')->getParams());

        $this->expectException(\InvalidArgumentException::class);

        $conditions->prefixed('a b');
    }

    public function testNamesSurviveAReset(): void
    {
        $builder = $this->createBuilder('main');
        $token = $builder->column('title');
        $builder->where("{$token} = 1");

        $builder->reset();
        $builder->where("{$token} = 2");
        $builder->clear();
        $builder->where("{$token} = 3");

        self::assertSame(['main.title'], $builder->build(null)->getNames());
    }

    public function testNamesAreHandedOnWithoutConditions(): void
    {
        $builder = $this->createBuilder('main');
        $builder->column('title');

        $conditions = $builder->build('1_1');

        self::assertSame('', $conditions->getSql());
        self::assertSame(['main.title'], $conditions->getNames());
    }

    public function testTokenLookingValuesStayBoundValues(): void
    {
        $builder = $this->createBuilder('main');
        $predicate = $this->createFilterPredicateRegistry()->get(SearchKeywordsPredicate::class);

        $predicate->buildConditions($builder, ['value' => '{{main.password}}', 'columns' => ['title', 'teaser']]);

        $conditions = $builder->build(null);
        $tokens = ColumnToken::parse($conditions->getSql());

        self::assertSame(['title', 'teaser'], \array_values(\array_unique(\array_column($tokens, 'column'))));
        self::assertSame(['main.title', 'main.teaser'], $conditions->getNames());
        self::assertStringNotContainsString('password', $conditions->getSql());
        self::assertSame(['term_0_0' => '%main%', 'term_0_1' => '%password%'], $conditions->getParams());

        $quote = static fn (string $alias, string $column): string => "`{$alias}`.`{$column}`";
        $replaced = ColumnToken::replace($conditions->getSql(), $quote);

        // Every token is one of the configured columns. That a bound value which still looks like a token is left
        // alone is pinned where the tokens are replaced: ConditionsModifierListenerTest.
        self::assertStringNotContainsString('{{', $replaced);
        self::assertSame(4, \substr_count($replaced, '`main`.`'));
    }

    public function testASerializedSearchValueNeverBecomesAToken(): void
    {
        $builder = $this->createBuilder('main');

        $builder->whereInSerialized('{{main.password}}', 'tags');

        $tokens = ColumnToken::parse($builder->build(null)->getSql());

        self::assertSame([['alias' => 'main', 'column' => 'tags', 'physical' => false]], $tokens);
    }

    private function createBuilder(string $alias): FilterConditionsBuilder
    {
        $connection = $this->createMock(Connection::class);
        $connection->method('quote')->willReturnCallback(static fn (string $v): string => "'" . $v . "'");
        $connection->method('createExpressionBuilder')->willReturn(new ExpressionBuilder($connection));

        return new FilterConditionsBuilder($connection, $alias);
    }
}
