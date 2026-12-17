<?php

declare(strict_types=1);

namespace HeimrichHannot\FlareBundle\Tests\Query\Catalog;

use HeimrichHannot\FlareBundle\Exception\TableCatalogError;
use HeimrichHannot\FlareBundle\Query\Catalog\Declarer;
use HeimrichHannot\FlareBundle\Query\Catalog\TableCatalog;
use HeimrichHannot\FlareBundle\Query\Catalog\TableCatalogBuilder;
use HeimrichHannot\FlareBundle\Query\JoinTypeEnum;
use PHPUnit\Framework\TestCase;

final class TableCatalogBuilderTest extends TestCase
{
    public function testMainIsAlwaysPresent(): void
    {
        $catalog = TableCatalog::ofMain('tl_news');

        self::assertSame(['main'], $catalog->aliases());
        self::assertSame('tl_news', $catalog->table('main'));
        self::assertTrue($catalog->isOuterJoinable('main'));
        self::assertNull($catalog->get('main')->join);
    }

    public function testABuilderWithoutDeclarationsYieldsTheMainCatalog(): void
    {
        $catalog = (new TableCatalogBuilder('tl_news'))->build();

        self::assertSame(['main'], $catalog->aliases());
        self::assertSame('tl_news', $catalog->table('main'));
        self::assertTrue($catalog->isOuterJoinable('main'));
        self::assertNull($catalog->get('main')->join);
    }

    public function testDeclaresAJoinWithItsFlags(): void
    {
        $builder = new TableCatalogBuilder('tl_news');
        $builder->join('arch', 'tl_news_archive')
            ->from('rel')
            ->inner()
            ->on($builder->physical('arch', 'id') . ' = ' . $builder->physical('main', 'pid') . ' AND {{=arch.x}} = :x')
            ->requires('rel')
            ->parameters('x')
            ->hidden()
            ->mandatory();
        $builder->join('rel', 'tl_rel')->on($builder->physical('rel', 'id') . ' = ' . $builder->physical('main', 'id'));

        $alias = $builder->build()->get('arch');

        self::assertSame('tl_news_archive', $alias->table);
        self::assertTrue($alias->hidden);
        self::assertTrue($alias->mandatory);
        self::assertFalse($alias->multiplying);
        self::assertSame(JoinTypeEnum::INNER, $alias->join?->type);
        self::assertSame('rel', $alias->join->from);
        self::assertSame(['rel'], $alias->join->requires);
        self::assertSame(['x'], $alias->join->parameters);
        self::assertSame('{{=arch.id}} = {{=main.pid}} AND {{=arch.x}} = :x', $alias->join->condition);
    }

    public function testFromAndOnOverwrite(): void
    {
        $builder = new TableCatalogBuilder('tl_news');
        $builder->join('a', 'tl_a')->on('{{=a.x}} = {{=main.id}}');
        $builder->join('b', 'tl_b')->on('{{=b.x}} = {{=main.id}}');
        $builder->join('c', 'tl_c')->from('a')->from('b')->on('{{=c.x}} = {{=a.id}}')->on('{{=c.y}} = {{=b.id}}');

        $join = $builder->build()->get('c')->join;

        self::assertSame('b', $join?->from);
        self::assertSame('{{=c.y}} = {{=b.id}}', $join->condition);
    }

    public function testAJoinDefaultsToLeftFromMainOnDemandVisible(): void
    {
        $alias = $this->catalog()->get('archive');

        self::assertSame(JoinTypeEnum::LEFT, $alias->join?->type);
        self::assertSame('main', $alias->join->from);
        self::assertSame([], $alias->join->requires);
        self::assertSame([], $alias->join->parameters);
        self::assertFalse($alias->mandatory);
        self::assertFalse($alias->hidden);
    }

    public function testRepeatedRequiresAndParametersAddAndCollapse(): void
    {
        $builder = new TableCatalogBuilder('tl_news');
        $builder->join('a', 'tl_a')->on($builder->physical('a', 'id') . ' = ' . $builder->physical('main', 'id'));
        $builder->join('b', 'tl_b')->on('{{=b.x}} = :p AND {{=b.y}} = :q')
            ->requires('a')->requires('a')->parameters('p')->parameters('p', 'q');

        $join = $builder->build()->get('b')->join;

        self::assertSame(['a'], $join?->requires);
        self::assertSame(['p', 'q'], $join->parameters);
    }

    public function testDriverAndEventDeclarationsCarryTheirDeclarer(): void
    {
        $builder = new TableCatalogBuilder('tl_news');
        $builder->join('arch', 'tl_arch')->on('{{=arch.id}} = {{=main.pid}}');
        $builder->forEvent()->join('extra', 'tl_extra')->on('{{=extra.id}} = {{=main.id}}');
        $builder->forEvent()->define('main', 'title')->value('x');
        $builder->define('main', 'alias')->value('y');

        $catalog = $builder->build();

        self::assertSame(['main', 'arch', 'extra'], $catalog->aliases());
        self::assertSame(Declarer::Driver, $catalog->get('arch')->declarer);
        self::assertSame(Declarer::Event, $catalog->get('extra')->declarer);
        self::assertSame(Declarer::Event, $catalog->definition('main', 'title')?->declarer);
        self::assertSame(Declarer::Driver, $catalog->definition('main', 'alias')?->declarer);
    }

    public function testEffectiveCardinality(): void
    {
        $catalog = $this->catalog();

        self::assertFalse($catalog->isOuterJoinable('rel'));
        self::assertFalse($catalog->isOuterJoinable('tags'));
        self::assertTrue($catalog->isOuterJoinable('archive'));
        self::assertSame('rel', $catalog->toManyRoot('tags'));
        self::assertSame('rel', $catalog->toManyRoot('rel'));
        self::assertNull($catalog->toManyRoot('archive'));
        self::assertSame(['rel'], $catalog->closure('tags'));
        self::assertSame([], $catalog->closure('rel'));
        self::assertSame([], $catalog->closure('archive'));
    }

    public function testRequiresCountsForTheCardinality(): void
    {
        $builder = new TableCatalogBuilder('tl_news');
        $builder->join('m', 'tl_m')->multiplying()->on('{{=m.pid}} = {{=main.id}}');
        $builder->join('s', 'tl_s')->requires('m')->on('{{=s.id}} = {{=m.sid}}');

        $catalog = $builder->build();

        self::assertFalse($catalog->isOuterJoinable('s'));
        self::assertSame('m', $catalog->toManyRoot('s'));
        self::assertSame(['m'], $catalog->closure('s'));
    }

    public function testDefinitionsAreFoundCaseInsensitively(): void
    {
        $builder = new TableCatalogBuilder('tl_news');
        $builder->define('main', 'Title')->expression('UPPER({{=main.title}})');

        $catalog = $builder->build();
        $definition = $catalog->definition('main', 'title');

        self::assertSame('Title', $definition?->column);
        self::assertSame(['Title'], \array_keys($catalog->definitions('main')));
        self::assertNull($catalog->definition('main', 'other'));
    }

    public function testAFixedValueIsADefinitionWithoutSqlFromTheCaller(): void
    {
        $builder = new TableCatalogBuilder('tl_news');
        $builder->define('main', 'five')->value(5, 'integer');

        $definition = $builder->build()->definition('main', 'five');

        self::assertSame(':v', $definition?->sql);
        self::assertTrue($definition->fixed);
        self::assertSame(5, $definition->value);
        self::assertSame('integer', $definition->type);
        self::assertSame([], $definition->parameters);
        self::assertSame([], $definition->aliases());
    }

    public function testAnExpressionIsNotFixed(): void
    {
        $builder = new TableCatalogBuilder('tl_news');
        $builder->define('main', 'x')->expression('{{=main.a}} + :n')->parameters('n');

        $definition = $builder->build()->definition('main', 'x');

        self::assertFalse($definition?->fixed);
        self::assertNull($definition->value);
        self::assertNull($definition->type);
        self::assertSame(['n'], $definition->parameters);
    }

    public function testADefinitionKnowsTheAliasesItReferences(): void
    {
        $builder = new TableCatalogBuilder('tl_news');
        $builder->join('translation', 'tl_tr')->on('{{=translation.pid}} = {{=main.id}}');
        $builder->define('main', 'title')->expression(
            'IFNULL(' . $builder->physical('translation', 't') . ', ' . $builder->physical('main', 't') . ')',
        );

        self::assertSame(['translation', 'main'], $builder->build()->definition('main', 'title')?->aliases());
    }

    public function testADefinitionMayReferenceTheSameToManyPath(): void
    {
        $builder = new TableCatalogBuilder('tl_news');
        $builder->join('rel', 'tl_rel')->multiplying()->on('{{=rel.pid}} = {{=main.id}}');
        $builder->join('tags', 'tl_tags')->from('rel')->on('{{=tags.id}} = {{=rel.tag}}');
        $builder->define('tags', 'label')->expression('CONCAT({{=rel.a}}, {{=tags.b}}, {{=main.c}})');

        self::assertSame(['rel', 'tags', 'main'], $builder->build()->definition('tags', 'label')?->aliases());
    }

    public function testPhysicalBuildsAToken(): void
    {
        self::assertSame('{{=main.id}}', (new TableCatalogBuilder('tl_news'))->physical('main', 'id'));
    }

    public function testPhysicalWithAnInvalidAliasIsRejected(): void
    {
        $this->expectException(TableCatalogError::class);

        (new TableCatalogBuilder('tl_news'))->physical('a b', 'id');
    }

    public function testPhysicalWithAnInvalidColumnIsRejected(): void
    {
        $this->expectException(TableCatalogError::class);

        (new TableCatalogBuilder('tl_news'))->physical('main', 'i-d');
    }

    public function testPhysicalWithATrailingNewlineIsRejected(): void
    {
        $builder = new TableCatalogBuilder('tl_news');

        foreach ([['main', "id\n"], ["main\n", 'id']] as [$alias, $column]) {
            try {
                $builder->physical($alias, $column);
                self::fail('physical() must reject a name with a trailing newline.');
            } catch (TableCatalogError) {
                self::assertTrue(true);
            }
        }
    }

    public function testAColumnWithATrailingNewlineIsRejected(): void
    {
        $builder = new TableCatalogBuilder('tl_news');
        $builder->define('main', "title\n")->value(1);

        $this->expectException(TableCatalogError::class);
        $this->expectExceptionMessage('invalid column name');

        $builder->build();
    }

    public function testAnAliasWithATrailingNewlineIsRejected(): void
    {
        $builder = new TableCatalogBuilder('tl_news');
        $builder->join("rel\n", 'tl_rel')->on('1 = 1');

        $this->expectException(TableCatalogError::class);
        $this->expectExceptionMessage('not a valid SQL name');

        $builder->build();
    }

    public function testATableWithATrailingNewlineIsRejected(): void
    {
        $builder = new TableCatalogBuilder('tl_news');
        $builder->join('rel', "tl_rel\n")->on('1 = 1');

        $this->expectException(TableCatalogError::class);
        $this->expectExceptionMessage('is not valid');

        $builder->build();
    }

    public function testAMainTableWithATrailingNewlineIsRejected(): void
    {
        $this->expectException(TableCatalogError::class);

        (new TableCatalogBuilder("tl_news\n"))->build();
    }

    public function testAParameterNameWithATrailingNewlineIsRejected(): void
    {
        $builder = new TableCatalogBuilder('tl_news');
        $builder->join('a', 'tl_a')->on('{{=a.x}} = :p')->parameters("p\n");

        $this->expectException(TableCatalogError::class);
        $this->expectExceptionMessage('invalid parameter name');

        $builder->build();
    }

    public function testAnInvalidMainTableIsRejected(): void
    {
        $this->expectException(TableCatalogError::class);

        (new TableCatalogBuilder('tl news'))->build();
    }

    public function testAnInvalidAliasIsRejected(): void
    {
        $builder = new TableCatalogBuilder('tl_news');
        $builder->join('bad alias', 'tl_a')->on('1 = 1');

        $this->expectException(TableCatalogError::class);
        $this->expectExceptionMessage('bad alias');

        $builder->build();
    }

    public function testTheAliasMainIsRejected(): void
    {
        $builder = new TableCatalogBuilder('tl_news');
        $builder->join('main', 'tl_a')->on('1 = 1');

        $this->expectException(TableCatalogError::class);

        $builder->build();
    }

    public function testADuplicateAliasInAnotherCaseIsRejected(): void
    {
        $builder = new TableCatalogBuilder('tl_news');
        $builder->join('archive', 'tl_a')->on('1 = 1');
        $builder->join('Archive', 'tl_b')->on('1 = 1');

        $this->expectException(TableCatalogError::class);
        $this->expectExceptionMessage('declared twice');

        $builder->build();
    }

    public function testTheAliasMainInAnotherCaseIsRejected(): void
    {
        $builder = new TableCatalogBuilder('tl_news');
        $builder->join('Main', 'tl_a')->on('1 = 1');

        $this->expectException(TableCatalogError::class);
        $this->expectExceptionMessage('"Main"');

        $builder->build();
    }

    public function testLookupsCompareTheAliasAsWritten(): void
    {
        $catalog = $this->catalog();

        self::assertTrue($catalog->has('rel'));
        self::assertFalse($catalog->has('Rel'));
    }

    public function testADuplicateAliasIsRejected(): void
    {
        $builder = new TableCatalogBuilder('tl_news');
        $builder->join('a', 'tl_a')->on('1 = 1');
        $builder->forEvent()->join('a', 'tl_b')->on('1 = 1');

        $this->expectException(TableCatalogError::class);
        $this->expectExceptionMessage('"a"');

        $builder->build();
    }

    public function testAnInvalidTableIsRejected(): void
    {
        $builder = new TableCatalogBuilder('tl_news');
        $builder->join('a', 'tl a')->on('1 = 1');

        $this->expectException(TableCatalogError::class);

        $builder->build();
    }

    public function testAnInvalidColumnIsRejected(): void
    {
        $builder = new TableCatalogBuilder('tl_news');
        $builder->define('main', 'bad-column')->value(1);

        $this->expectException(TableCatalogError::class);
        $this->expectExceptionMessage('bad-column');

        $builder->build();
    }

    public function testAJoinWithoutAConditionIsRejected(): void
    {
        $builder = new TableCatalogBuilder('tl_news');
        $builder->join('a', 'tl_a');

        $this->expectException(TableCatalogError::class);
        $this->expectExceptionMessage('"a"');

        $builder->build();
    }

    public function testAnUnknownFromAliasIsRejected(): void
    {
        $builder = new TableCatalogBuilder('tl_news');
        $builder->join('a', 'tl_a')->from('ghost')->on('1 = 1');

        $this->expectException(TableCatalogError::class);
        $this->expectExceptionMessage('ghost');

        $builder->build();
    }

    public function testAnUnknownRequiresAliasIsRejected(): void
    {
        $builder = new TableCatalogBuilder('tl_news');
        $builder->join('a', 'tl_a')->requires('ghost')->on('1 = 1');

        $this->expectException(TableCatalogError::class);
        $this->expectExceptionMessage('ghost');

        $builder->build();
    }

    public function testACycleIsRejected(): void
    {
        $builder = new TableCatalogBuilder('tl_news');
        $builder->join('a', 'tl_a')->from('b')->on('1 = 1');
        $builder->join('b', 'tl_b')->requires('a')->on('1 = 1');

        $this->expectException(TableCatalogError::class);
        $this->expectExceptionMessage('a → b → a');

        $builder->build();
    }

    public function testAnAliasRequiringItselfIsRejected(): void
    {
        $builder = new TableCatalogBuilder('tl_news');
        $builder->join('a', 'tl_a')->requires('a')->on('1 = 1');

        $this->expectException(TableCatalogError::class);
        $this->expectExceptionMessage('a → a');

        $builder->build();
    }

    public function testAMandatoryToManyAliasIsRejected(): void
    {
        $builder = new TableCatalogBuilder('tl_news');
        $builder->join('rel', 'tl_rel')->multiplying()->mandatory()->on('{{=rel.pid}} = {{=main.id}}');

        $this->expectException(TableCatalogError::class);
        $this->expectExceptionMessage('"rel"');

        $builder->build();
    }

    public function testAMandatoryAliasBehindAToManyAliasIsRejected(): void
    {
        $builder = new TableCatalogBuilder('tl_news');
        $builder->join('rel', 'tl_rel')->multiplying()->on('{{=rel.pid}} = {{=main.id}}');
        $builder->join('tags', 'tl_tags')->from('rel')->mandatory()->on('{{=tags.id}} = {{=rel.tag}}');

        $this->expectException(TableCatalogError::class);

        $builder->build();
    }

    public function testASecondDefinitionIsRejected(): void
    {
        $builder = new TableCatalogBuilder('tl_news');
        $builder->define('main', 'title')->value(1);
        $builder->define('main', 'title')->value(2);

        $this->expectException(TableCatalogError::class);

        $builder->build();
    }

    public function testASecondDefinitionIsRejectedCaseInsensitively(): void
    {
        $builder = new TableCatalogBuilder('tl_news');
        $builder->define('main', 'Title')->value(1);
        $builder->define('main', 'title')->value(2);

        $this->expectException(TableCatalogError::class);

        $builder->build();
    }

    public function testASecondDefinitionByTheEventIsRejected(): void
    {
        $builder = new TableCatalogBuilder('tl_news');
        $builder->define('main', 'title')->value(1);
        $builder->forEvent()->define('main', 'title')->value(2);

        $this->expectException(TableCatalogError::class);

        $builder->build();
    }

    public function testADefinitionWithNeitherExpressionNorValueIsRejected(): void
    {
        $builder = new TableCatalogBuilder('tl_news');
        $builder->define('main', 'title');

        $this->expectException(TableCatalogError::class);

        $builder->build();
    }

    public function testADefinitionWithBothExpressionAndValueIsRejected(): void
    {
        $builder = new TableCatalogBuilder('tl_news');
        $builder->define('main', 'title')->expression('1')->value(1);

        $this->expectException(TableCatalogError::class);

        $builder->build();
    }

    public function testADefinitionForAnUnknownAliasIsRejected(): void
    {
        $builder = new TableCatalogBuilder('tl_news');
        $builder->define('ghost', 'title')->value(1);

        $this->expectException(TableCatalogError::class);
        $this->expectExceptionMessage('ghost');

        $builder->build();
    }

    public function testAFixedValueWithParametersIsRejected(): void
    {
        $builder = new TableCatalogBuilder('tl_news');
        $builder->define('main', 'title')->value(1)->parameters('p');

        $this->expectException(TableCatalogError::class);

        $builder->build();
    }

    public function testAnUndeclaredParameterInAConditionIsRejected(): void
    {
        $builder = new TableCatalogBuilder('tl_news');
        $builder->join('a', 'tl_a')->on('{{=a.x}} = :lang');

        $this->expectException(TableCatalogError::class);
        $this->expectExceptionMessage(':lang');

        $builder->build();
    }

    public function testAnUndeclaredParameterInAnExpressionIsRejected(): void
    {
        $builder = new TableCatalogBuilder('tl_news');
        $builder->define('main', 'x')->expression('{{=main.a}} + :n');

        $this->expectException(TableCatalogError::class);

        $builder->build();
    }

    public function testADeclaredButUnusedParameterIsRejected(): void
    {
        $builder = new TableCatalogBuilder('tl_news');
        $builder->join('a', 'tl_a')->on('{{=a.x}} = 1')->parameters('lang');

        $this->expectException(TableCatalogError::class);
        $this->expectExceptionMessage('lang');

        $builder->build();
    }

    public function testADeclaredButUnusedExpressionParameterIsRejected(): void
    {
        $builder = new TableCatalogBuilder('tl_news');
        $builder->define('main', 'x')->expression('{{=main.a}}')->parameters('n');

        $this->expectException(TableCatalogError::class);

        $builder->build();
    }

    public function testAnInvalidParameterNameIsRejected(): void
    {
        $builder = new TableCatalogBuilder('tl_news');
        $builder->join('a', 'tl_a')->on('{{=a.x}} = :p')->parameters('p', '1x');

        $this->expectException(TableCatalogError::class);
        $this->expectExceptionMessage('invalid parameter name');

        $builder->build();
    }

    public function testACastAndTheMiddleOfAWordAreNoPlaceholders(): void
    {
        $builder = new TableCatalogBuilder('tl_news');
        $builder->define('main', 'x')->expression("CAST({{=main.a}} AS CHAR)::text || 'a:b'");

        self::assertSame([], $builder->build()->definition('main', 'x')?->parameters);
    }

    public function testTwoToManyRootsInOneClosureAreRejected(): void
    {
        $builder = new TableCatalogBuilder('tl_news');
        $builder->join('r1', 'tl_r1')->multiplying()->on('{{=r1.pid}} = {{=main.id}}');
        $builder->join('r2', 'tl_r2')->multiplying()->on('{{=r2.pid}} = {{=main.id}}');
        $builder->join('both', 'tl_both')->from('r1')->requires('r2')
            ->on('{{=both.a}} = {{=r1.a}} AND {{=both.b}} = {{=r2.b}}');

        $this->expectException(TableCatalogError::class);
        $this->expectExceptionMessage('both');

        $builder->build();
    }

    public function testAnOuterDefinitionReferencingAToManyAliasIsRejected(): void
    {
        $builder = $this->builder();
        $builder->define('archive', 'x')->expression('{{=rel.a}}');

        $this->expectException(TableCatalogError::class);

        $builder->build();
    }

    public function testAToManyDefinitionReferencingAnotherRootIsRejected(): void
    {
        $builder = $this->builder();
        $builder->join('other', 'tl_other')->multiplying()->on('{{=other.pid}} = {{=main.id}}');
        $builder->define('rel', 'x')->expression('{{=other.a}}');

        $this->expectException(TableCatalogError::class);

        $builder->build();
    }

    public function testANonPhysicalTokenInAConditionIsRejected(): void
    {
        $builder = new TableCatalogBuilder('tl_news');
        $builder->join('a', 'tl_a')->on('{{a.x}} = {{=main.id}}');

        $this->expectException(TableCatalogError::class);
        $this->expectExceptionMessage('{{a.x}}');

        $builder->build();
    }

    public function testANonPhysicalTokenInADefinitionIsRejected(): void
    {
        $builder = new TableCatalogBuilder('tl_news');
        $builder->define('main', 'x')->expression('{{main.a}}');

        $this->expectException(TableCatalogError::class);

        $builder->build();
    }

    public function testATokenNamingAnUnknownAliasInAConditionIsRejected(): void
    {
        $builder = new TableCatalogBuilder('tl_news');
        $builder->join('a', 'tl_a')->on('{{=a.x}} = {{=ghost.id}}');

        $this->expectException(TableCatalogError::class);
        $this->expectExceptionMessage('"ghost", which the catalog does not have');

        $builder->build();
    }

    public function testATokenNamingAnUnknownAliasInADefinitionIsRejected(): void
    {
        $builder = new TableCatalogBuilder('tl_news');
        $builder->define('main', 'x')->expression('{{=ghost.a}}');

        $this->expectException(TableCatalogError::class);
        $this->expectExceptionMessage('"ghost", which the catalog does not have');

        $builder->build();
    }

    public function testAConditionNamingAnAliasItDoesNotRequireIsRejected(): void
    {
        $builder = new TableCatalogBuilder('tl_news');
        $builder->join('a', 'tl_a')->on('{{=a.x}} = {{=main.id}}');
        $builder->join('b', 'tl_b')->on('{{=b.x}} = {{=a.id}}');

        $this->expectException(TableCatalogError::class);
        $this->expectExceptionMessage('"a"');

        $builder->build();
    }

    public function testAConditionMayNameTheTransitiveClosure(): void
    {
        $builder = new TableCatalogBuilder('tl_news');
        $builder->join('a', 'tl_a')->on('{{=a.x}} = {{=main.id}}');
        $builder->join('b', 'tl_b')->from('a')->on('{{=b.x}} = {{=a.id}}');
        $builder->join('c', 'tl_c')->from('b')->on('{{=c.x}} = {{=a.id}} AND {{=c.y}} = {{=b.id}}');

        self::assertSame(['a', 'b'], $builder->build()->closure('c'));
    }

    private function builder(): TableCatalogBuilder
    {
        $builder = new TableCatalogBuilder('tl_news');
        $builder->join('rel', 'tl_rel')->multiplying()->on('{{=rel.pid}} = {{=main.id}}');
        $builder->join('tags', 'tl_tags')->from('rel')->on('{{=tags.id}} = {{=rel.tag}}');
        $builder->join('archive', 'tl_news_archive')->on('{{=archive.id}} = {{=main.pid}}');

        return $builder;
    }

    private function catalog(): TableCatalog
    {
        return $this->builder()->build();
    }
}
