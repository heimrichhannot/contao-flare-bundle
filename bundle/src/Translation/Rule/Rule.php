<?php

declare(strict_types=1);

namespace HeimrichHannot\FlareSandbox\Translation\Rule;

/**
 * A translation rule for one neutral column of one table.
 */
interface Rule
{
    public function table(): string;

    /** The column as the neutral form (Contao 5.7) names it. */
    public function column(): string;
}
