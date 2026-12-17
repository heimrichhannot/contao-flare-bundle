<?php

declare(strict_types=1);

namespace HeimrichHannot\FlareSandbox\Tests\Store;

use Doctrine\DBAL\Connection;
use HeimrichHannot\FlareSandbox\Store\Reader;
use HeimrichHannot\FlareSandbox\Translation\Rules\Contao57;
use HeimrichHannot\FlareSandbox\Translation\TableSchema;
use HeimrichHannot\FlareSandbox\Translation\Translator;
use PHPUnit\Framework\TestCase;

final class ReaderTest extends TestCase
{
    public function testBooleanColumnsBecomeBooleansAndDefaultsAreLeftOut(): void
    {
        $dataset = $this->reader()->fromRows([
            'tl_page' => [
                ['id' => '1', 'tstamp' => '5', 'useSSL' => '0', 'published' => '1', 'title' => 'Home', 'alias' => ''],
            ],
        ], $this->schemas(), new Contao57());

        $this->assertSame(
            ['tstamp' => 5, 'published' => true, 'title' => 'Home'],
            $dataset->records('tl_page')[0]->values,
        );
    }

    public function testTstampIsNeverLeftOutNotEvenAsADraftsZero(): void
    {
        $dataset = $this->reader()->fromRows([
            'tl_page' => [['id' => 1, 'tstamp' => '0', 'title' => 'Draft']],
        ], $this->schemas(), new Contao57());

        $this->assertSame(['tstamp' => 0, 'title' => 'Draft'], $dataset->records('tl_page')[0]->values);
    }

    public function testTheDefaultsAreTheNeutralSchemaDefaults(): void
    {
        $defaults = $this->reader()->defaults(['tl_page'], $this->schemas(), new Contao57());

        $this->assertSame(
            ['tstamp' => 0, 'useSSL' => false, 'published' => false, 'title' => '', 'alias' => '', 'note' => null],
            $defaults['tl_page'],
        );
    }

    public function testFixtureNamesWinOverAliasesAndFallbacks(): void
    {
        $dataset = $this->reader()->fromRows([
            'tl_page' => [
                ['id' => 1, 'alias' => 'flare-sandbox'],
                ['id' => 2, 'alias' => 'index'],
                ['id' => 3, 'alias' => 'own'],
                ['id' => 4, 'alias' => ''],
            ],
        ], $this->schemas(), new Contao57(), ['tl_page' => [1 => 'root', 2 => 'home']]);

        $names = array_map(static fn ($r): string => $r->name, $dataset->records('tl_page'));

        $this->assertSame(['root', 'home', 'own', 'page-4'], $names);
    }

    public function testAnAliasEqualToAFixtureNameOfAnotherRecordIsNotUsed(): void
    {
        $dataset = $this->reader()->fromRows([
            'tl_page' => [['id' => 1, 'alias' => 'home'], ['id' => 2, 'alias' => 'root']],
        ], $this->schemas(), new Contao57(), ['tl_page' => [2 => 'home']]);

        $names = array_map(static fn ($r): string => $r->name, $dataset->records('tl_page'));

        $this->assertSame(['page-1', 'home'], $names);
    }

    public function testAFixtureNameThatIsAnotherRowsFallbackIsNotUsed(): void
    {
        // The fixtures name id 6 "page-7" (an export of row 7, read under drifted ids): row 7 keeps its fallback.
        $dataset = $this->reader()->fromRows([
            'tl_page' => [['id' => 6, 'alias' => 'a'], ['id' => 7, 'alias' => '']],
        ], $this->schemas(), new Contao57(), ['tl_page' => [6 => 'page-7']]);

        $names = array_map(static fn ($r): string => $r->name, $dataset->records('tl_page'));

        $this->assertSame(['a', 'page-7'], $names);
    }

    private function reader(): Reader
    {
        return new Reader($this->createStub(Connection::class), new Translator());
    }

    /**
     * @return array<string, TableSchema>
     */
    private function schemas(): array
    {
        return ['tl_page' => new TableSchema('tl_page', [
            'id' => ['type' => 'integer', 'default' => null, 'nullable' => false],
            'tstamp' => ['type' => 'integer', 'default' => '0', 'nullable' => false],
            'useSSL' => ['type' => 'boolean', 'default' => '0', 'nullable' => false],
            'published' => ['type' => 'boolean', 'default' => false, 'nullable' => false],
            'title' => ['type' => 'string', 'default' => '', 'nullable' => false],
            'alias' => ['type' => 'string', 'default' => '', 'nullable' => false],
            'note' => ['type' => 'text', 'default' => null, 'nullable' => true],
        ])];
    }
}
