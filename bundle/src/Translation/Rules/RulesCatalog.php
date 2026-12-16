<?php

declare(strict_types=1);

namespace HeimrichHannot\FlareSandbox\Translation\Rules;

use HeimrichHannot\FlareSandbox\Translation\VersionRules;

/**
 * The one place that knows which {@see VersionRules} belong to which Contao version.
 */
final class RulesCatalog
{
    /**
     * @param string $versionKey `major.minor`, as {@see \HeimrichHannot\FlareSandbox\Instance::versionKey()} gives it
     */
    public static function forVersionKey(string $versionKey): VersionRules
    {
        foreach ([new Contao413(), new Contao53(), new Contao57()] as $rules) {
            if ($rules->versionKey() === $versionKey) {
                return $rules;
            }
        }

        throw new \RuntimeException(sprintf('No translation rules for Contao %s.', $versionKey));
    }
}
