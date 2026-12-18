<?php

declare(strict_types=1);

namespace HeimrichHannot\FlareSandbox\Tests\Reader;

use HeimrichHannot\FlareSandbox\Reader\JobReaderTemplate;
use PHPUnit\Framework\TestCase;

final class JobReaderTemplateTest extends TestCase
{
    public function testTheJobTableGetsTheSandboxTemplate(): void
    {
        self::assertSame('content_element/flare_reader/sandbox_job', JobReaderTemplate::for('tl_sandbox_job'));
    }

    public function testOtherTablesKeepTheirTemplate(): void
    {
        self::assertNull(JobReaderTemplate::for('tl_news'));
        self::assertNull(JobReaderTemplate::for(''));
    }
}
