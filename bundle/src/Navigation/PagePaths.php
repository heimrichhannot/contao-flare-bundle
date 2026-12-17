<?php

declare(strict_types=1);

namespace HeimrichHannot\FlareSandbox\Navigation;

interface PagePaths
{
    /**
     * The page's frontend path as Contao builds it (`/news`, `/` for the home page); null when Contao builds no URL
     * for the page on its own (it requires an item): the page is left out.
     */
    public function path(int $pageId): ?string;
}
