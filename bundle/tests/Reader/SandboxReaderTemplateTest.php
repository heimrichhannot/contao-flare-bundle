<?php

declare(strict_types=1);

namespace HeimrichHannot\FlareSandbox\Tests\Reader;

use HeimrichHannot\FlareSandbox\Reader\SandboxReaderTemplate;
use PHPUnit\Framework\TestCase;

final class SandboxReaderTemplateTest extends TestCase
{
    public function testTheJobTableGetsTheJobTemplate(): void
    {
        self::assertSame('content_element/flare_reader/sandbox_job', SandboxReaderTemplate::for('tl_sandbox_job'));
    }

    public function testTheNewsTableGetsTheNewsTemplate(): void
    {
        self::assertSame('content_element/flare_reader/sandbox_news', SandboxReaderTemplate::for('tl_news'));
    }

    public function testOtherTablesKeepTheirTemplate(): void
    {
        self::assertNull(SandboxReaderTemplate::for('tl_calendar_events'));
        self::assertNull(SandboxReaderTemplate::for(''));
    }
}
