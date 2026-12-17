<?php

declare(strict_types=1);

namespace HeimrichHannot\FlareSandbox\Navigation;

interface PagePaths
{
    /**
     * The page's frontend path as Contao builds it (`/news`, `/` for the home page).
     */
    public function path(int $pageId): string;
}
