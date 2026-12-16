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
        $urls = new UrlGenerator(new RouteCollection(), new RequestContext());
        $paginator = new CustomPaginatorFactory(new RequestStack(), $urls);

        $this->assertPageParameter($paginator, 'p-2', 'p-2');
    }

    public function testFormIdentifiesStandardAndCustomPageParameters(): void
    {
        $urls = new UrlGenerator(new RouteCollection(), new RequestContext());
        $paginator = new PaginatorFactory(new RequestStack(), $urls);

        $this->assertPageParameter($paginator, null, 'fl4_page');
        $this->assertPageParameter($paginator, 'fl4', 'fl4_page');
        $this->assertPageParameter($paginator, 'p-2', 'p_2');
    }

    private function assertPageParameter(PaginatorFactory $paginator, ?string $parameter, string $expected): void
    {
        $forms = new FilterFormFactory(
            new ChoicesBuilderFactory(new Translator('en'), new ParameterBag()),
            new EventDispatcher(),
            new FilterElementRegistry(),
            Forms::createFormFactoryBuilder()
                ->addExtension(new CsrfExtension(new CsrfTokenManager()))
                ->getFormFactory(),
            $paginator,
        );
        $list = new ListSpecification('flare_generic_dc', 'tl_example');
        $context = new InteractiveContext(formName: 'fl4', pageParam: $parameter);
        $form = $forms->create($list, $context);

        static::assertSame($expected, $paginator->resolvePageParam($form->getName(), $parameter));
        static::assertSame($expected, $form->createView()->vars['attr']['data-flare-page-param'] ?? null);
    }
}
