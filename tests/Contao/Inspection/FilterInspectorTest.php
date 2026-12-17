<?php

declare(strict_types=1);

namespace HeimrichHannot\FlareBundle\Tests\Contao\Inspection;

use Contao\TestCase\ContaoTestCase;
use HeimrichHannot\FlareBundle\Config\ComponentConfig;
use HeimrichHannot\FlareBundle\Contao\Inspection\FilterIssue;
use HeimrichHannot\FlareBundle\Contao\Inspection\FilterIssueKind;
use HeimrichHannot\FlareBundle\Contao\Inspection\ListInspection;
use HeimrichHannot\FlareBundle\Event\FilterCollectedEvent;
use HeimrichHannot\FlareBundle\Event\FilterControlBuildFormEvent;
use HeimrichHannot\FlareBundle\Event\FilterInspectionEvent;
use HeimrichHannot\FlareBundle\Event\ListDriverBuildListEvent;
use HeimrichHannot\FlareBundle\Exception\FlareException;
use HeimrichHannot\FlareBundle\Filter\ControlBinding;
use HeimrichHannot\FlareBundle\Filter\ElementBinding;
use HeimrichHannot\FlareBundle\Filter\FilterCompound;
use HeimrichHannot\FlareBundle\List\Driver\ListDriverInterface;
use HeimrichHannot\FlareBundle\List\ListCompound;
use HeimrichHannot\FlareBundle\List\Output;
use HeimrichHannot\FlareBundle\Model\FilterModel;
use HeimrichHannot\FlareBundle\Tests\Contao\Inspection\Stub\OkElement;
use HeimrichHannot\FlareBundle\Tests\Contao\Inspection\Stub\ThrowingElement;
use HeimrichHannot\FlareBundle\Tests\Contao\Inspection\Stub\UnbuildableControl;
use Psr\Log\LoggerInterface;
use Symfony\Component\EventDispatcher\EventDispatcher;

final class FilterInspectorTest extends ContaoTestCase
{
    use BuildsFilterInspectorTrait;

    private EventDispatcher $dispatcher;

    /** @var list<FilterInspectionEvent> See {@see recordInspectionEvents()}. */
    private array $events = [];

    protected function setUp(): void
    {
        $this->dispatcher = new EventDispatcher();
        $this->events = [];
    }

    public function testHealthyRowsHaveNoIssues(): void
    {
        $inspection = $this->inspect([self::filterModel(1, 'ok', 'a'), self::filterModel(2, 'ok', 'b', published: false)]);

        self::assertEquals(new ListInspection(), $inspection);
    }

    public function testAnUnknownTypeIsBroken(): void
    {
        $inspection = $this->inspect([self::filterModel(1, 'gone', 'a')]);

        self::assertSame([FilterIssueKind::Broken], self::kinds($inspection, 1));
        self::assertTrue($inspection->forRow(1)[0]->published);
        self::assertSame(1, $inspection->count(FilterIssueKind::Broken));
    }

    public function testUnpublishedIssuesDoNotCount(): void
    {
        $inspection = $this->inspect([self::filterModel(1, 'gone', 'a', published: false)]);

        self::assertSame([FilterIssueKind::Broken], self::kinds($inspection, 1));
        self::assertFalse($inspection->forRow(1)[0]->published);
        self::assertSame(0, $inspection->count(FilterIssueKind::Broken));
    }

    public function testTwoPublishedDuplicatesBlockTheList(): void
    {
        $inspection = $this->inspect([
            self::filterModel(1, 'ok', 'dup'),
            self::filterModel(2, 'ok', 'dup'),
            self::filterModel(3, 'ok', 'dup', published: false),
        ]);

        foreach ([1, 2, 3] as $id) {
            self::assertSame([FilterIssueKind::DuplicateAlias], self::kinds($inspection, $id), "row {$id}");
        }

        self::assertSame('dup', $inspection->forRow(1)[0]->reason);
        self::assertFalse($inspection->forRow(3)[0]->published);
        self::assertSame(['dup'], $inspection->blockingAliases);
        self::assertSame(2, $inspection->count(FilterIssueKind::DuplicateAlias));
    }

    public function testOnePublishedDuplicateFlagsOnlyTheUnpublished(): void
    {
        $inspection = $this->inspect([
            self::filterModel(1, 'ok', 'dup'),
            self::filterModel(2, 'ok', 'dup', published: false),
            self::filterModel(3, 'ok', 'dup', published: false),
        ]);

        self::assertSame([], $inspection->forRow(1));
        self::assertSame([FilterIssueKind::DuplicateAlias], self::kinds($inspection, 2));
        self::assertSame([FilterIssueKind::DuplicateAlias], self::kinds($inspection, 3));
        self::assertFalse($inspection->forRow(2)[0]->published);
        self::assertSame([], $inspection->blockingAliases);
        self::assertSame(0, $inspection->count(FilterIssueKind::DuplicateAlias));
    }

    public function testUnpublishedDuplicatesAloneAreNotFlagged(): void
    {
        $inspection = $this->inspect([
            self::filterModel(2, 'ok', 'dup', published: false),
            self::filterModel(3, 'ok', 'dup', published: false),
        ]);

        self::assertEquals(new ListInspection(), $inspection);
    }

    public function testARowThatCannotBeBuiltStillGroupsByItsFormName(): void
    {
        $inspection = $this->inspect([self::filterModel(1, 'gone', 'dup'), self::filterModel(2, 'ok', 'dup')]);

        self::assertSame([FilterIssueKind::DuplicateAlias, FilterIssueKind::Broken], self::kinds($inspection, 1));
        self::assertSame([FilterIssueKind::DuplicateAlias], self::kinds($inspection, 2));
        self::assertSame(['dup'], $inspection->blockingAliases);
    }

    public function testAListenerRenamingAnAliasIsHonoured(): void
    {
        $this->dispatcher->addListener(FilterCollectedEvent::class, static function (FilterCollectedEvent $event): void {
            if ($event->model->id === 2) {
                $event->filter = new FilterCompound(
                    element: $event->filter->element,
                    alias: 'dup',
                    source: $event->filter->source,
                );
            }
        });

        $inspection = $this->inspect([self::filterModel(1, 'ok', 'dup'), self::filterModel(2, 'ok', 'other')]);

        self::assertSame([FilterIssueKind::DuplicateAlias], self::kinds($inspection, 1));
        self::assertSame([FilterIssueKind::DuplicateAlias], self::kinds($inspection, 2));
    }

    public function testListenerFlareExceptionIsBroken(): void
    {
        $this->dispatcher->addListener(FilterCollectedEvent::class, static function (): void {
            throw new FlareException('The listener cannot replace this filter.');
        });

        $inspection = $this->inspect([self::filterModel(1, 'ok', 'a')]);

        self::assertSame([FilterIssueKind::Broken], self::kinds($inspection, 1));
    }

    public function testListenerOtherExceptionIsAProgrammingError(): void
    {
        $this->dispatcher->addListener(FilterCollectedEvent::class, static function (): void {
            throw new \RuntimeException('A bug in the listener.');
        });

        $inspection = $this->inspect([self::filterModel(1, 'ok', 'a')]);

        self::assertSame([FilterIssueKind::ProgrammingError], self::kinds($inspection, 1));
        self::assertSame('A bug in the listener.', $inspection->forRow(1)[0]->reason);
    }

    public function testAProgrammingErrorMarksTheRow(): void
    {
        $this->throwErrorFor(4);

        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::once())->method('critical');

        $inspection = $this->inspect([self::filterModel(4, 'ok', 'a')], logger: $logger);

        self::assertSame([FilterIssueKind::ProgrammingError], self::kinds($inspection, 4));
        self::assertSame('bug', $inspection->forRow(4)[0]->reason);
        self::assertSame(1, $inspection->count(FilterIssueKind::ProgrammingError));
    }

    public function testErrorsEscapeInDebugMode(): void
    {
        $this->throwErrorFor(4);

        $this->expectException(\Error::class);

        $this->inspect([self::filterModel(4, 'ok', 'a')], debug: true);
    }

    public function testAFilterFailingWithItsDefaultValueIsBroken(): void
    {
        $inspection = $this->inspect([self::filterModel(1, 'throws', 'a')]);

        self::assertSame([FilterIssueKind::Broken], self::kinds($inspection, 1));
        self::assertSame('broken', $inspection->forRow(1)[0]->reason);
        self::assertSame(1, $inspection->count(FilterIssueKind::Broken));
    }

    public function testUnpublishedFiltersAreCheckedButDoNotCount(): void
    {
        $inspection = $this->inspect([self::filterModel(1, 'throws', 'a', published: false)]);

        self::assertSame([FilterIssueKind::Broken], self::kinds($inspection, 1));
        self::assertSame(0, $inspection->count(FilterIssueKind::Broken));
    }

    public function testControlledFilterIsCheckedWithoutItsInitialValue(): void
    {
        $inspection = $this->inspect([
            self::filterModel(1, 'sensitive', 'a', row: ['control' => 'flare_checkbox', 'value' => '1']),
        ]);

        self::assertSame([], $inspection->forRow(1));
    }

    public function testControlFailingToBuildIsBroken(): void
    {
        $inspection = $this->inspect([
            self::filterModel(1, 'sensitive', 'a', row: ['control' => 'unbuildable']),
        ]);

        self::assertSame([FilterIssueKind::Broken], self::kinds($inspection, 1));
        self::assertSame('cannot build', $inspection->forRow(1)[0]->reason);
    }

    public function testBuildFormListenerOtherExceptionIsAProgrammingError(): void
    {
        $this->dispatcher->addListener(FilterControlBuildFormEvent::class, static function (): void {
            throw new \RuntimeException('A bug in the listener.');
        });

        $inspection = $this->inspect([
            self::filterModel(1, 'sensitive', 'a', row: ['control' => 'flare_checkbox']),
        ]);

        self::assertSame([FilterIssueKind::ProgrammingError], self::kinds($inspection, 1));
        self::assertSame('A bug in the listener.', $inspection->forRow(1)[0]->reason);
    }

    public function testFormIsNotCheckedForFiltersWithoutAControl(): void
    {
        $this->dispatcher->addListener(FilterControlBuildFormEvent::class, static function (): void {
            throw new \RuntimeException('Never reached.');
        });

        self::assertSame([], $this->inspect([self::filterModel(1, 'ok', 'a')])->forRow(1));
    }

    public function testAFixedValueIsCheckedAsTheFixedValue(): void
    {
        $inspection = $this->inspect([self::filterModel(1, 'sensitive', 'a', row: ['value' => '1'])]);

        self::assertSame([FilterIssueKind::Broken], self::kinds($inspection, 1));
        self::assertSame('value rejected', $inspection->forRow(1)[0]->reason);
    }

    public function testAStaleTargetIsReportedAsBroken(): void
    {
        $inspection = $this->inspect([self::filterModel(1, 'targeted', 'a', row: ['targetAlias' => 'gone'])]);

        self::assertSame([FilterIssueKind::Broken], self::kinds($inspection, 1));
        self::assertSame('The target alias "gone" is not a table of this list.', $inspection->forRow(1)[0]->reason);
    }

    public function testAnAbortingFilterIsNotBroken(): void
    {
        self::assertEquals(new ListInspection(), $this->inspect([self::filterModel(1, 'aborts', 'a')]));
    }

    public function testAnUnexpectedExceptionIsBroken(): void
    {
        $inspection = $this->inspect([self::filterModel(1, 'raw', 'a')]);

        self::assertSame([FilterIssueKind::Broken], self::kinds($inspection, 1));
        self::assertSame('raw', $inspection->forRow(1)[0]->reason);
    }

    public function testAConditionErrorIsAProgrammingError(): void
    {
        $inspection = $this->inspect([self::filterModel(1, 'errors', 'a')]);

        self::assertSame([FilterIssueKind::ProgrammingError], self::kinds($inspection, 1));
        self::assertSame('bug', $inspection->forRow(1)[0]->reason);
        self::assertSame(1, $inspection->count(FilterIssueKind::ProgrammingError));
    }

    public function testAConditionErrorEscapesInDebugMode(): void
    {
        $this->expectException(\Error::class);

        $this->inspect([self::filterModel(1, 'errors', 'a')], debug: true);
    }

    public function testDescribesAFilterWithoutControlAndValue(): void
    {
        $inspection = $this->inspect([self::filterModel(1, 'ineffective', 'a')]);

        self::assertSame([FilterIssueKind::Ineffective], self::kinds($inspection, 1));
        self::assertSame('stub.ineffective', $inspection->forRow(1)[0]->reason);
        self::assertSame(1, $inspection->count(FilterIssueKind::Ineffective));
    }

    public function testEffectiveFiltersAreNotIneffective(): void
    {
        $inspection = $this->inspect([
            self::filterModel(1, 'ineffective', 'a', row: ['value' => '1']),
            self::filterModel(2, 'ineffective', 'b', row: ['control' => 'flare_checkbox']),
        ]);

        self::assertEquals(new ListInspection(), $inspection);
    }

    public function testUnpublishedIneffectiveFiltersDoNotCount(): void
    {
        $inspection = $this->inspect([self::filterModel(1, 'ineffective', 'a', published: false)]);

        self::assertSame([FilterIssueKind::Ineffective], self::kinds($inspection, 1));
        self::assertSame(0, $inspection->count(FilterIssueKind::Ineffective));
    }

    public function testFiltersOfTheDriverCountWithoutARow(): void
    {
        $inline = new FilterCompound(
            element: new ElementBinding(new ThrowingElement(), 'throws', new ComponentConfig(), null),
            alias: 'inline',
        );

        $inspection = $this->inspect(
            [self::filterModel(1, 'ok', 'a')],
            static fn (array $filters): ListCompound => self::list($filters + ['inline' => $inline]),
        );

        self::assertSame([], $inspection->rows);
        self::assertSame(1, $inspection->count(FilterIssueKind::Broken));
    }

    /**
     * @dataProvider provideOutputsOfNowhere
     */
    public function testAnExclusiveFilterWithoutOutputIsIneffective(string $outputs): void
    {
        $inspection = $this->inspect([
            self::filterModel(1, 'ok', 'a', row: ['exclusive' => '1', 'outputs' => $outputs]),
        ]);

        self::assertSame([FilterIssueKind::Ineffective], self::kinds($inspection, 1));
        self::assertSame('filter.info.ineffective.exclusive_without_output', $inspection->forRow(1)[0]->reason);
        self::assertSame(1, $inspection->count(FilterIssueKind::Ineffective));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function provideOutputsOfNowhere(): iterable
    {
        yield 'no output' => [''];
        yield 'only unknown outputs' => [\serialize(['sitemap', 'gone'])];
    }

    public function testAnExclusiveFilterWithAnOutputIsFine(): void
    {
        $inspection = $this->inspect([
            self::filterModel(1, 'ok', 'a', row: ['exclusive' => '1', 'outputs' => \serialize(['list_view'])]),
        ]);

        self::assertEquals(new ListInspection(), $inspection);
    }

    public function testARowlessFilterWithTwoIssuesOfOneKindCountsOnce(): void
    {
        $inline = new FilterCompound(
            element: new ElementBinding(new ThrowingElement(), 'throws', new ComponentConfig(), null),
            alias: 'inline',
            control: new ControlBinding(new UnbuildableControl(), 'unbuildable', new ComponentConfig()),
        );

        $inspection = $this->inspect(
            [self::filterModel(1, 'ok', 'a')],
            static fn (array $filters): ListCompound => self::list($filters + ['inline' => $inline]),
        );

        self::assertSame([], $inspection->rows);
        self::assertSame(1, $inspection->count(FilterIssueKind::Broken));
    }

    public function testOnlyTheFirstOfADuplicateGroupEntersTheList(): void
    {
        $received = null;

        $inspection = $this->inspect(
            [
                self::filterModel(1, 'ok', 'dup'),
                self::filterModel(2, 'throws', 'dup'),
                self::filterModel(3, 'ok', 'b', published: false),
            ],
            static function (array $filters) use (&$received): ListCompound {
                $received = $filters;

                return self::list($filters);
            },
        );

        self::assertIsArray($received);
        self::assertSame(['dup'], \array_keys($received));
        self::assertSame('tl_flare_filter.1', $received['dup']->source);
        // The later duplicate is still checked, with the built list.
        self::assertSame([FilterIssueKind::DuplicateAlias, FilterIssueKind::Broken], self::kinds($inspection, 2));
    }

    public function testWithoutAListRowIssuesAreStillReported(): void
    {
        $inspection = $this->inspect(
            [
                self::filterModel(1, 'gone', 'a'),
                self::filterModel(2, 'ok', 'dup'),
                self::filterModel(3, 'ok', 'dup'),
                self::filterModel(4, 'ineffective', 'c'),
                self::filterModel(5, 'throws', 'd'),
            ],
            static fn (): ListCompound => throw new FlareException('No list driver found for type "gone"'),
        );

        self::assertSame([FilterIssueKind::Broken], self::kinds($inspection, 1));
        self::assertSame([FilterIssueKind::DuplicateAlias], self::kinds($inspection, 2));
        self::assertSame([FilterIssueKind::DuplicateAlias], self::kinds($inspection, 3));
        self::assertSame([FilterIssueKind::Ineffective], self::kinds($inspection, 4));
        self::assertSame([], $inspection->forRow(5), 'no conditions are built without a list');
        self::assertSame(0, $inspection->count(FilterIssueKind::ProgrammingError));
    }

    public function testAListBuildErrorIsAListLevelProgrammingError(): void
    {
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::once())->method('critical');

        $inspection = $this->inspect(
            [self::filterModel(1, 'ok', 'a')],
            static fn (): ListCompound => throw new \Error('driver bug'),
            logger: $logger,
        );

        self::assertSame([], $inspection->rows);
        self::assertSame(1, $inspection->count(FilterIssueKind::ProgrammingError));
    }

    public function testListBuildErrorsEscapeInDebugMode(): void
    {
        $this->expectException(\Error::class);

        $this->inspect(
            [self::filterModel(1, 'ok', 'a')],
            static fn (): ListCompound => throw new \Error('driver bug'),
            debug: true,
        );
    }

    public function testAReplacedFilterWithoutASourceKeepsItsRow(): void
    {
        $this->dropSources();

        $inspection = $this->inspect([
            self::filterModel(1, 'ineffective', 'a', published: false),
            self::filterModel(2, 'throws', 'b'),
        ]);

        self::assertSame([FilterIssueKind::Ineffective], self::kinds($inspection, 1));
        self::assertSame(0, $inspection->count(FilterIssueKind::Ineffective), 'an unpublished filter never counts');
        self::assertSame([FilterIssueKind::Broken], self::kinds($inspection, 2));
        self::assertSame(1, $inspection->count(FilterIssueKind::Broken));
    }

    public function testARowWithoutASourceIsCheckedBesideAFilterOfTheDriver(): void
    {
        $this->dropSources();

        $inline = new FilterCompound(
            element: new ElementBinding(new OkElement(), 'ok', new ComponentConfig(), null),
            alias: 'inline',
        );

        $inspection = $this->inspect(
            [self::filterModel(1, 'throws', 'a', published: false)],
            static fn (array $filters): ListCompound => self::list($filters + ['inline' => $inline]),
        );

        self::assertSame([FilterIssueKind::Broken], self::kinds($inspection, 1));
    }

    public function testInspectLoadsEverySavedRowAndBuildsTheListLikeTheRuntime(): void
    {
        $filters = $this->mockAdapter(['findBy']);
        $filters
            ->expects(self::once())
            ->method('findBy')
            ->with(['pid=?', 'tstamp>0'], [5], ['order' => 'sorting'])
            ->willReturn([
                self::filterModel(1, 'throws', 'a'),
                self::filterModel(2, 'ok', 'dup'),
                self::filterModel(3, 'ok', 'dup'),
            ]);

        $inspection = $this->createFilterInspector($this->mockContaoFramework([FilterModel::class => $filters]), $this->dispatcher)
            ->inspect(self::listModel(5));

        // Only a built list lets the conditions of row 1 be checked.
        self::assertSame([FilterIssueKind::Broken], self::kinds($inspection, 1));
        self::assertSame([FilterIssueKind::DuplicateAlias], self::kinds($inspection, 2));
        self::assertSame(['dup'], $inspection->blockingAliases);
    }

    public function testAListWithoutRowsHasNoIssues(): void
    {
        $filters = $this->mockConfiguredAdapter(['findBy' => null]);

        $inspection = $this->createFilterInspector($this->mockContaoFramework([FilterModel::class => $filters]), $this->dispatcher)
            ->inspect(self::listModel(5));

        self::assertEquals(new ListInspection(), $inspection);
    }

    public function testInspectionsAreMemoizedPerListUntilReset(): void
    {
        $filters = $this->mockAdapter(['findBy']);
        $filters->expects(self::exactly(3))->method('findBy')->willReturn([self::filterModel(1, 'ok', 'a')]);

        $inspector = $this->createFilterInspector($this->mockContaoFramework([FilterModel::class => $filters]), $this->dispatcher);

        $inspector->inspect(self::listModel(5));
        $inspector->inspect(self::listModel(5));
        $inspector->inspect(self::listModel(6));
        $inspector->reset();
        $inspector->inspect(self::listModel(5));
    }

    public function testTheEventIsDispatchedOncePerSavedRow(): void
    {
        $this->recordInspectionEvents();
        $models = [
            self::filterModel(3, 'ok', 'a'),
            self::filterModel(1, 'ok', 'b', published: false),
            self::filterModel(2, 'ok', 'c'),
        ];

        $this->inspect($models);

        self::assertCount(3, $this->events);

        foreach ($models as $i => $model) {
            self::assertSame($model, $this->events[$i]->model);
        }
    }

    public function testTheEventCarriesNullsWhenNothingCouldBeBuilt(): void
    {
        $this->recordInspectionEvents();

        $this->inspect([self::filterModel(1, 'gone', 'a'), self::filterModel(2, 'ok', 'b')]);

        self::assertNull($this->events[0]->filter);
        self::assertNotNull($this->events[0]->list);
        self::assertNotNull($this->events[1]->filter);

        $this->events = [];

        $this->inspect(
            [self::filterModel(1, 'ok', 'a'), self::filterModel(2, 'ok', 'b')],
            static fn (): ListCompound => throw new FlareException('No list driver found for type "gone"'),
        );

        self::assertCount(2, $this->events);

        foreach ($this->events as $event)
        {
            self::assertNull($event->list);
            self::assertNotNull($event->filter, 'the row\'s own filter without a list');
        }
    }

    public function testTheEventCarriesTheIssuesFoundSoFar(): void
    {
        $this->recordInspectionEvents();

        $this->inspect([self::filterModel(1, 'throws', 'a'), self::filterModel(2, 'ok', 'b')]);

        self::assertSame([FilterIssueKind::Broken], \array_map(
            static fn (FilterIssue $issue): FilterIssueKind => $issue->kind,
            $this->events[0]->issues,
        ));
        self::assertSame('broken', $this->events[0]->issues[0]->reason);
        self::assertSame([], $this->events[1]->issues);
    }

    public function testRowlessFiltersGetNoEvent(): void
    {
        $this->recordInspectionEvents();

        $inline = new FilterCompound(
            element: new ElementBinding(new OkElement(), 'ok', new ComponentConfig(), null),
            alias: 'inline',
        );

        $this->inspect(
            [self::filterModel(1, 'ok', 'a')],
            static fn (array $filters): ListCompound => self::list($filters + ['inline' => $inline]),
        );

        self::assertCount(1, $this->events);
        self::assertSame('a', $this->events[0]->filter?->alias);
    }

    public function testTheEventCarriesTheFilterAsTheListHasIt(): void
    {
        $replacement = null;

        $this->dispatcher->addListener(
            ListDriverBuildListEvent::class,
            static function (ListDriverBuildListEvent $event) use (&$replacement): void {
                $filter = $event->builder->getFilter('a');
                self::assertNotNull($filter);

                $replacement = $filter->withOutputs([Output::ListView]);
                $event->builder->removeFilter('a')->addFilter($replacement, 'a');
            },
        );

        $this->recordInspectionEvents();

        $filters = $this->mockConfiguredAdapter(['findBy' => [self::filterModel(1, 'ok', 'a')]]);

        $this->createFilterInspector($this->mockContaoFramework([FilterModel::class => $filters]), $this->dispatcher)
            ->inspect(self::listModel(5));

        self::assertCount(1, $this->events);
        self::assertNotNull($replacement);
        self::assertSame($replacement, $this->events[0]->filter);
        self::assertSame($replacement, $this->events[0]->list?->filters['a']);
    }

    public function testWarningsLandOnTheRowFormAndOverview(): void
    {
        $this->dispatcher->addListener(
            FilterInspectionEvent::class,
            static function (FilterInspectionEvent $event): void {
                if ($event->model->id === 1)
                {
                    $event->addWarning('first hint', 'opacity');
                    $event->addWarning('second hint', 'eye');
                }
            },
        );

        $inspection = $this->inspect([self::filterModel(1, 'ok', 'a'), self::filterModel(2, 'ok', 'b')]);

        self::assertEquals([
            new FilterIssue(FilterIssueKind::Warning, 'first hint', true, 'opacity'),
            new FilterIssue(FilterIssueKind::Warning, 'second hint', true, 'eye'),
        ], $inspection->forRow(1));
        self::assertSame([], $inspection->forRow(2));
        self::assertSame(1, $inspection->count(FilterIssueKind::Warning));
    }

    public function testAListenerExceptionIsAProgrammingError(): void
    {
        $this->dispatcher->addListener(
            FilterInspectionEvent::class,
            static function (FilterInspectionEvent $event): void {
                if ($event->model->id === 1) {
                    throw new \RuntimeException('A bug in the inspection listener.');
                }
            },
        );

        $inspection = $this->inspect([self::filterModel(1, 'ok', 'a'), self::filterModel(2, 'ok', 'b')]);

        self::assertSame([FilterIssueKind::ProgrammingError], self::kinds($inspection, 1));
        self::assertSame('A bug in the inspection listener.', $inspection->forRow(1)[0]->reason);
        self::assertSame([], $inspection->forRow(2));
    }

    public function testAListenerErrorIsAProgrammingErrorOutsideDebugMode(): void
    {
        $this->dispatcher->addListener(FilterInspectionEvent::class, static function (): void {
            throw new \Error('inspection bug');
        });

        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::once())->method('critical');

        $inspection = $this->inspect([self::filterModel(1, 'ok', 'a')], logger: $logger);

        self::assertSame([FilterIssueKind::ProgrammingError], self::kinds($inspection, 1));
        self::assertSame('inspection bug', $inspection->forRow(1)[0]->reason);

        $this->expectException(\Error::class);

        $this->inspect([self::filterModel(1, 'ok', 'a')], debug: true);
    }

    private function dropSources(): void
    {
        $this->dispatcher->addListener(FilterCollectedEvent::class, static function (FilterCollectedEvent $event): void {
            $event->filter = new FilterCompound(element: $event->filter->element, alias: $event->filter->alias);
        });
    }

    /**
     * Records every FilterInspectionEvent dispatched from now on in {@see $events}, in order.
     */
    private function recordInspectionEvents(): void
    {
        $this->dispatcher->addListener(FilterInspectionEvent::class, function (FilterInspectionEvent $event): void {
            $this->events[] = $event;
        });
    }

    private function throwErrorFor(int $id): void
    {
        $this->dispatcher->addListener(FilterCollectedEvent::class, static function (FilterCollectedEvent $event) use ($id): void {
            if ($event->model->id === $id) {
                throw new \Error('bug');
            }
        });
    }

    /**
     * @param list<FilterModel> $models
     * @param (\Closure(array<string, FilterCompound>): ListCompound)|null $buildList
     */
    private function inspect(
        array            $models,
        ?\Closure        $buildList = null,
        bool             $debug = false,
        ?LoggerInterface $logger = null,
    ): ListInspection {
        $framework = $this->mockContaoFramework([FilterModel::class => $this->mockFilterModelAdapter([])]);

        return $this->createFilterInspector($framework, $this->dispatcher, $debug, $logger)->inspectModels(
            $models,
            $buildList ?? static fn (array $filters): ListCompound => self::list($filters),
        );
    }

    /**
     * @param array<string, FilterCompound> $filters
     */
    private static function list(array $filters = []): ListCompound
    {
        $driver = new class implements ListDriverInterface {
            public function resolveDcTable(string $type, array $config, array $attributes): string
            {
                return 'tl_test';
            }
        };

        return new ListCompound(driver: $driver, type: 'test_list', dc: 'tl_test', filters: $filters);
    }

    /**
     * @return list<FilterIssueKind>
     */
    private static function kinds(ListInspection $inspection, int $id): array
    {
        return \array_map(static fn (FilterIssue $issue): FilterIssueKind => $issue->kind, $inspection->forRow($id));
    }
}
