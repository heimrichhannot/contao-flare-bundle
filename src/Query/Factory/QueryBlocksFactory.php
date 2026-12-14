<?php

declare(strict_types=1);

namespace HeimrichHannot\FlareBundle\Query\Factory;

use HeimrichHannot\FlareBundle\Contract\ListDriver\BuildQueryContract;
use HeimrichHannot\FlareBundle\Event\ListDriverBuildQueryEvent;
use HeimrichHannot\FlareBundle\Exception\FilterException;
use HeimrichHannot\FlareBundle\Exception\FlareException;
use HeimrichHannot\FlareBundle\List\ListCompound;
use HeimrichHannot\FlareBundle\Query\ListFailure;
use HeimrichHannot\FlareBundle\Query\ListQueryBuilder;
use HeimrichHannot\FlareBundle\Query\ListQueryContext;
use HeimrichHannot\FlareBundle\Query\QueryBlocks;
use Psr\Log\LoggerInterface;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

/**
 * Collects what the driver and the listeners contribute to a list's query: the driver's `buildQuery()` hook, then
 * the {@see ListDriverBuildQueryEvent}.
 *
 * @internal Called by the query compile step only.
 */
final readonly class QueryBlocksFactory
{
    public function __construct(
        private EventDispatcherInterface $eventDispatcher,
        private LoggerInterface $logger,
    ) {}

    /**
     * @throws FilterException a list-level failure of the hook or a listener ({@see ListFailure::wrap()})
     */
    public function create(ListCompound $list): QueryBlocks
    {
        $builder = new ListQueryBuilder($list->catalog);
        $context = new ListQueryContext($list);
        $driver = $list->driver;

        if ($driver instanceof BuildQueryContract) {
            try
            {
                $driver->buildQuery($builder, $context);
            }
            catch (\Exception $e)
            {
                throw $this->fail($e, $list, $driver::class . '::buildQuery');
            }
        }

        try
        {
            $this->eventDispatcher->dispatch(new ListDriverBuildQueryEvent($builder->forEvent(), $context));
        }
        catch (\Exception $e)
        {
            throw $this->fail($e, $list, ListDriverBuildQueryEvent::class);
        }

        return $builder->build();
    }

    private function fail(\Exception $e, ListCompound $list, string $method): FilterException
    {
        if (!$e instanceof FlareException) {
            $message = \sprintf(
                '[FLARE] Unexpected %s in %s on %s: %s -- The list fails.',
                $e::class,
                $method,
                $list->source ?? 'an inlined list',
                $e->getMessage(),
            );

            $this->logger->error($message, ['exception' => $e]);
        }

        return ListFailure::wrap($e, $list, $method);
    }
}
