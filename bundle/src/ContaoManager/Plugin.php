<?php

declare(strict_types=1);

namespace HeimrichHannot\FlareSandbox\ContaoManager;

use Contao\CalendarBundle\ContaoCalendarBundle;
use Contao\CoreBundle\ContaoCoreBundle;
use Contao\ManagerPlugin\Bundle\BundlePluginInterface;
use Contao\ManagerPlugin\Bundle\Config\BundleConfig;
use Contao\ManagerPlugin\Bundle\Parser\ParserInterface;
use Contao\NewsBundle\ContaoNewsBundle;
use HeimrichHannot\FlareBundle\HeimrichHannotFlareBundle;
use HeimrichHannot\FlareSandbox\FlareSandboxBundle;

final class Plugin implements BundlePluginInterface
{
    public function getBundles(ParserInterface $parser): array
    {
        return [
            BundleConfig::create(FlareSandboxBundle::class)->setLoadAfter([
                ContaoCoreBundle::class,
                ContaoNewsBundle::class,
                ContaoCalendarBundle::class,
                HeimrichHannotFlareBundle::class,
            ]),
        ];
    }
}
