<?php

declare(strict_types=1);

namespace HeimrichHannot\FlareSandbox\Tests\Reference;

use HeimrichHannot\FlareSandbox\Fixture\FixtureException;
use HeimrichHannot\FlareSandbox\Record\Dataset;
use HeimrichHannot\FlareSandbox\Record\NeutralRecord;
use HeimrichHannot\FlareSandbox\Reference\ReferenceResolver;
use PHPUnit\Framework\TestCase;

final class ReferenceResolverTest extends TestCase
{
    public function testExplicitIdsSurviveARoundTrip(): void
    {
        $dataset = $this->dataset(
            $this->record('tl_page', 'a', 3),
            $this->record('tl_page', 'b', null),
            $this->record('tl_page', 'c', 7),
            $this->record('tl_article', 'x', null),
        );

        $assigned = (new ReferenceResolver())->assignIds($dataset);

        $this->assertSame([3, 8, 7], array_map(static fn ($r) => $r->id, $assigned->records('tl_page')));
        $this->assertSame([1], array_map(static fn ($r) => $r->id, $assigned->records('tl_article')));
    }

    public function testReferencesResolveToIdsAlsoInsideListsAndOverrides(): void
    {
        $resolver = new ReferenceResolver();
        $assigned = $resolver->assignIds($this->dataset(
            $this->record('tl_page', 'home', 3),
            $this->record('tl_page', 'news', null, [
                'pid' => '@page:home',
                'items' => ['a' => ['@page:home'], 'b' => 'plain'],
            ], ['4.13' => ['jumpTo' => '@page:home']]),
        ));

        $news = $resolver->resolve($assigned->records('tl_page')[1]);

        $this->assertSame(3, $news->values['pid']);
        $this->assertSame(['a' => [3], 'b' => 'plain'], $news->values['items']);
        $this->assertSame(['4.13' => ['jumpTo' => 3]], $news->versionOverrides);
        $this->assertSame(4, $news->id);
    }

    public function testContentGetsPtableFromItsParentReference(): void
    {
        $resolver = new ReferenceResolver();
        $assigned = $resolver->assignIds($this->dataset(
            $this->record('tl_news', 'n1', 2),
            $this->record('tl_content', 'text', null, ['pid' => '@news:n1']),
            $this->record('tl_content', 'given', null, ['pid' => '@news:n1', 'ptable' => 'tl_custom']),
        ));

        [$text, $given] = array_map($resolver->resolve(...), $assigned->records('tl_content'));

        $this->assertSame(['pid' => 2, 'ptable' => 'tl_news'], $text->values);
        $this->assertSame(['pid' => 2, 'ptable' => 'tl_custom'], $given->values);
    }

    public function testAnUnresolvableReferenceIsAnError(): void
    {
        $resolver = new ReferenceResolver();
        $assigned = $resolver->assignIds($this->dataset(
            $this->record('tl_article', 'a', null, ['pid' => '@page:missing']),
        ));

        $this->expectException(FixtureException::class);
        $this->expectExceptionMessage('default/x.yaml#a: unresolvable reference "@page:missing"');

        $resolver->resolve($assigned->records('tl_article')[0]);
    }

    public function testADuplicateExplicitIdIsAnError(): void
    {
        $this->expectException(FixtureException::class);
        $this->expectExceptionMessage('default/x.yaml#b: _id 3 of tl_page is already used by default/x.yaml#a');

        (new ReferenceResolver())->assignIds($this->dataset(
            $this->record('tl_page', 'a', 3),
            $this->record('tl_page', 'b', 3),
        ));
    }

    private function dataset(NeutralRecord ...$records): Dataset
    {
        $dataset = new Dataset();

        foreach ($records as $record) {
            $dataset->add($record);
        }

        return $dataset;
    }

    /**
     * @param array<string, mixed> $values
     * @param array<string, array<string, mixed>> $overrides
     */
    private function record(
        string $table,
        string $name,
        ?int $id,
        array $values = [],
        array $overrides = [],
    ): NeutralRecord {
        return new NeutralRecord($table, $name, $id, $values, $overrides, 'default/x.yaml#' . $name);
    }
}
