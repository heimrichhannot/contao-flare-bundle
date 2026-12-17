<?php

declare(strict_types=1);

namespace HeimrichHannot\FlareSandbox\Controller;

use Contao\ContentModel;
use Contao\CoreBundle\Controller\ContentElement\AbstractContentElementController;
use Contao\CoreBundle\DependencyInjection\Attribute\AsContentElement;
use Contao\Template;
use HeimrichHannot\FlareSandbox\Navigation\ListPageFinder;
use HeimrichHannot\FlareSandbox\Navigation\NavigationTiles;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * "Sandbox navigation": every page that shows a FLARE list view, as a tile linking to it.
 */
#[AsContentElement(self::TYPE, category: 'miscellaneous', template: 'content_element/flare_sandbox_navigation')]
final class NavigationElementController extends AbstractContentElementController
{
    public const TYPE = 'flare_sandbox_navigation';

    public function __construct(private readonly ListPageFinder $finder)
    {
    }

    protected function getResponse(Template $template, ContentModel $model, Request $request): Response
    {
        $data = $template->getData();
        $data['tiles'] = NavigationTiles::of($this->finder->find());
        $data['stylesheet'] = '/bundles/flaresandbox/navigation.css';
        $template->setData($data);

        return $template->getResponse();
    }
}
