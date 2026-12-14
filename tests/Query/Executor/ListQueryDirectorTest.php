<?php

declare(strict_types=1);

namespace HeimrichHannot\FlareBundle\Tests\Query\Executor;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Query\Expression\ExpressionBuilder;
use HeimrichHannot\FlareBundle\Config\ComponentConfig;
use HeimrichHannot\FlareBundle\DependencyInjection\Attribute\AsFilterElement;
use HeimrichHannot\FlareBundle\Engine\Intent\AggregationIntent;
use HeimrichHannot\FlareBundle\Engine\Intent\IntentInterface;
use HeimrichHannot\FlareBundle\Engine\Intent\ValidationIntent;
use HeimrichHannot\FlareBundle\Event\ModifyListQueryStructEvent;
use HeimrichHannot\FlareBundle\Exception\AbortFilteringException;
use HeimrichHannot\FlareBundle\Exception\FilterException;
use HeimrichHannot\FlareBundle\Exception\UndefinedConfigKeyError;
use HeimrichHannot\FlareBundle\Filter\ControlBinding;
use HeimrichHannot\FlareBundle\Filter\Control\FilterControlInterface;
use HeimrichHannot\FlareBundle\Filter\ControlContext;
use HeimrichHannot\FlareBundle\Filter\ElementBinding;
use HeimrichHannot\FlareBundle\Filter\Element\FilterElementInterface;
use HeimrichHannot\FlareBundle\Filter\ElementContext;
use HeimrichHannot\FlareBundle\Filter\FilterCompound;
use HeimrichHannot\FlareBundle\Filter\FilterEffectBuilderInterface;
use HeimrichHannot\FlareBundle\Filter\Predicate\BooleanPredicate;
use HeimrichHannot\FlareBundle\Filter\Value\BoolValue;
use HeimrichHannot\FlareBundle\Filter\Value\ValueInterface;
use HeimrichHannot\FlareBundle\Form\FilterFormBuilderInterface;
use HeimrichHannot\FlareBundle\List\Driver\ListDriverInterface;
use HeimrichHannot\FlareBundle\List\FilterFailure;
use HeimrichHannot\FlareBundle\List\ListCompound;
use HeimrichHannot\FlareBundle\Query\Executor\FilterInvoker;
use HeimrichHannot\FlareBundle\Query\Executor\ListQueryDirector;
use HeimrichHannot\FlareBundle\Query\Factory\FilterQueryBuilderFactory;
use HeimrichHannot\FlareBundle\Query\Factory\ListExecutionContextFactory;
use HeimrichHannot\FlareBundle\Query\Factory\QueryBuilderFactory;
use HeimrichHannot\FlareBundle\Query\FilterInvocation;
use HeimrichHannot\FlareBundle\Query\ListQueryConfig;
use HeimrichHannot\FlareBundle\Registry\FilterElementRegistry;
use HeimrichHannot\FlareBundle\Tests\Filter\BuildsFilterEffectsTrait;
use PHPUnit\Framework\TestCase;
use Psr\Log\AbstractLogger;
use Symfony\Component\EventDispatcher\EventDispatcher;
use Symfony\Component\Validator\Validator\ValidatorInterface;

/**
 * Covers which value a filter is invoked with and how a failing filter fails by its role.
 */
final class ListQueryDirectorTest extends TestCase
{
    use BuildsFilterEffectsTrait;

    /** @var list<array{string, string}> */
    private array $logs = [];

    public function testInitialValueIsIgnoredWithoutAFormValueMap(): void
    {
        $spy = new DirectorSpyElement();
        $filter = $this->filter($spy, control: new DirectorStubControl(), value: new BoolValue(true));

        $this->invoke([$filter], new ValidationIntent(), filterValues: []);

        self::assertSame(1, $spy->calls);
        self::assertNull($spy->received);
    }

    public function testFormValueMapWinsForControlledFilters(): void
    {
        $spy = new DirectorSpyElement();
        $filter = $this->filter($spy, control: new DirectorStubControl(), value: new BoolValue(true));
        $submitted = new BoolValue(false);

        $this->invoke([$filter], new AggregationIntent(), filterValues: ['f' => $submitted]);
        self::assertSame($submitted, $spy->received);

        // An emptied submission clears the filter instead of falling back to the initial value.
        $this->invoke([$filter], new AggregationIntent(), filterValues: ['f' => null]);
        self::assertNull($spy->received);
    }

    public function testFixedValueAppliesInValidation(): void
    {
        $spy = new DirectorSpyElement();
        $fixed = new BoolValue(true);
        $filter = $this->filter($spy, value: $fixed);

        $this->invoke([$filter], new ValidationIntent(), filterValues: ['f' => new BoolValue(false)]);

        self::assertSame($fixed, $spy->received);
    }

    public function testControlledFilterFailingWithItsValueDropsOnlyTheValue(): void
    {
        $element = new DirectorValueRejectingElement();
        $next = new DirectorSpyElement();
        $filters = [
            $this->filter($element, alias: 'broken', control: new DirectorStubControl()),
            $this->filter($next, alias: 'next', value: new BoolValue(true)),
        ];

        $invocations = $this->invoke($filters, new ValidationIntent(), ['broken' => new BoolValue(true)]);

        self::assertSame([true, false], $element->calledWithValue, 'Retried once without the value.');
        self::assertCount(2, $invocations, 'One invocation per filter.');
        self::assertCount(1, $invocations[0]->conditions, 'The config-bound predicate of the retry applies.');
        self::assertSame(1, $next->calls, 'The filters after it still run.');
        self::assertCount(1, $this->logs);
        self::assertSame('warning', $this->logs[0][0]);
        self::assertStringContainsString('value rejected', $this->logs[0][1]);
    }

    public function testControlledFilterFailingWithoutAValueFailsTheList(): void
    {
        $filter = $this->filter(new DirectorFailingElement(), alias: 'broken', control: new DirectorStubControl());

        $this->expectException(FilterException::class);
        $this->expectExceptionMessage('broken element');

        $this->invoke([$filter], new AggregationIntent(), ['broken' => new BoolValue(true)]);
    }

    public function testControlledFilterFailingWithANullValueFailsTheList(): void
    {
        $filter = $this->filter(new DirectorFailingElement(), alias: 'broken', control: new DirectorStubControl());

        $this->expectException(FilterException::class);

        $this->invoke([$filter], new AggregationIntent());
    }

    public function testUndefinedConfigKeyEscapesWithoutRetry(): void
    {
        $element = new DirectorTypoElement();
        $filter = $this->filter($element, control: new DirectorStubControl());

        try
        {
            $this->invoke([$filter], new ValidationIntent(), ['f' => new BoolValue(true)]);
            self::fail('Expected an UndefinedConfigKeyError.');
        }
        catch (UndefinedConfigKeyError $e)
        {
            self::assertSame('typo', $e->key);
        }

        self::assertSame(1, $element->calls, 'Not retried without the value.');
        self::assertSame([], $this->logs);
    }

    public function testErrorsEscapeUnwrapped(): void
    {
        $filter = $this->filter(new DirectorErroringElement(), control: new DirectorStubControl());

        $this->expectException(\TypeError::class);

        $this->invoke([$filter], new AggregationIntent(), ['f' => new BoolValue(true)]);
    }

    public function testOtherExceptionsBecomeFilterExceptions(): void
    {
        $filter = $this->filter(new DirectorThrowingElement(), source: 'tl_flare_filter.9');

        try
        {
            $this->invoke([$filter], new AggregationIntent());
            self::fail('A failing filter without a control must fail the list.');
        }
        catch (FilterException $e)
        {
            self::assertInstanceOf(\RuntimeException::class, $e->getPrevious());
            self::assertSame('tl_flare_filter.9', $e->getSource());
        }
    }

    public function testFailingFixedFilterFailsTheList(): void
    {
        $filter = $this->filter(new DirectorFailingElement(), alias: 'broken', source: 'tl_flare_filter.7');

        try
        {
            $this->invoke([$filter], new AggregationIntent());
            self::fail('A failing filter without a control must fail the list.');
        }
        catch (FilterException $e)
        {
            self::assertStringContainsString('broken element', $e->getMessage());
            self::assertSame('tl_flare_filter.7', $e->getSource());
            self::assertSame([], $this->logs);
        }
    }

    public function testListFailuresFailTheQueryBeforeAnyFilterRuns(): void
    {
        $spy = new DirectorSpyElement();
        $list = $this->list([$this->filter($spy)])->withFailure(
            new FilterFailure('tl_flare_filter.3', 'tl_flare_filter.3: broken config'),
        );

        try
        {
            $this->createDirector()->createQueryBuilder(new ListQueryConfig(
                list: $list,
                intent: new AggregationIntent(),
                filterValues: [],
            ));
            self::fail('A list with failures must not be queried.');
        }
        catch (FilterException $e)
        {
            self::assertStringContainsString('tl_flare_filter.3: broken config', $e->getMessage());
            self::assertSame(0, $spy->calls);
        }
    }

    public function testAStaleTargetFailsAControlledFilterAlsoOnTheRetry(): void
    {
        $element = new DirectorSpyElement();
        $filter = $this->filter($element, control: new DirectorStubControl(), targetAlias: 'gone');

        try
        {
            $this->invoke([$filter], new AggregationIntent(), ['f' => new BoolValue(true)], targeted: true);
            self::fail('A stale target must fail the list.');
        }
        catch (FilterException $e)
        {
            self::assertSame('The target alias "gone" is not a table of this list.', $e->getPrevious()?->getMessage());
        }

        self::assertSame(0, $element->calls);
        self::assertSame([], $this->logs, 'No warning: the value was not the cause.');
    }

    public function testAnAbortingFilterStillStopsTheInvocation(): void
    {
        $filters = [
            $this->filter(new DirectorAbortingElement(), alias: 'aborting'),
            $this->filter(new DirectorSpyElement(), alias: 'after'),
        ];

        $this->expectException(AbortFilteringException::class);

        $this->invoke($filters, new AggregationIntent());
    }

    public function testTheQueryTakesTheConditionsPrefixedByFilterAndProposition(): void
    {
        $element = new DirectorTwoPredicatesElement();
        $filters = [$this->filter(new DirectorSpyElement(), alias: 'first'), $this->filter($element, alias: 'second')];
        $dispatcher = new EventDispatcher();
        $queries = [];
        $dispatcher->addListener(
            ModifyListQueryStructEvent::class,
            static function (ModifyListQueryStructEvent $event) use (&$queries): void {
                $queries = $event->filterQueries;

                // The query itself is not under test here: stop before it is built.
                throw new AbortFilteringException();
            },
        );

        $this->createDirector($dispatcher)->createQueryBuilder(new ListQueryConfig(
            list: $this->list($filters),
            intent: new AggregationIntent(),
            filterValues: [],
        ));

        self::assertCount(2, $queries);
        self::assertSame(['_2_1_val', '_2_2_val'], [
            \array_key_first($queries[0]->getParams()),
            \array_key_first($queries[1]->getParams()),
        ]);
    }

    public function testAbortedFilterStillYieldsNoQuery(): void
    {
        $filter = $this->filter(new DirectorAbortingElement(), control: new DirectorStubControl());

        $qb = $this->createDirector()->createQueryBuilder(new ListQueryConfig(
            list: $this->list([$filter]),
            intent: new AggregationIntent(),
            filterValues: [],
        ));

        self::assertNull($qb);
    }

    /**
     * @param list<FilterCompound> $filters
     * @param array<string, ?ValueInterface> $filterValues
     * @param bool $targeted Whether the test element type honours the filter's target alias.
     *
     * @return list<FilterInvocation>
     */
    private function invoke(
        array           $filters,
        IntentInterface $intent,
        array           $filterValues = [],
        bool            $targeted = false,
    ): array {
        return $this->createDirector(targeted: $targeted)->invokeFilters(new ListQueryConfig(
            list: $this->list($filters),
            intent: $intent,
            filterValues: $filterValues,
        ));
    }

    private function filter(
        FilterElementInterface  $element,
        string                  $alias = 'f',
        ?FilterControlInterface $control = null,
        ?ValueInterface         $value = null,
        ?string                 $source = null,
        ?string                 $targetAlias = null,
    ): FilterCompound {
        return new FilterCompound(
            element: new ElementBinding($element, 'test_element', new ComponentConfig([]), BoolValue::class),
            alias: $alias,
            control: $control !== null ? new ControlBinding($control, $control::class, new ComponentConfig([])) : null,
            value: $value,
            targetAlias: $targetAlias,
            source: $source,
        );
    }

    /**
     * @param list<FilterCompound> $filters
     */
    private function list(array $filters): ListCompound
    {
        $driver = new class implements ListDriverInterface {
            public function resolveDcTable(string $type, array $config, array $attributes): string
            {
                return 'tl_test';
            }
        };

        $keyed = [];
        foreach ($filters as $filter) {
            $keyed[$filter->alias] = $filter;
        }

        return new ListCompound(driver: $driver, type: 'test_list', dc: 'tl_test', filters: $keyed);
    }

    private function targetedRegistry(): FilterElementRegistry
    {
        $registry = new FilterElementRegistry();
        $attribute = new AsFilterElement(type: 'test_element', isTargeted: true);

        return $registry->add(new DirectorSpyElement(), $attribute, 'test_element');
    }

    private function createDirector(?EventDispatcher $dispatcher = null, bool $targeted = false): ListQueryDirector
    {
        $connection = $this->createMock(Connection::class);
        $connection->method('quoteIdentifier')->willReturnArgument(0);
        $connection->method('createExpressionBuilder')->willReturn(new ExpressionBuilder($connection));
        $dispatcher ??= new EventDispatcher();
        $registry = $targeted ? $this->targetedRegistry() : null;

        $logs = &$this->logs;
        $logger = new class ($logs) extends AbstractLogger {
            public function __construct(private array &$logs) {}

            public function log($level, $message, array $context = []): void
            {
                $this->logs[] = [(string) $level, (string) $message];
            }
        };

        return new ListQueryDirector(
            eventDispatcher: $dispatcher,
            filterInvoker: new FilterInvoker(
                $this->createFilterEffectFactory($registry),
                new FilterQueryBuilderFactory($connection),
            ),
            listExecutionContextFactory: new ListExecutionContextFactory($dispatcher),
            queryBuilderFactory: new QueryBuilderFactory($this->createMock(ValidatorInterface::class), $connection),
            logger: $logger,
        );
    }
}

/**
 * Records the value it is invoked with and contributes no predicate.
 */
class DirectorSpyElement implements FilterElementInterface
{
    public ?ValueInterface $received = null;
    public int $calls = 0;

    public function buildEffect(
        FilterEffectBuilderInterface $builder,
        ElementContext               $context,
        ?ValueInterface              $value,
    ): void {
        $this->received = $value;
        ++$this->calls;
    }
}

class DirectorFailingElement implements FilterElementInterface
{
    public function buildEffect(
        FilterEffectBuilderInterface $builder,
        ElementContext               $context,
        ?ValueInterface              $value,
    ): void {
        throw new FilterException('broken element');
    }
}

/**
 * Rejects any value; without a value it applies its config-bound predicate.
 */
class DirectorValueRejectingElement implements FilterElementInterface
{
    /** @var list<bool> Whether each call received a value. */
    public array $calledWithValue = [];

    public function buildEffect(
        FilterEffectBuilderInterface $builder,
        ElementContext               $context,
        ?ValueInterface              $value,
    ): void {
        $this->calledWithValue[] = $value !== null;

        if ($value !== null) {
            throw new FilterException('value rejected');
        }

        $builder->addPredicate(BooleanPredicate::class, ['field' => 'published', 'value' => true]);
    }
}

/**
 * Contributes two predicate calls.
 */
class DirectorTwoPredicatesElement implements FilterElementInterface
{
    public function buildEffect(
        FilterEffectBuilderInterface $builder,
        ElementContext               $context,
        ?ValueInterface              $value,
    ): void {
        $builder->addPredicate(BooleanPredicate::class, ['field' => 'published', 'value' => true]);
        $builder->addPredicate(BooleanPredicate::class, ['field' => 'featured', 'value' => true]);
    }
}

class DirectorTypoElement implements FilterElementInterface
{
    public int $calls = 0;

    public function buildEffect(
        FilterEffectBuilderInterface $builder,
        ElementContext               $context,
        ?ValueInterface              $value,
    ): void {
        ++$this->calls;

        if ($value !== null) {
            $context->get('typo');
        }
    }
}

class DirectorErroringElement implements FilterElementInterface
{
    public function buildEffect(
        FilterEffectBuilderInterface $builder,
        ElementContext               $context,
        ?ValueInterface              $value,
    ): void {
        throw new \TypeError('programming error');
    }
}

class DirectorThrowingElement implements FilterElementInterface
{
    public function buildEffect(
        FilterEffectBuilderInterface $builder,
        ElementContext               $context,
        ?ValueInterface              $value,
    ): void {
        throw new \RuntimeException('unexpected');
    }
}

class DirectorAbortingElement implements FilterElementInterface
{
    public function buildEffect(
        FilterEffectBuilderInterface $builder,
        ElementContext               $context,
        ?ValueInterface              $value,
    ): void {
        $builder->abort();
    }
}

class DirectorStubControl implements FilterControlInterface
{
    public function buildForm(FilterFormBuilderInterface $builder, ControlContext $context): void {}

    public function decode(mixed $data, ControlContext $context): ?BoolValue
    {
        return BoolValue::tryFrom($data);
    }

    public function hydrate(?ValueInterface $value, ControlContext $context): mixed
    {
        return $value instanceof BoolValue ? $value->state : null;
    }
}
