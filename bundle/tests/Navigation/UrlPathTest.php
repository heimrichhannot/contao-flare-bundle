<?php

declare(strict_types=1);

namespace HeimrichHannot\FlareSandbox\Tests\Navigation;

use HeimrichHannot\FlareSandbox\Navigation\UrlPath;
use PHPUnit\Framework\TestCase;

final class UrlPathTest extends TestCase
{
    public function testItKeepsPathAndQuery(): void
    {
        self::assertSame('/en/news.html?x=1', UrlPath::of('http://h:8090/en/news.html?x=1#top'));
        self::assertSame('/', UrlPath::of('http://h/'));
        self::assertSame('/', UrlPath::of('http://h'));
    }
}
