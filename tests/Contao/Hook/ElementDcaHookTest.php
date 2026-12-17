<?php

declare(strict_types=1);

namespace HeimrichHannot\FlareBundle\Tests\Contao\Hook;

use Contao\CoreBundle\Framework\Adapter;
use Contao\Message;
use Contao\TestCase\ContaoTestCase;
use HeimrichHannot\FlareBundle\Contao\DataContainer\BackendElementContextFactory;
use HeimrichHannot\FlareBundle\Contao\Inspection\Reporter\FilterIssueReporter;
use HeimrichHannot\FlareBundle\Contao\DcaContext;
use HeimrichHannot\FlareBundle\Contao\Hook\ElementDcaHook;
use HeimrichHannot\FlareBundle\Event\ListDriverBuildDcaEvent;
use HeimrichHannot\FlareBundle\Model\FilterModel;
use HeimrichHannot\FlareBundle\Model\ListModel;
use HeimrichHannot\FlareBundle\Query\Catalog\TableCatalog;
use HeimrichHannot\FlareBundle\Registry\FilterControlRegistry;
use HeimrichHannot\FlareBundle\Registry\ValueProviderRegistry;
use HeimrichHannot\FlareBundle\Tests\Contao\Inspection\BuildsFilterInspectorTrait;
use HeimrichHannot\FlareBundle\Tests\Fixture\ListModelFixture;
use Symfony\Component\EventDispatcher\EventDispatcher;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;

final class ElementDcaHookTest extends ContaoTestCase
{
    use BuildsFilterInspectorTrait;

    /** @var list<array{string, string}> */
    private array $recorded = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->recorded = [];
        $GLOBALS['TL_DCA']['tl_flare_list'] = ['fields' => [], 'palettes' => []];
        $GLOBALS['TL_DCA']['tl_flare_filter'] = ['fields' => [], 'palettes' => []];
    }

    protected function tearDown(): void
    {
        unset($GLOBALS['TL_DCA']['tl_flare_list'], $GLOBALS['TL_DCA']['tl_flare_filter']);

        parent::tearDown();
    }

    public function testTheFilterChildViewReportsTheOverview(): void
    {
        $listener = $this->listener(
            Request::create('/contao?do=flare&table=tl_flare_filter&id=5'),
            $this->mockFilterModelAdapter([self::filterModel(1, 'gone', 'a')]),
            $this->listAdapter(self::listModel(5)),
        );

        $listener('tl_flare_list');

        self::assertSame([['addError', 'list.info.broken_filters %count%=1']], $this->recorded);
    }

    public function testTheEditFormReportsTheFilter(): void
    {
        $row = self::filterModel(1, 'throws', 'a');

        $listener = $this->listener(
            Request::create('/contao?do=flare&table=tl_flare_filter&act=edit&id=1'),
            $this->mockFilterModelAdapter([$row], [1 => $row]),
            $this->listAdapter(self::listModel(5)),
        );

        $listener('tl_flare_filter');

        self::assertSame([['addError', 'filter.info.broken.published %reason%=broken']], $this->recorded);
    }

    public function testAFilterWithoutItsListReportsNothing(): void
    {
        $row = self::filterModel(1, 'throws', 'a');

        $listener = $this->listener(
            Request::create('/contao?do=flare&table=tl_flare_filter&act=edit&id=1'),
            $this->mockFilterModelAdapter([$row], [1 => $row]),
            $this->listAdapter(null),
        );

        $listener('tl_flare_filter');

        self::assertSame([], $this->recorded);
    }

    public function testAnInvalidRecordIdLoadsNothing(): void
    {
        foreach (['', '&id=abc', '&id=0', '&id=-3', '&id[]=1'] as $query)
        {
            $filters = $this->mockAdapter(['findBy', 'findByPk']);
            $filters->expects(self::never())->method('findByPk');

            $lists = $this->mockAdapter(['findByPk']);
            $lists->expects(self::never())->method('findByPk');

            $listener = $this->listener(
                Request::create('/contao?do=flare&table=tl_flare_filter&act=edit' . $query),
                $filters,
                $lists,
            );

            $listener('tl_flare_filter');
            $listener('tl_flare_list');
        }

        self::assertSame([], $this->recorded);
    }

    public function testTheContextOffersTheTableCatalogOfTheBuiltList(): void
    {
        // Without an id the list has no stored filters to collect, which would need Contao's container.
        $context = $this->dcaContextOfList(new ListModelFixture(['type' => 'test_list', 'dc' => 'tl_test']));

        $catalog = $context->getTableCatalog();

        self::assertInstanceOf(TableCatalog::class, $catalog);
        self::assertSame(['main' => 'tl_test'], $context->getTables());
        self::assertSame('tl_test', $context->getTargetTable());
    }

    public function testAListThatCannotBeBuiltHasNoCatalogAndTargetsItsDataContainer(): void
    {
        $list = new ListModelFixture(['id' => 5, 'type' => 'missing', 'dc' => 'tl_missing']);
        $context = $this->dcaContextOfList($list);

        self::assertNull($context->getTableCatalog());
        self::assertSame([], $context->getTables());
        self::assertSame('tl_missing', $context->getTargetTable());
    }

    /**
     * The DcaContext the hook hands to the DCA event of the list's edit form.
     */
    private function dcaContextOfList(ListModelFixture $list): DcaContext
    {
        $dispatcher = new EventDispatcher();
        $context = null;
        $dispatcher->addListener(
            ListDriverBuildDcaEvent::class,
            static function (ListDriverBuildDcaEvent $event) use (&$context): void {
                $context = $event->context;
            },
        );

        $adapter = $this->mockAdapter(['findByPk']);
        $adapter->method('findByPk')->with(5)->willReturn($list);

        $listener = $this->listener(
            Request::create('/contao?do=flare&table=tl_flare_list&act=edit&id=5'),
            $this->mockFilterModelAdapter([]),
            $adapter,
            $dispatcher,
        );

        $listener('tl_flare_list');

        self::assertInstanceOf(DcaContext::class, $context);

        return $context;
    }

    /**
     * A ListModel adapter expecting the list to be loaded once, by its id 5 (the filter's pid, not the filter's id).
     */
    private function listAdapter(?ListModel $list): Adapter
    {
        $adapter = $this->mockAdapter(['findByPk']);
        $adapter->expects(self::once())->method('findByPk')->with(5)->willReturn($list);

        return $adapter;
    }

    private function listener(
        Request          $request,
        Adapter          $filters,
        Adapter          $lists,
        ?EventDispatcher $dispatcher = null,
    ): ElementDcaHook {
        $dispatcher ??= new EventDispatcher();

        $framework = $this->mockContaoFramework([
            FilterModel::class => $filters,
            ListModel::class => $lists,
            Message::class => $this->recordMessages($this->recorded),
        ]);

        $requestStack = new RequestStack();
        $requestStack->push($request);

        return new ElementDcaHook(
            elementContextFactory: new BackendElementContextFactory($this->createFilterCompoundFactory()),
            eventDispatcher: $dispatcher,
            filterControlRegistry: new FilterControlRegistry(),
            filterElementRegistry: $this->createFilterElementRegistry(),
            filterIssueReporter: new FilterIssueReporter(
                filterInspector: $this->createFilterInspector($framework, $dispatcher),
                framework: $framework,
                requestStack: $requestStack,
                translator: self::echoTranslator(),
            ),
            framework: $framework,
            listFactory: $this->createContaoListCompoundBuilderFactory($dispatcher),
            listDriverRegistry: $this->createListDriverRegistry(),
            requestStack: $requestStack,
            valueProviderRegistry: new ValueProviderRegistry(),
        );
    }
}
