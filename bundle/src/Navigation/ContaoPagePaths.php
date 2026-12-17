<?php

declare(strict_types=1);

namespace HeimrichHannot\FlareSandbox\Navigation;

use Contao\CoreBundle\Framework\ContaoFramework;
use Contao\PageModel;
use Symfony\Component\Routing\Exception\ExceptionInterface as RoutingException;

/**
 * {@see PagePaths} from Contao's own URL generation, so language prefixes and URL suffixes are kept.
 */
final class ContaoPagePaths implements PagePaths
{
    public function __construct(private readonly ContaoFramework $framework)
    {
    }

    public function path(int $pageId): ?string
    {
        $this->framework->initialize();
        $page = PageModel::findByPk($pageId);

        if (null === $page) {
            throw new \RuntimeException(sprintf('Page %d does not exist.', $pageId));
        }

        try {
            return UrlPath::of($page->getAbsoluteUrl());
        } catch (RoutingException) {
            // A page that requires an item (Contao's RouteParametersException): no URL without one.
            return null;
        }
    }
}
