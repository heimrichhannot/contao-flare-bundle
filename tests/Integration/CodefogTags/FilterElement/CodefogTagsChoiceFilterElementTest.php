<?php

declare(strict_types=1);

namespace HeimrichHannot\FlareBundle\Tests\Integration\CodefogTags\FilterElement;

use Codefog\TagsBundle\Manager\ManagerInterface;
use Codefog\TagsBundle\Tag;
use HeimrichHannot\FlareBundle\Exception\FilterException;
use HeimrichHannot\FlareBundle\Filter\ElementContext;
use HeimrichHannot\FlareBundle\Filter\Predicate\IntegerIdChoicePredicate;
use HeimrichHannot\FlareBundle\Filter\Value\Choice\ValueChoice;
use HeimrichHannot\FlareBundle\Filter\Value\ChoiceValue;
use HeimrichHannot\FlareBundle\Integration\CodefogTags\FilterElement\CodefogTagsChoiceFilterElement;
use HeimrichHannot\FlareBundle\Form\ChoicesBuilder;
use HeimrichHannot\FlareBundle\Integration\CodefogTags\CfgTagsJoinAttribute;
use HeimrichHannot\FlareBundle\Integration\CodefogTags\Registry\CfgTagsJoinsRegistry;
use HeimrichHannot\FlareBundle\Integration\CodefogTags\TagsTables;
use HeimrichHannot\FlareBundle\List\ListCompound;
use HeimrichHannot\FlareBundle\Query\Catalog\TableCatalog;
use HeimrichHannot\FlareBundle\Query\Catalog\TableCatalogBuilder;
use HeimrichHannot\FlareBundle\Tests\Filter\BuildsFilterEffectsTrait;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use Symfony\Component\DependencyInjection\ParameterBag\ParameterBag;
use Symfony\Contracts\Translation\TranslatorInterface;

require_once __DIR__ . '/../../../Fixture/Codefog/stand_ins.php';

final class CodefogTagsChoiceFilterElementTest extends TestCase
{
    use BuildsFilterEffectsTrait;

    public function testSelectedTagsBecomeIntegerIds(): void
    {
        $effect = $this->buildFilterEffect(
            $this->createElement(),
            [],
            new ChoiceValue([new ValueChoice('12', 'Foo [12]'), new ValueChoice('3', 'Bar [3]')]),
        );

        self::assertCount(1, $effect->formula->propositions);

        $p = $effect->formula->propositions[0];
        self::assertSame(IntegerIdChoicePredicate::class, $p->predicateClass);
        self::assertSame(['field' => 'id', 'ids' => [12, 3]], $p->options);
    }

    public function testNoValueAddsNothing(): void
    {
        self::assertSame([], $this->buildFilterEffect($this->createElement())->formula->propositions);
    }

    public function testChoiceFromKeyAcceptsPositiveIdsOnly(): void
    {
        $element = $this->createElement();

        $choice = $element->choiceFromKey('42');
        self::assertInstanceOf(ValueChoice::class, $choice);
        self::assertSame('42', $choice->value);

        self::assertNull($element->choiceFromKey('tl_cfg_tag.42'));
        self::assertNull($element->choiceFromKey('-1'));
        self::assertNull($element->choiceFromKey('0'));
        self::assertNull($element->choiceFromKey('042'));
        self::assertNull($element->choiceFromKey('foo'));
    }

    public function testFindsTheSingleTagsRelationOfTheCatalog(): void
    {
        $element = $this->createElement($this->tagsRegistry());
        $catalog = self::newsCatalog();

        self::assertSame(
            [1 => 'One [1]', 2 => 'Two [2]'],
            $element->getOptions($catalog, 'codefog_tags_news'),
        );

        $choices = $this->choicesBuilder();
        $element->buildChoices($choices, $this->contextOf($element, $catalog));

        $built = \array_values($choices->build());
        self::assertContainsOnlyInstancesOf(ValueChoice::class, $built);
        self::assertSame(['1', '2'], \array_map(static fn (ValueChoice $choice): string => $choice->value, $built));
        self::assertSame(
            ['One [1]', 'Two [2]'],
            \array_map(static fn (ValueChoice $choice): ?string => $choice->label, $built),
        );
    }

    public function testACatalogWithoutTheTagsRelationOffersNoChoices(): void
    {
        $logger = $this->createMock(LoggerInterface::class);
        // once for getOptions(), once for buildChoices()
        $logger->expects(self::exactly(2))
            ->method('warning')
            ->with(self::stringContains('Cannot determine single target table'));

        $element = $this->createElement($this->tagsRegistry(), $logger);
        $catalog = TableCatalog::ofMain('tl_news');

        self::assertNull($element->getOptions($catalog, 'codefog_tags_news'));

        $this->expectException(FilterException::class);
        $this->expectExceptionMessage('Cannot determine a single target table for the tags filter.');

        $element->buildChoices($this->choicesBuilder(), $this->contextOf($element, $catalog));
    }

    private function createElement(
        ?CfgTagsJoinsRegistry $registry = null,
        ?LoggerInterface      $logger = null,
    ): CodefogTagsChoiceFilterElement {
        return new CodefogTagsChoiceFilterElement($registry ?? new CfgTagsJoinsRegistry(), $logger ?? new NullLogger());
    }

    /**
     * The tags relation of `tl_news`, whose manager knows the tags 1 ("One") and 2 ("Two").
     */
    private function tagsRegistry(): CfgTagsJoinsRegistry
    {
        $tags = [];

        foreach ([['1', 'One'], ['2', 'Two']] as [$value, $name])
        {
            $tag = $this->createStub(Tag::class);
            $tag->method('getValue')->willReturn($value);
            $tag->method('getName')->willReturn($name);
            $tags[] = $tag;
        }

        $manager = $this->createStub(ManagerInterface::class);
        $manager->method('getAllTags')->willReturn($tags);

        $registry = new CfgTagsJoinsRegistry();
        $registry->register('codefog_tags_news', new CfgTagsJoinAttribute(
            joinTable: 'tl_cfg_tag_news',
            joinAlias: 'codefog_tags_news_join',
            tagsField: 'tags',
            dcTable: 'tl_news',
            manager: $manager,
        ));

        return $registry;
    }

    private static function newsCatalog(): TableCatalog
    {
        $builder = new TableCatalogBuilder('tl_news');
        TagsTables::declare($builder->forEvent(), 'tl_news');

        return $builder->build();
    }

    private function choicesBuilder(): ChoicesBuilder
    {
        return new ChoicesBuilder(
            $this->createStub(TranslatorInterface::class),
            new ParameterBag(['huh_flare.format_label_defaults' => []]),
        );
    }

    /**
     * The element's context on a list of `tl_news` with the given catalog.
     */
    private function contextOf(CodefogTagsChoiceFilterElement $element, TableCatalog $catalog): ElementContext
    {
        $context = $this->buildElementContext($element, [], 'tl_news');
        $list = $context->list;

        return new ElementContext(
            new ListCompound(driver: $list->driver, type: $list->type, dc: $list->dc, catalog: $catalog),
            $context->filter,
        );
    }
}
