<?php

declare(strict_types=1);

namespace HeimrichHannot\FlareSandbox\Tests\Navigation;

use HeimrichHannot\FlareSandbox\Navigation\ListRef;
use PHPUnit\Framework\TestCase;

final class ListRefTest extends TestCase
{
    public function testTheTypeLabelIsShownOnlyWhenItAddsSomething(): void
    {
        self::assertFalse((new ListRef(1, 'News', 'flare_news', 'News', 'tl_news', false))->showsTypeLabel());
        self::assertFalse((new ListRef(1, ' news ', 'flare_news', 'News', 'tl_news', false))->showsTypeLabel());
        self::assertTrue(
            (new ListRef(2, 'Calendar', 'flare_events', 'Events', 'tl_calendar_events', false))->showsTypeLabel(),
        );
        self::assertFalse((new ListRef(3, 'News', 'flare_news', '', 'tl_news', false))->showsTypeLabel());
        self::assertFalse(ListRef::missing()->showsTypeLabel());
    }

    public function testItSerializesInTheEndpointsKeyOrder(): void
    {
        self::assertSame(
            [
                'title' => 'News',
                'type' => 'flare_news',
                'typeLabel' => 'News',
                'table' => 'tl_news',
                'missing' => false,
            ],
            (new ListRef(1, 'News', 'flare_news', 'News', 'tl_news', false))->jsonSerialize(),
        );
    }
}
