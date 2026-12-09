<?php

declare(strict_types=1);

namespace HeimrichHannot\FlareBundle\Exception;

/**
 * A table catalog declaration is invalid, or the catalog was asked about something it does not have. This is a
 * programming error of a list driver or an event listener, not a filter failure: as an {@see \Error} it escapes
 * every failure handling unwrapped.
 */
final class TableCatalogError extends \Error
{
}
