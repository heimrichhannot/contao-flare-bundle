<?php

declare(strict_types=1);

namespace HeimrichHannot\FlareBundle\Tests\Form\Factory;

use HeimrichHannot\FlareBundle\Engine\Context\InteractiveContext;
use HeimrichHannot\FlareBundle\Form\Factory\ChoicesBuilderFactory;
use HeimrichHannot\FlareBundle\Form\Factory\FilterFormFactory;
use HeimrichHannot\FlareBundle\Paginator\Factory\PaginatorFactory;
use HeimrichHannot\FlareBundle\Registry\FilterElementRegistry;
use HeimrichHannot\FlareBundle\Specification\ListSpecification;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ParameterBag\ParameterBag;
use Symfony\Component\EventDispatcher\EventDispatcher;
use Symfony\Component\Form\Extension\Csrf\CsrfExtension;
use Symfony\Component\Form\Forms;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Routing\Generator\UrlGenerator;
use Symfony\Component\Routing\RequestContext;
use Symfony\Component\Routing\RouteCollection;
use Symfony\Component\Security\Csrf\CsrfTokenManager;
use Symfony\Component\Translation\Translator;

final class FilterFormPaginationTest extends TestCase
{
    public function testCustomPageParameterValidationIsPreserved(): void
    {
        $factory = new CustomPaginatorFactory(new RequestStack(), new UrlGenerator(new RouteCollection(), new RequestContext()));
        static::assertSame('p-2', $factory->sanitizePageParam('p-2'));
        static::assertSame('p-2', PaginatorFactory::resolvePageParam('fl4', 'p-2', $factory));
    }

    public function testFormIdentifiesStandardAndCustomPageParameters(): void
    {
        $forms = new FilterFormFactory(
            new ChoicesBuilderFactory(new Translator('en'), new ParameterBag()),
            new EventDispatcher(),
            new FilterElementRegistry(),
            Forms::createFormFactoryBuilder()
                ->addExtension(new CsrfExtension(new CsrfTokenManager()))
                ->getFormFactory(),
        );
        $list = new ListSpecification('flare_generic_dc', 'tl_example');

        foreach (['' => 'fl4_page', 'fl4' => 'fl4_page', 'p-2' => 'p_2'] as $param => $expected) {
            $context = new InteractiveContext(formName: 'fl4', pageParam: $param ?: null);
            $view = $forms->create($list, $context)->createView();

            static::assertSame($expected, $view->vars['attr']['data-flare-page-param'] ?? null);
        }
    }
}

final readonly class CustomPaginatorFactory extends PaginatorFactory
{
    public function isPageParamValid(string $param): bool
    {
        return $param === 'p-2' || parent::isPageParamValid($param);
    }
}
