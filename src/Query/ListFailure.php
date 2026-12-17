<?php

declare(strict_types=1);

namespace HeimrichHannot\FlareBundle\Query;

use HeimrichHannot\FlareBundle\Exception\FilterException;
use HeimrichHannot\FlareBundle\List\ListCompound;

/**
 * @internal Wraps the failure of a list-level hook into the one exception a list failure reaches the projector as.
 */
final class ListFailure
{
    private function __construct() {}

    /**
     * The failure of a list-level hook as a filter exception: always a new one, with the original as its previous.
     *
     * @param string $method The failing hook, e.g. `SomeDriver::buildQuery`.
     */
    public static function wrap(\Exception $e, ListCompound $list, string $method): FilterException
    {
        $message = \sprintf('[FLARE] The list has failed: %s', $e->getMessage());
        $source = $list->source ?? 'list inlined';

        return new FilterException($message, 0, $e, method: $method, source: $source);
    }
}
