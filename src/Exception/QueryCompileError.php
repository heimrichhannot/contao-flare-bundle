<?php

declare(strict_types=1);

namespace HeimrichHannot\FlareBundle\Exception;

/**
 * A list's query was put together wrongly: a parameter that is not the caller's, not declared or filled twice, or
 * a value read that was never filled. This is a programming error of a list driver or an event listener, not a
 * filter failure: as an {@see \Error} it escapes every failure handling unwrapped.
 */
final class QueryCompileError extends \Error
{
}
