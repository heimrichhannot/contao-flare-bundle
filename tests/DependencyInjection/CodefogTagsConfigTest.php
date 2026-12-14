<?php

declare(strict_types=1);

namespace HeimrichHannot\FlareBundle\Tests\DependencyInjection;

use HeimrichHannot\FlareBundle\Integration\CodefogTags\EventListener\DeclareTagsTablesListener;
use HeimrichHannot\FlareBundle\Integration\CodefogTags\FilterCallback\TargetAliasCallback;
use HeimrichHannot\FlareBundle\Integration\CodefogTags\TagsTables;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Config\FileLocator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\YamlFileLoader;

/**
 * The service resource of the Codefog Tags integration, which only an installation with Codefog Tags loads.
 */
final class CodefogTagsConfigTest extends TestCase
{
    public function testTheListenersAreServices(): void
    {
        self::assertTrue(self::isService(DeclareTagsTablesListener::class));
        self::assertTrue(self::isService(TargetAliasCallback::class));
    }

    /**
     * {@see TagsTables} has a private constructor, and Symfony registers only instantiable classes of a resource.
     */
    public function testTheTablesDeclarationIsNoService(): void
    {
        self::assertFalse(self::isService(TagsTables::class));
    }

    /**
     * Symfony keeps excluded classes as abstract definitions tagged `container.excluded`.
     */
    private static function isService(string $class): bool
    {
        $container = new ContainerBuilder();
        $loader = new YamlFileLoader($container, new FileLocator(__DIR__ . '/../../config'));
        $loader->load('integrations/codefog_tags.yaml');

        return $container->hasDefinition($class)
            && !$container->getDefinition($class)->hasTag('container.excluded');
    }
}
