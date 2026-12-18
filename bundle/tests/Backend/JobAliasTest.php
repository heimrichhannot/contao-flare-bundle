<?php

declare(strict_types=1);

namespace HeimrichHannot\FlareSandbox\Tests\Backend;

use HeimrichHannot\FlareSandbox\Backend\JobAlias;
use PHPUnit\Framework\TestCase;

final class JobAliasTest extends TestCase
{
    /** A stand-in for contao.slug: lowercases, and counts up while the duplicate check says the alias exists. */
    private static function slug(string $text, callable $exists): string
    {
        $base = strtolower(trim((string) preg_replace('/[^a-z0-9]+/i', '-', $text), '-'));
        $alias = $base;

        for ($i = 1; $base !== '' && $exists($alias); ++$i) {
            $alias = $base . '-' . $i;
        }

        return $alias;
    }

    /** @param list<string> $taken */
    private static function resolve(string $value, string $title, array $taken = []): string
    {
        return JobAlias::resolve(
            $value,
            $title,
            static fn (string $alias): bool => \in_array($alias, $taken, true),
            self::slug(...),
        );
    }

    public function testAnEmptyAliasIsGeneratedFromTheTitle(): void
    {
        self::assertSame('ux-researcher', self::resolve('', 'UX Researcher'));
    }

    public function testAGeneratedAliasAvoidsTakenOnes(): void
    {
        self::assertSame('ux-researcher-1', self::resolve('', 'UX Researcher', ['ux-researcher']));
    }

    public function testAGivenAliasIsKept(): void
    {
        self::assertSame('researcher', self::resolve('researcher', 'UX Researcher'));
    }

    public function testATakenAliasIsRefused(): void
    {
        $this->expectExceptionMessage('"researcher" is already in use');
        self::resolve('researcher', 'UX Researcher', ['researcher']);
    }

    public function testANumericAliasIsRefused(): void
    {
        $this->expectExceptionMessage('"42"');
        self::resolve('42', 'UX Researcher');
    }

    public function testATitleWithoutAnAliasIsRefused(): void
    {
        $this->expectExceptionMessage('enter an alias');
        self::resolve('', '!!!');
    }
}
