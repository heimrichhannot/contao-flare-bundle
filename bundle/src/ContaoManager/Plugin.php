<?php

declare(strict_types=1);

namespace HeimrichHannot\FlareSandbox\ContaoManager;

use Contao\CalendarBundle\ContaoCalendarBundle;
use Contao\CoreBundle\ContaoCoreBundle;
use Contao\ManagerPlugin\Bundle\BundlePluginInterface;
use Contao\ManagerPlugin\Bundle\Config\BundleConfig;
use Contao\ManagerPlugin\Bundle\Parser\ParserInterface;
use Contao\ManagerPlugin\Routing\RoutingPluginInterface;
use Contao\NewsBundle\ContaoNewsBundle;
use HeimrichHannot\FlareBundle\HeimrichHannotFlareBundle;
use HeimrichHannot\FlareSandbox\FlareSandboxBundle;
use Symfony\Component\Config\Loader\LoaderResolverInterface;
use Symfony\Component\HttpKernel\KernelInterface;
use Symfony\Component\Routing\RouteCollection;

final class Plugin implements BundlePluginInterface, RoutingPluginInterface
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

    /** The sync's internal apply endpoint (config/routes.yaml). */
    public function getRouteCollection(LoaderResolverInterface $resolver, KernelInterface $kernel): ?RouteCollection
    {
        $file = \dirname(__DIR__, 2) . '/config/routes.yaml';

        $loader = $resolver->resolve($file);

        return false === $loader ? null : $loader->load($file);
    }
}
