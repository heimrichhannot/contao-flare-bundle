<?php

declare(strict_types=1);

namespace HeimrichHannot\FlareSandbox\Tests\Frame;

use HeimrichHannot\FlareSandbox\Frame\DashboardOrigin;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;

final class DashboardOriginTest extends TestCase
{
    public function testItDropsTheInstanceLabel(): void
    {
        self::assertSame(
            'http://flare-sandbox.localhost:8090',
            DashboardOrigin::of(Request::create('http://contao57.flare-sandbox.localhost:8090/x')),
        );
        self::assertSame('http://localhost', DashboardOrigin::of(Request::create('http://localhost/x')));
    }
}
