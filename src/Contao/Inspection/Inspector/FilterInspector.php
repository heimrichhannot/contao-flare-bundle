<?php

declare(strict_types=1);

namespace HeimrichHannot\FlareBundle\Contao\Inspection\Inspector;

use Contao\CoreBundle\Framework\ContaoFramework;
use HeimrichHannot\FlareBundle\Contract\FilterElement\IneffectiveFilterContract;
use HeimrichHannot\FlareBundle\Contao\Inspection\FilterIssueKind;
use HeimrichHannot\FlareBundle\Contao\Inspection\InspectedRows;
use HeimrichHannot\FlareBundle\Contao\Inspection\ListInspection;
use HeimrichHannot\FlareBundle\Event\FilterCollectedEvent;
use HeimrichHannot\FlareBundle\Event\FilterControlBuildFormEvent;
use HeimrichHannot\FlareBundle\Event\FilterInspectionEvent;
use HeimrichHannot\FlareBundle\Exception\AbortFilteringException;
use HeimrichHannot\FlareBundle\Exception\FilterException;
use HeimrichHannot\FlareBundle\Exception\FlareException;
use HeimrichHannot\FlareBundle\Filter\ControlContext;
use HeimrichHannot\FlareBundle\Filter\ElementContext;
use HeimrichHannot\FlareBundle\Contao\Factory\FilterCompoundFactory;
use HeimrichHannot\FlareBundle\Filter\FilterCompound;
use HeimrichHannot\FlareBundle\Form\Factory\FilterFormBuilderFactory;
use HeimrichHannot\FlareBundle\List\Factory\ListCompoundBuilderFactory;
use HeimrichHannot\FlareBundle\List\FilterFailure;
use HeimrichHannot\FlareBundle\List\ListCompound;
use HeimrichHannot\FlareBundle\Model\FilterModel;
use HeimrichHannot\FlareBundle\Model\ListModel;
use HeimrichHannot\FlareBundle\Query\Executor\FilterInvoker;
use Psr\Log\LoggerInterface;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;
use Symfony\Contracts\Service\ResetInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Finds the issues of a list's filters for the backend's filter list, filter overview and filter edit form, of five
 * kinds ({@see FilterIssueKind}): every saved filter row is inspected, published or not, and keeps every issue found,
 * also several of one kind; only published rows and filters without a row (added by the list driver or a listener)
 * count toward the overview messages, once per kind. After its own checks, it dispatches a {@see FilterInspectionEvent}
 * per saved row, whose listeners add warnings.
 *
 * Outside debug mode, an \Error thrown while building or checking a filter is caught, logged as critical and reported
 * as a programming error, so the editor can still reach the filter; in debug mode it escapes. This is the only place
 * the bundle catches \Error; the frontend still fails the request.
 *
 * Cost: a list is inspected as a whole, once per request (see {@see inspect()}), on every backend view that shows its
 * filter issues — the filter overview, the filter rows and a filter's edit form. Each filter's conditions are built,
 * and each controlled filter's form, which loads its choices: about the work of one frontend view of the list. A
 * field value choice reads the distinct values of its column, a full scan on large tables. Accepted, so the backend
 * reports exactly what fails in the frontend.
 *
 * @internal
 */
final class FilterInspector implements ResetInterface
{
    /** @var array<int, ListInspection> By list id, for the request. */
    private array $inspections = [];

    public function __construct(
        private readonly EventDispatcherInterface   $eventDispatcher,
        private readonly FilterCompoundFactory      $filterCompoundFactory,
        private readonly FilterInvoker              $filterInvoker,
        private readonly FilterFormBuilderFactory   $filterFormBuilderFactory,
        private readonly ListCompoundBuilderFactory $listCompoundBuilderFactory,
        private readonly TranslatorInterface        $translator,
        private readonly LoggerInterface            $logger,
        private readonly ContaoFramework            $framework,
        private readonly bool                       $debug,
    ) {}

    public function inspect(ListModel $listModel): ListInspection
    {
        $id = (int) $listModel->id;

        return $this->inspections[$id] ??= $this->inspectModels(
            $this->framework->getAdapter(FilterModel::class)->findBy(['pid=?', 'tstamp>0'], [$id], ['order' => 'sorting'])
                ?? [],
            function (array $filters) use ($listModel): ListCompound {
                $builder = $this->listCompoundBuilderFactory->create(
                    driver: (string) $listModel->type,
                    model: $listModel,
                    source: "{$listModel::getTable()}.{$listModel->id}",
                );

                foreach ($filters as $alias => $filter) {
                    $builder->addFilter($filter, (string) $alias);
                }

                return $builder->build();
            },
        );
    }

    public function reset(): void
    {
        $this->inspections = [];
    }

    /**
     * @param iterable<FilterModel> $models Every saved filter row of the list, in sorting order.
     * @param \Closure(array<string, FilterCompound>): ListCompound $buildList Builds the list with the given row
     *   filters (keyed by alias) added, the way the runtime does.
     */
    public function inspectModels(iterable $models, \Closure $buildList): ListInspection
    {
        $rows = new InspectedRows();

        foreach ($models as $model)
        {
            $rows->add($model);

            if ($filter = $this->build($model, $rows)) {
                $rows->setFilter((int) $model->id, $filter);
            }
        }

        $this->markDuplicates($rows);

        $list = $this->buildList($buildList, $rows);
        $listFilters = $this->mapToRows($list, $rows);

        $this->checkFilters($list, $listFilters, $rows);
        $this->dispatchInspections($list, $listFilters, $rows);

        return $rows->toInspection();
    }

    /**
     * Builds the row's filter like the collector does, the FilterCollectedEvent included; an issue is recorded on the
     * row instead. A FlareException fails the list at runtime (broken); any other exception, which only a listener
     * can throw, fails the request (programming error).
     */
    private function build(FilterModel $model, InspectedRows $rows): ?FilterCompound
    {
        try
        {
            $filter = $this->filterCompoundFactory->create($model);

            return $this->eventDispatcher->dispatch(new FilterCollectedEvent($filter, $model))->filter;
        }
        catch (FlareException $e)
        {
            $rows->addIssue((int) $model->id, FilterIssueKind::Broken, self::reason($e));
        }
        catch (\Exception $e)
        {
            $rows->addIssue((int) $model->id, FilterIssueKind::ProgrammingError, self::reason($e));
        }
        catch (\Error $e)
        {
            $rows->addIssue(
                (int) $model->id,
                FilterIssueKind::ProgrammingError,
                $this->caught($e, "filter {$model::getTable()}.{$model->id}"),
            );
        }

        return null;
    }

    /**
     * Groups the rows by alias. Two or more published rows block the list: every row of the group is marked. With
     * one published row, only the unpublished ones are (they would block it once published); with none, no row is.
     */
    private function markDuplicates(InspectedRows $rows): void
    {
        foreach ($rows->aliasGroups() as $alias => $ids)
        {
            $published = \array_filter($ids, $rows->isPublished(...));

            if (\count($published) < 1) {
                continue;
            }

            if (\count($published) >= 2) {
                $rows->block((string) $alias);
            }

            foreach ($ids as $id)
            {
                if (\count($published) >= 2 || !$rows->isPublished($id)) {
                    $rows->addIssue($id, FilterIssueKind::DuplicateAlias, (string) $alias);
                }
            }
        }
    }

    /**
     * Builds the list the way the runtime does: with the published rows that could be built, the first per alias
     * only (the collector fails the list for any later one), so the driver's buildList() and its listeners see the
     * same filters. Null if the list cannot be built: an \Exception there is the list's problem, not a filter's (the
     * list driver reports its configuration); an \Error counts as a programming error without a row.
     *
     * @param \Closure(array<string, FilterCompound>): ListCompound $buildList
     */
    private function buildList(\Closure $buildList, InspectedRows $rows): ?ListCompound
    {
        $filters = [];

        foreach ($rows->getFilters() as $id => $filter)
        {
            if ($rows->isPublished($id)) {
                $filters[$filter->alias] ??= $filter;
            }
        }

        try
        {
            return $buildList($filters);
        }
        catch (\Exception)
        {
            return null;
        }
        catch (\Error $e)
        {
            $this->caught($e, 'the list');
            $rows->addIssue(null, FilterIssueKind::ProgrammingError, $e->getMessage());

            return null;
        }
    }

    /**
     * Each filter of the list with the row it belongs to: the row whose built filter it is (a FilterCollectedEvent
     * listener may have replaced it without a source), else the row its source names, else none (a filter the driver
     * or a listener added).
     *
     * @return list<array{FilterCompound, int|null}>
     */
    private function mapToRows(?ListCompound $list, InspectedRows $rows): array
    {
        $rowOf = [];

        foreach ($rows->getFilters() as $id => $filter) {
            $rowOf[\spl_object_id($filter)] = $id;
        }

        $mapped = [];

        foreach ($list->filters ?? [] as $filter) {
            $mapped[] = [$filter, $rowOf[\spl_object_id($filter)] ?? $rows->idOf($filter->source)];
        }

        return $mapped;
    }

    /**
     * Checks every filter of the list — its rows and the filters the driver or a listener added — and the rows that
     * are not part of it (unpublished rows, later duplicates), with the list as theirs. Without a list, only whether
     * each built row is effective.
     *
     * A row keeps every issue its checks find; a filter without a row reports each kind once, as {@see
     * InspectedRows::addIssue()} only counts it.
     *
     * @param list<array{FilterCompound, int|null}> $listFilters The list's filters with their rows ({@see
     *   mapToRows()}).
     */
    private function checkFilters(?ListCompound $list, array $listFilters, InspectedRows $rows): void
    {
        /** @var list<array{FilterCompound, int|null}> $filters Each filter to check with its row id. */
        $filters = $listFilters;
        $inList = [];

        foreach ($listFilters as [, $id])
        {
            if ($id !== null) {
                $inList[$id] = true;
            }
        }

        foreach ($rows->getFilters() as $id => $filter)
        {
            if (!isset($inList[$id])) {
                $filters[] = [$filter, $id];
            }
        }

        foreach ($list->failures ?? [] as $failure) {
            $rows->addIssue($rows->idOf($failure->source), FilterIssueKind::Broken, $failure->getReason());
        }

        foreach ($filters as [$filter, $id])
        {
            $checks = [
                $list ? $this->checkConditions($list, $filter) : null,
                $list && $filter->control !== null ? $this->checkForm($list, $filter) : null,
                $this->checkEffect($filter),
                $this->checkExclusive($filter),
            ];

            /** @var array<string, true> $found The kinds a filter without a row has reported. */
            $found = [];

            foreach ($checks as $issue)
            {
                if ($issue === null) {
                    continue;
                }

                [$kind, $reason] = $issue;

                if ($id === null)
                {
                    if (isset($found[$kind->value])) {
                        continue;
                    }

                    $found[$kind->value] = true;
                }

                $rows->addIssue($id, $kind, $reason);
            }
        }
    }

    /**
     * Dispatches a {@see FilterInspectionEvent} for every saved row, in sorting order, with the row's filter as the
     * list has it, else as built for the row alone, and adds each warning to the row. A listener's \Exception is a
     * programming error on the row; its \Error is caught outside debug mode only.
     *
     * @param list<array{FilterCompound, int|null}> $listFilters The list's filters with their rows ({@see
     *   mapToRows()}).
     */
    private function dispatchInspections(?ListCompound $list, array $listFilters, InspectedRows $rows): void
    {
        $filterOf = [];

        foreach ($listFilters as [$filter, $id])
        {
            if ($id !== null) {
                $filterOf[$id] ??= $filter;
            }
        }

        $built = $rows->getFilters();

        foreach ($rows->getModels() as $id => $model)
        {
            $event = new FilterInspectionEvent(
                model: $model,
                list: $list,
                filter: $filterOf[$id] ?? $built[$id] ?? null,
                issues: $rows->issuesOf($id),
            );

            try
            {
                $this->eventDispatcher->dispatch($event);
            }
            catch (\Exception $e)
            {
                $rows->addIssue($id, FilterIssueKind::ProgrammingError, self::reason($e));
            }
            catch (\Error $e)
            {
                $rows->addIssue(
                    $id,
                    FilterIssueKind::ProgrammingError,
                    $this->caught($e, "the inspection of filter {$model::getTable()}.{$id}"),
                );
            }

            foreach ($event->getWarnings() as $warning) {
                $rows->addIssue($id, FilterIssueKind::Warning, $warning['message'], $warning['icon']);
            }
        }
    }

    /**
     * Builds the filter's conditions with its default value: the fixed value without a control, none with one (with
     * a control, the list retries without the value). An abort ("matches nothing") is no issue. A filter that cannot
     * be built, whose conditions cannot be built, or that targets a table the list does not have (a stale target
     * alias) is broken.
     *
     * @return array{FilterIssueKind, string}|null
     */
    private function checkConditions(ListCompound $list, FilterCompound $filter): ?array
    {
        $value = $filter->control !== null ? null : $filter->value;

        try
        {
            $this->filterInvoker->invoke(new ElementContext($list, $filter), $value);
        }
        catch (AbortFilteringException)
        {
            return null;
        }
        catch (\Exception $e)
        {
            return [FilterIssueKind::Broken, self::reason($e)];
        }
        catch (\Error $e)
        {
            return [FilterIssueKind::ProgrammingError, $this->caught($e, self::describe($filter))];
        }

        return null;
    }

    /**
     * Builds the control's form the way the filter form does, the {@see FilterControlBuildFormEvent} included. A
     * control that cannot build its form fails the list (broken); any other exception of a listener fails the request
     * (programming error).
     *
     * @return array{FilterIssueKind, string}|null
     */
    private function checkForm(ListCompound $list, FilterCompound $filter): ?array
    {
        try
        {
            $this->filterFormBuilderFactory->create(new ControlContext($list, $filter));
        }
        catch (FilterException $e)
        {
            return [FilterIssueKind::Broken, self::reason($e)];
        }
        catch (\Exception $e)
        {
            return [FilterIssueKind::ProgrammingError, self::reason($e)];
        }
        catch (\Error $e)
        {
            return [FilterIssueKind::ProgrammingError, $this->caught($e, self::describe($filter))];
        }

        return null;
    }

    /**
     * Asks the filter's element why it restricts nothing ({@see IneffectiveFilterContract}); an \Exception there
     * is no answer.
     *
     * @return array{FilterIssueKind, string}|null
     */
    private function checkEffect(FilterCompound $filter): ?array
    {
        $element = $filter->element->component;

        if (!$element instanceof IneffectiveFilterContract) {
            return null;
        }

        try
        {
            $reason = $element->getIneffectiveReason($filter)?->trans($this->translator);
        }
        catch (\Exception)
        {
            return null;
        }
        catch (\Error $e)
        {
            return [FilterIssueKind::ProgrammingError, $this->caught($e, self::describe($filter))];
        }

        return $reason === null ? null : [FilterIssueKind::Ineffective, $reason];
    }

    /**
     * A filter exclusive to no output applies nowhere ({@see FilterCompound::$outputs}): it restricts nothing.
     *
     * @return array{FilterIssueKind, string}|null
     */
    private function checkExclusive(FilterCompound $filter): ?array
    {
        if ($filter->outputs !== []) {
            return null;
        }

        return [
            FilterIssueKind::Ineffective,
            $this->translator->trans('filter.info.ineffective.exclusive_without_output', [], 'flare'),
        ];
    }

    /**
     * Logs an \Error caught outside debug mode and returns its message; rethrows it in debug mode.
     */
    private function caught(\Error $error, string $subject): string
    {
        if ($this->debug) {
            throw $error;
        }

        $this->logger->critical(
            \sprintf('[FLARE] Programming error in %s: %s', $subject, $error->getMessage()),
            ['exception' => $error],
        );

        return $error->getMessage();
    }

    private static function describe(FilterCompound $filter): string
    {
        return $filter->source !== null ? "filter {$filter->source}" : "filter \"{$filter->alias}\"";
    }

    private static function reason(\Exception $exception): string
    {
        return (new FilterFailure(null, $exception->getMessage(), $exception))->getReason();
    }
}
