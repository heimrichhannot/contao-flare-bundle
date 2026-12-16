<?php

declare(strict_types=1);

namespace HeimrichHannot\FlareSandbox\Translation\Rules;

use HeimrichHannot\FlareSandbox\Translation\VersionRules;

/**
 * Neutral (Contao 5.7) to Contao 4.13.
 */
final class Contao413 implements VersionRules
{
    public function versionKey(): string
    {
        return '4.13';
    }

    public function rules(): array
    {
        // The default fixtures need none (`make reset` loads them without errors or warnings); one rule per
        // discovered difference, each with a one-line reason.
        return [];
    }
}
