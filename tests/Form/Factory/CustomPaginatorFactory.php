<?php

declare(strict_types=1);

namespace HeimrichHannot\FlareBundle\Tests\Form\Factory;

use HeimrichHannot\FlareBundle\Paginator\Factory\PaginatorFactory;

final readonly class CustomPaginatorFactory extends PaginatorFactory
{
    public function isPageParamValid(string $param): bool
    {
        return $param === 'p-2' || parent::isPageParamValid($param);
    }
}
