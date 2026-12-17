<?php

declare(strict_types=1);

namespace HeimrichHannot\FlareSandbox\Translation\Rules;

use HeimrichHannot\FlareSandbox\Translation\VersionRules;

/**
 * The neutral form is Contao 5.7: nothing to translate.
 */
final class Contao57 implements VersionRules
{
    public function versionKey(): string
    {
        return '5.7';
    }

    public function rules(): array
    {
        return [];
    }
}
