<?php

declare(strict_types=1);

namespace HeimrichHannot\FlareBundle\Tests\Contao\Callback\FlareFilter;

use Contao\CoreBundle\Framework\ContaoFramework;
use Contao\DataContainer;
use HeimrichHannot\FlareBundle\Contao\DataContainer\FilterContainer;
use HeimrichHannot\FlareBundle\DependencyInjection\Attribute\AsFilterControl;
use HeimrichHannot\FlareBundle\DependencyInjection\Attribute\AsFilterElement;
use HeimrichHannot\FlareBundle\Contao\Callback\FlareFilter\FieldsOptionsCallbacks;
use HeimrichHannot\FlareBundle\Filter\Control\FilterControlInterface;
use HeimrichHannot\FlareBundle\Filter\Element\FilterElementInterface;
use HeimrichHannot\FlareBundle\Filter\Value\BoolValue;
use HeimrichHannot\FlareBundle\Filter\Value\ChoiceValue;
use HeimrichHannot\FlareBundle\Contao\Factory\ListCompoundBuilderFactory;
use HeimrichHannot\FlareBundle\Event\ListDriverBuildTableCatalogEvent;
use HeimrichHannot\FlareBundle\Integration\CodefogTags\TagsTables;
use HeimrichHannot\FlareBundle\Model\FilterModel;
use HeimrichHannot\FlareBundle\Query\Catalog\TableCatalog;
use HeimrichHannot\FlareBundle\Registry\FilterControlRegistry;
use HeimrichHannot\FlareBundle\Registry\FilterElementRegistry;
use HeimrichHannot\FlareBundle\Tests\Contao\Inspection\BuildsFilterInspectorTrait;
use HeimrichHannot\FlareBundle\Tests\Filter\Element\StubsContaoDcaTrait;
use HeimrichHannot\FlareBundle\Tests\Fixture\ListModelFixture;
use HeimrichHannot\FlareBundle\Tests\Fixture\StoredFilterModelFixture;
use PHPUnit\Framework\TestCase;
use Symfony\Component\EventDispatcher\EventDispatcher;
use Symfony\Component\Translation\Loader\PhpFileLoader;
use Symfony\Component\Translation\Translator;

final class FieldsOptionsCallbacksTest extends TestCase
{
    use BuildsFilterInspectorTrait;
    use StubsContaoDcaTrait;

    private const TRANSLATIONS = __DIR__ . '/../../../../translations';

    private ?string $previousFilterModelClass = null;

    protected function setUp(): void
    {
        $this->previousFilterModelClass = $GLOBALS['TL_MODELS'][FilterModel::getTable()] ?? null;
        $GLOBALS['TL_MODELS'][FilterModel::getTable()] = StoredFilterModelFixture::class;
    }

    protected function tearDown(): void
    {
        StoredFilterModelFixture::clear();

        if ($this->previousFilterModelClass === null) {
            unset($GLOBALS['TL_MODELS'][FilterModel::getTable()]);
        } else {
            $GLOBALS['TL_MODELS'][FilterModel::getTable()] = $this->previousFilterModelClass;
        }
    }

    public function testControlOptionsAreLabelledFromTheControlDomain(): void
    {
        $controls = (new FilterControlRegistry())
            ->add($this->createMock(FilterControlInterface::class), 'flare_choice_bool', BoolValue::class)
            ->add($this->createMock(FilterControlInterface::class), 'flare_choice', ChoiceValue::class)
            ->add($this->createMock(FilterControlInterface::class), 'unlabelled', BoolValue::class);

        $elements = (new FilterElementRegistry())->add(
            $this->createMock(FilterElementInterface::class),
            new AsFilterElement(type: 'bool', value: BoolValue::class),
            'bool',
        );

        $translator = new Translator('de');
        $translator->addLoader('php', new PhpFileLoader());
        $translator->addResource(
            'php',
            self::TRANSLATIONS . '/flare_filter_control.de.php',
            'de',
            'flare_filter_control',
        );

        $callbacks = new FieldsOptionsCallbacks(
            contaoFramework: $this->createMock(ContaoFramework::class),
            filterContainer: $this->createMock(FilterContainer::class),
            filterControlRegistry: $controls,
            filterElementRegistry: $elements,
            translator: $translator,
            // The list is not reached by the control options.
            listFactory: (new \ReflectionClass(ListCompoundBuilderFactory::class))->newInstanceWithoutConstructor(),
        );

        $dc = $this->createMock(DataContainer::class);
        $dc->method('getCurrentRecord')->willReturn(['type' => 'bool']);

        self::assertSame(
            ['flare_choice_bool' => 'Ja/Nein-Auswahl', 'unlabelled' => 'unlabelled'],
            $callbacks->getFieldOptions_control($dc),
        );
    }

    public function testTargetAliasOptionsLeaveOutHiddenAliases(): void
    {
        $dc = $this->storeFilter(self::listModel());

        $options = $this->callbacks()->getOptions_targetAlias($dc);

        self::assertSame([
            'main' => 'main [tl_test]',
            'news_archive' => 'news_archive [tl_news_archive]',
            'codefog_tags_news' => 'codefog_tags_news [tl_cfg_tag]',
        ], $options);
        self::assertArrayNotHasKey('codefog_tags_news_join', $options);
    }

    public function testTargetAliasOptionsWithoutARecordOfferMain(): void
    {
        self::assertSame(
            [TableCatalog::ALIAS_MAIN => TableCatalog::ALIAS_MAIN],
            $this->callbacks()->getOptions_targetAlias(null),
        );
    }

    public function testTargetAliasOptionsSurviveAListThatCannotBeBuilt(): void
    {
        $dc = $this->storeFilter(new ListModelFixture(['type' => 'missing', 'dc' => 'tl_test']));

        self::assertSame([], $this->callbacks()->getOptions_targetAlias($dc));
    }

    public function testGenericFieldOptionsFollowTheStoredTargetsTable(): void
    {
        $this->stubDca('tl_test', ['fields' => ['headline' => []]]);
        $this->stubDca('tl_news_archive', ['fields' => ['title' => [], 'alias' => []]]);

        $callbacks = $this->callbacks();
        $list = self::listModel();

        self::assertSame(
            ['alias' => 'tl_news_archive.alias', 'title' => 'tl_news_archive.title'],
            $callbacks->getFieldOptions_fieldGeneric($this->storeFilter($list, 'news_archive')),
        );
        self::assertSame(
            ['headline' => 'tl_test.headline'],
            $callbacks->getFieldOptions_fieldGeneric($this->storeFilter($list, '')),
        );
        self::assertSame(
            ['headline' => 'tl_test.headline'],
            $callbacks->getFieldOptions_fieldGeneric($this->storeFilter($list, 'main')),
        );
    }

    public function testGenericFieldOptionsOfAnUnknownTargetAliasAreEmpty(): void
    {
        $dc = $this->storeFilter(self::listModel(), 'gone');

        self::assertSame([], $this->callbacks()->getFieldOptions_fieldGeneric($dc));
    }

    public function testGenericFieldOptionsSurviveAListThatCannotBeBuilt(): void
    {
        $dc = $this->storeFilter(new ListModelFixture(['type' => 'missing', 'dc' => 'tl_test']));

        self::assertSame([], $this->callbacks()->getFieldOptions_fieldGeneric($dc));
    }

    /**
     * A list of the driver `test_list` on `tl_test`, without an id: no stored filters, so no Contao container.
     */
    private static function listModel(): ListModelFixture
    {
        return new ListModelFixture(['type' => 'test_list', 'dc' => 'tl_test']);
    }

    /**
     * Stores filter 1 of the list as the record of the edited data container and returns that container.
     */
    private function storeFilter(ListModelFixture $list, string $targetAlias = ''): DataContainer
    {
        StoredFilterModelFixture::store(1, new StoredFilterModelFixture(
            ['id' => 1, 'pid' => 5, 'targetAlias' => $targetAlias],
            $list,
        ));

        $dc = $this->createMock(DataContainer::class);
        $dc->method('__get')->willReturnMap([['id', 1], ['table', FilterModel::getTable()]]);

        return $dc;
    }

    /**
     * The callbacks over a list driver whose catalog holds `news_archive` and the Codefog tags tables of `tl_news`,
     * hidden relation table included.
     */
    private function callbacks(): FieldsOptionsCallbacks
    {
        $dispatcher = new EventDispatcher();
        $dispatcher->addListener(
            ListDriverBuildTableCatalogEvent::class,
            static function (ListDriverBuildTableCatalogEvent $event): void {
                $builder = $event->builder;

                $builder->join('news_archive', 'tl_news_archive')->on(\sprintf(
                    '%s = %s',
                    $builder->physical('news_archive', 'id'),
                    $builder->physical(TableCatalog::ALIAS_MAIN, 'pid'),
                ));

                TagsTables::declare($builder, 'tl_news');
            },
        );

        $contaoFramework = $this->createMock(ContaoFramework::class);
        $filterContainer = $this->createMock(FilterContainer::class);
        $listFactory = $this->createContaoListCompoundBuilderFactory($dispatcher);

        return new FieldsOptionsCallbacks(
            contaoFramework: $contaoFramework,
            filterContainer: $filterContainer,
            filterControlRegistry: new FilterControlRegistry(),
            filterElementRegistry: new FilterElementRegistry(),
            translator: new Translator('en'),
            listFactory: $listFactory,
        );
    }

    /**
     * @dataProvider provideLocales
     */
    public function testEveryBundledControlHasALabel(string $locale): void
    {
        $labels = require self::TRANSLATIONS . "/flare_filter_control.$locale.php";

        foreach (\glob(__DIR__ . '/../../../../src/Filter/Control/*FilterControl.php') as $file)
        {
            $class = 'HeimrichHannot\\FlareBundle\\Filter\\Control\\' . \basename($file, '.php');
            $reflection = new \ReflectionClass($class);

            foreach ($reflection->getAttributes(AsFilterControl::class) as $attribute) {
                self::assertArrayHasKey($attribute->newInstance()->type, $labels, $class);
            }
        }
    }

    public static function provideLocales(): iterable
    {
        yield 'de' => ['de'];
        yield 'en' => ['en'];
    }
}
