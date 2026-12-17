<?php

declare(strict_types=1);

namespace HeimrichHannot\FlareSandbox\Translation;

use HeimrichHannot\FlareSandbox\Translation\Rule\Rule;

/**
 * The rules that translate the neutral form (Contao 5.7) to one Contao version and back.
 */
interface VersionRules
{
    /** `major.minor`, as {@see \HeimrichHannot\FlareSandbox\Instance::versionKey()} gives it. */
    public function versionKey(): string;

    /**
     * @return list<Rule>
     */
    public function rules(): array;
}
