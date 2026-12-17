<?php

declare(strict_types=1);

namespace HeimrichHannot\FlareSandbox;

use Symfony\Component\HttpKernel\Bundle\Bundle;

final class FlareSandboxBundle extends Bundle
{
    /** The package root, so `config/`, `contao/` and `public/` are found (like the Flare bundle does). */
    public function getPath(): string
    {
        return \dirname(__DIR__);
    }
}
