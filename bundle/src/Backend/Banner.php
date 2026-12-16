<?php

declare(strict_types=1);

namespace HeimrichHannot\FlareSandbox\Backend;

use Contao\Message;
use HeimrichHannot\FlareSandbox\Instance;

final class Banner
{
    public static function text(Instance $instance, string $leadName): string
    {
        return $instance->isLead
            ? \sprintf('Lead sandbox (Contao %s): changes reach the other instances on save.', $instance->versionKey())
            : \sprintf('Mirror of %s — edit in the lead\'s backend.', $leadName);
    }

    /** Message::generate() collapses identical messages, so a repeated call never shows the banner twice. */
    public static function add(Instance $instance, string $leadName): void
    {
        Message::addInfo(self::text($instance, $leadName));
    }
}
