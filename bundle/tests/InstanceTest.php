<?php

declare(strict_types=1);

namespace HeimrichHannot\FlareSandbox\Tests;

use HeimrichHannot\FlareSandbox\Instance;
use PHPUnit\Framework\TestCase;

final class InstanceTest extends TestCase
{
    protected function tearDown(): void
    {
        \putenv('SANDBOX_INSTANCE');
        \putenv('SANDBOX_LEAD');
    }

    public function testTheVersionKeyIsMajorDotMinor(): void
    {
        $this->assertSame('4.13', (new Instance('contao413', '4.13.52', false))->versionKey());
        $this->assertSame('5.7', (new Instance('contao57', '5.7.0', true))->versionKey());
    }

    public function testTheLeadComesFromTheEnvironment(): void
    {
        \putenv('SANDBOX_INSTANCE=contao57');
        \putenv('SANDBOX_LEAD=contao57');

        $instance = Instance::fromEnvironment('5.7.1');

        $this->assertSame('contao57', $instance->name);
        $this->assertSame('5.7.1', $instance->contaoVersion);
        $this->assertTrue($instance->isLead);
    }

    public function testAFollowerIsNotTheLead(): void
    {
        \putenv('SANDBOX_INSTANCE=contao53');
        \putenv('SANDBOX_LEAD=contao57');

        $this->assertFalse(Instance::fromEnvironment('5.3.9')->isLead);
    }

    public function testAMissingInstanceNameIsAnError(): void
    {
        \putenv('SANDBOX_INSTANCE');

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('SANDBOX_INSTANCE');

        Instance::fromEnvironment('5.7.1');
    }
}
