<?php

declare(strict_types=1);

namespace HeimrichHannot\FlareBundle\Tests\Query\Factory;

use HeimrichHannot\FlareBundle\Event\ListDriverBuildQueryEvent;
use HeimrichHannot\FlareBundle\EventListener\NamedDispatch\ListDriverBuildQueryListener;
use HeimrichHannot\FlareBundle\Exception\FilterException;
use HeimrichHannot\FlareBundle\Exception\FlareException;
use HeimrichHannot\FlareBundle\Exception\QueryCompileError;
use HeimrichHannot\FlareBundle\List\Driver\AbstractListDriver;
use HeimrichHannot\FlareBundle\List\Driver\ListDriverInterface;
use HeimrichHannot\FlareBundle\List\ListCompound;
use HeimrichHannot\FlareBundle\Query\Catalog\TableCatalog;
use HeimrichHannot\FlareBundle\Query\Catalog\TableCatalogBuilder;
use HeimrichHannot\FlareBundle\Query\Factory\QueryBlocksFactory;
use HeimrichHannot\FlareBundle\Query\ListQueryBuilderInterface;
use HeimrichHannot\FlareBundle\Query\ListQueryContext;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Symfony\Component\EventDispatcher\EventDispatcher;

final class QueryBlocksFactoryTest extends TestCase
{
    private static function catalog(): TableCatalog
    {
        $builder = new TableCatalogBuilder('tl_test');
        $builder->join('a', 'tl_a')->on('{{=a.id}} = {{=main.pid}} AND {{=a.lang}} = :lang')->parameters('lang');
        $builder->forEvent()
            ->join('b', 'tl_b')->on('{{=b.id}} = {{=main.pid}} AND {{=b.x}} = :x')->parameters('x');

        return $builder->build();
    }

    private static function list(ListDriverInterface $driver): ListCompound
    {
        $catalog = self::catalog();

        return new ListCompound(driver: $driver, type: 'test_list', dc: 'tl_test', catalog: $catalog);
    }

    private static function throwingDriver(\Exception $exception): ListDriverInterface
    {
        return new class($exception) extends AbstractListDriver {
            public function __construct(private readonly \Exception $exception) {}

            public function buildQuery(ListQueryBuilderInterface $builder, ListQueryContext $context): void
            {
                throw $this->exception;
            }
        };
    }

    private function quietLogger(): LoggerInterface
    {
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::never())->method('error');

        return $logger;
    }

    public function testADriverWithoutTheContractContributesNothing(): void
    {
        $driver = new class implements ListDriverInterface {
            public function resolveDcTable(string $type, array $config, array $attributes): string
            {
                return 'tl_test';
            }
        };
        $list = self::list($driver);

        $blocks = (new QueryBlocksFactory(new EventDispatcher(), $this->quietLogger()))->create($list);

        self::assertSame([], $blocks->conditions);
        self::assertFalse($blocks->hasJoinParameter('a', 'lang'));
        self::assertFalse($blocks->hasJoinParameter('b', 'x'));
    }

    public function testTheEventIsDispatchedForADriverWithoutTheContract(): void
    {
        $driver = new class implements ListDriverInterface {
            public function resolveDcTable(string $type, array $config, array $attributes): string
            {
                return 'tl_test';
            }
        };
        $list = self::list($driver);

        $dispatcher = new EventDispatcher();
        $dispatcher->addListener(
            ListDriverBuildQueryEvent::class,
            static function (ListDriverBuildQueryEvent $event): void {
                $event->builder->joinParameter('b', 'x', 5);
            },
        );

        $blocks = (new QueryBlocksFactory($dispatcher, $this->quietLogger()))->create($list);

        self::assertSame([5, null], $blocks->joinParameter('b', 'x'));
    }

    public function testTheHookRunsOnceThenTheEvent(): void
    {
        $calls = [];
        $driver = new class($calls) extends AbstractListDriver {
            /** @param list<string> $calls */
            public function __construct(private array &$calls) {}

            public function buildQuery(ListQueryBuilderInterface $builder, ListQueryContext $context): void
            {
                $this->calls[] = 'hook';
                $condition = \sprintf('%s = 1', $builder->physical('main', 'published'));
                $builder->where($condition)->joinParameter('a', 'lang', 'de', 'string');
            }
        };
        $list = self::list($driver);

        $dispatcher = new EventDispatcher();
        $dispatcher->addListener(
            ListDriverBuildQueryEvent::class,
            new ListDriverBuildQueryListener($dispatcher),
            -200,
        );
        $dispatcher->addListener(
            ListDriverBuildQueryEvent::class,
            static function (ListDriverBuildQueryEvent $event) use (&$calls, $list): void {
                $calls[] = 'event';
                self::assertSame($list, $event->context->list);
                $event->builder->joinParameter('b', 'x', 5);
            },
        );

        $named = 0;
        $other = 0;
        $dispatcher->addListener('flare.list_driver.test_list.build_query', static function () use (&$named): void {
            ++$named;
        });
        $dispatcher->addListener('flare.list_driver.other.build_query', static function () use (&$other): void {
            ++$other;
        });

        $blocks = (new QueryBlocksFactory($dispatcher, $this->quietLogger()))->create($list);

        self::assertSame(['hook', 'event'], $calls);
        self::assertSame(1, $named);
        self::assertSame(0, $other);
        self::assertSame(
            [['sql' => '{{=main.published}} = 1', 'parameters' => [], 'types' => []]],
            $blocks->conditions,
        );
        self::assertSame(['de', 'string'], $blocks->joinParameter('a', 'lang'));
        self::assertSame([5, null], $blocks->joinParameter('b', 'x'));
    }

    public function testAFlareExceptionFromTheHookIsAListLevelFailure(): void
    {
        $exception = new FlareException('from the hook');
        $driver = self::throwingDriver($exception);
        $list = self::list($driver);

        try {
            (new QueryBlocksFactory(new EventDispatcher(), $this->quietLogger()))->create($list);
            self::fail('The hook\'s exception must fail the list.');
        } catch (FilterException $failure) {
            self::assertSame('[FLARE] The list has failed: from the hook', $failure->getMessage());
            self::assertSame($exception, $failure->getPrevious());
            self::assertSame($driver::class . '::buildQuery', $failure->getMethod());
            self::assertSame('list inlined', $failure->getSource());
        }
    }

    public function testAFlareExceptionIsNotLogged(): void
    {
        $list = self::list(self::throwingDriver(new FilterException('from the hook')));

        $this->expectException(FilterException::class);

        (new QueryBlocksFactory(new EventDispatcher(), $this->quietLogger()))->create($list);
    }

    public function testARuntimeExceptionFromTheHookIsLoggedAndFailsTheList(): void
    {
        $exception = new \RuntimeException('unexpected');
        $driver = self::throwingDriver($exception);
        $list = self::list($driver);
        $message = \sprintf(
            '[FLARE] Unexpected RuntimeException in %s::buildQuery on an inlined list: unexpected -- The list fails.',
            $driver::class,
        );

        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::once())
            ->method('error')
            ->with($message, self::identicalTo(['exception' => $exception]));

        try {
            (new QueryBlocksFactory(new EventDispatcher(), $logger))->create($list);
            self::fail('The hook\'s exception must fail the list.');
        } catch (FilterException $failure) {
            self::assertStringStartsWith('[FLARE] The list has failed: ', $failure->getMessage());
            self::assertSame($exception, $failure->getPrevious());
        }
    }

    public function testAnExceptionFromAListenerIsAListLevelFailure(): void
    {
        $driver = new class extends AbstractListDriver {};
        $list = self::list($driver);

        foreach ([new FlareException('from a listener'), new \RuntimeException('from a listener')] as $exception) {
            $dispatcher = new EventDispatcher();
            $dispatcher->addListener(
                ListDriverBuildQueryEvent::class,
                static function () use ($exception): void {
                    throw $exception;
                },
            );

            $logger = $exception instanceof FlareException
                ? $this->quietLogger()
                : $this->createMock(LoggerInterface::class);

            if (!$exception instanceof FlareException) {
                $prefix = \sprintf('[FLARE] Unexpected RuntimeException in %s on ', ListDriverBuildQueryEvent::class);
                $logger->expects(self::once())
                    ->method('error')
                    ->with(self::stringStartsWith($prefix), self::identicalTo(['exception' => $exception]));
            }

            try {
                (new QueryBlocksFactory($dispatcher, $logger))->create($list);
                self::fail('The listener\'s exception must fail the list.');
            } catch (FilterException $failure) {
                self::assertStringStartsWith('[FLARE] The list has failed: ', $failure->getMessage());
                self::assertSame($exception, $failure->getPrevious());
                self::assertSame(ListDriverBuildQueryEvent::class, $failure->getMethod());
            }
        }
    }

    public function testAnErrorEscapes(): void
    {
        $error = new QueryCompileError('from the hook');
        $driver = new class($error) extends AbstractListDriver {
            public function __construct(private readonly QueryCompileError $error) {}

            public function buildQuery(ListQueryBuilderInterface $builder, ListQueryContext $context): void
            {
                throw $this->error;
            }
        };
        $list = self::list($driver);

        try {
            (new QueryBlocksFactory(new EventDispatcher(), $this->quietLogger()))->create($list);
            self::fail('An error must escape.');
        } catch (QueryCompileError $caught) {
            self::assertSame($error, $caught);
        }
    }
}
