<?php

declare(strict_types=1);

namespace HeimrichHannot\FlareBundle\Tests\Query\Executor;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Query\Expression\ExpressionBuilder;
use HeimrichHannot\FlareBundle\DependencyInjection\Attribute\AsFilterElement;
use HeimrichHannot\FlareBundle\Exception\AbortFilteringException;
use HeimrichHannot\FlareBundle\Exception\FilterException;
use HeimrichHannot\FlareBundle\Filter\Element\FilterElementInterface;
use HeimrichHannot\FlareBundle\Filter\ElementContext;
use HeimrichHannot\FlareBundle\Filter\FilterCompound;
use HeimrichHannot\FlareBundle\Filter\FilterEffectBuilderInterface;
use HeimrichHannot\FlareBundle\Filter\Predicate\BooleanPredicate;
use HeimrichHannot\FlareBundle\Filter\Value\BoolValue;
use HeimrichHannot\FlareBundle\Filter\Value\ValueInterface;
use HeimrichHannot\FlareBundle\Query\Executor\FilterInvoker;
use HeimrichHannot\FlareBundle\Query\Factory\FilterQueryBuilderFactory;
use HeimrichHannot\FlareBundle\Registry\FilterElementRegistry;
use HeimrichHannot\FlareBundle\Tests\Filter\BuildsFilterEffectsTrait;
use PHPUnit\Framework\TestCase;

final class FilterInvokerTest extends TestCase
{
    use BuildsFilterEffectsTrait;

    private const STALE = 'The target alias "gone" is not a table of this list.';

    public function testReturnsTheEffectAndOneConditionsPerProposition(): void
    {
        $context = $this->context(static function (FilterEffectBuilderInterface $builder): void {
            $builder->addPredicate(BooleanPredicate::class, ['field' => 'published', 'value' => true]);
            $builder->addPredicate(BooleanPredicate::class, ['field' => 'featured', 'value' => true]);
        });

        $invocation = $this->invoker()->invoke($context, null);

        self::assertCount(2, $invocation->effect->formula->propositions);
        self::assertCount(2, $invocation->conditions);
        self::assertSame(['main.published'], $invocation->conditions[0]->getNames());
        self::assertSame(['main.featured'], $invocation->conditions[1]->getNames());
        self::assertStringContainsString('{{main.featured}}', $invocation->conditions[1]->getSql());
        self::assertSame('main', $invocation->conditions[0]->getTargetAlias());
    }

    public function testAStaleTargetFailsBeforeTheEffectIsBuilt(): void
    {
        foreach ([null, new BoolValue(true)] as $value)
        {
            $calls = 0;
            $context = $this->context(static function () use (&$calls): void {
                ++$calls;
            }, targetAlias: 'gone');

            try
            {
                $this->invoker($context)->invoke($context, $value);
                self::fail('A stale target must fail the filter.');
            }
            catch (FilterException $e)
            {
                self::assertSame(self::STALE, $e->getPrevious()?->getMessage());
                self::assertSame('tl_flare_filter.9', $e->getSource());
                self::assertSame(FilterInvoker::class . '::invoke', $e->getMethod());
                self::assertSame(0, $calls, 'buildEffect() must not run.');
            }
        }
    }

    public function testATypeWithoutIsTargetedIsStillForcedToMain(): void
    {
        $context = $this->context(static function (FilterEffectBuilderInterface $builder): void {
            $builder->addPredicate(BooleanPredicate::class, ['field' => 'published', 'value' => true]);
        }, targetAlias: 'gone');

        $invocation = $this->invoker()->invoke($context, null);

        self::assertSame('main', $invocation->conditions[0]->getTargetAlias());
    }

    public function testAStalePerPredicateTargetFailsItsProposition(): void
    {
        // The predicate would fail on this column with a message of its own: the target is checked before it runs.
        $context = $this->context(static function (FilterEffectBuilderInterface $builder): void {
            $builder->addPredicate(BooleanPredicate::class, ['field' => 'no column', 'value' => true], 'gone');
        });

        try
        {
            $this->invoker()->invoke($context, null);
            self::fail('A stale predicate target must fail the filter.');
        }
        catch (FilterException $e)
        {
            self::assertSame(self::STALE, $e->getPrevious()?->getMessage());
            self::assertSame('tl_flare_filter.9', $e->getSource());
        }
    }

    public function testFilterExceptionIsWrappedWithTheSource(): void
    {
        try
        {
            $this->invoker()->invoke($this->context(static function (): void {
                throw new FilterException('boom');
            }), null);
            self::fail('The failure must surface.');
        }
        catch (FilterException $e)
        {
            self::assertSame('tl_flare_filter.9', $e->getSource());
            self::assertSame('boom', $e->getPrevious()?->getMessage());
            self::assertStringEndsWith('::buildEffect', (string) $e->getMethod());
        }
    }

    public function testOtherExceptionsBecomeFilterExceptions(): void
    {
        try
        {
            $this->invoker()->invoke($this->context(static function (): void {
                throw new \RuntimeException('raw');
            }), null);
            self::fail('The failure must surface.');
        }
        catch (FilterException $e)
        {
            self::assertSame('raw', $e->getMessage());
            self::assertSame('tl_flare_filter.9', $e->getSource());
            self::assertStringEndsWith('::buildEffect', (string) $e->getMethod());
        }
    }

    public function testAbortPassesThrough(): void
    {
        $this->expectException(AbortFilteringException::class);

        $this->invoker()->invoke($this->context(static function (FilterEffectBuilderInterface $builder): void {
            $builder->abort();
        }), null);
    }

    /**
     * @param ElementContext|null $targeted Registers this context's element as a targeted type.
     */
    private function invoker(?ElementContext $targeted = null): FilterInvoker
    {
        $connection = $this->createMock(Connection::class);
        $connection->method('quoteIdentifier')->willReturnArgument(0);
        $connection->method('createExpressionBuilder')->willReturn(new ExpressionBuilder($connection));

        return new FilterInvoker(
            $this->createFilterEffectFactory($targeted !== null ? $this->targetedRegistry($targeted) : null),
            new FilterQueryBuilderFactory($connection),
        );
    }

    private function targetedRegistry(ElementContext $context): FilterElementRegistry
    {
        $binding = $context->filter->element;
        $attribute = new AsFilterElement(type: $binding->type, isTargeted: true);

        return (new FilterElementRegistry())->add($binding->component, $attribute, $binding->type);
    }

    /**
     * @param \Closure(FilterEffectBuilderInterface): void $buildEffect
     */
    private function context(\Closure $buildEffect, ?string $targetAlias = null): ElementContext
    {
        $element = new class ($buildEffect) implements FilterElementInterface {
            public function __construct(private readonly \Closure $buildEffect) {}

            public function buildEffect(
                FilterEffectBuilderInterface $builder,
                ElementContext               $context,
                ?ValueInterface              $value,
            ): void {
                ($this->buildEffect)($builder);
            }
        };

        $context = $this->buildElementContext($element);

        return new ElementContext(
            list: $context->list,
            filter: new FilterCompound(
                element: $context->filter->element,
                alias: 'test',
                targetAlias: $targetAlias,
                source: 'tl_flare_filter.9',
            ),
        );
    }
}
