<?php

declare(strict_types=1);

namespace HeimrichHannot\FlareSandbox\Tests\Fixture;

use HeimrichHannot\FlareSandbox\Fixture\FixtureException;
use HeimrichHannot\FlareSandbox\Fixture\FixtureReader;
use HeimrichHannot\FlareSandbox\Record\Dataset;
use PHPUnit\Framework\TestCase;

final class FixtureReaderTest extends TestCase
{
    private const SYNCED = ['tl_page', 'tl_article', 'tl_content'];

    private FixtureReader $reader;

    protected function setUp(): void
    {
        $this->reader = new FixtureReader();
    }

    private function read(string $scenario): Dataset
    {
        $base = __DIR__ . '/files/' . $scenario;

        return $this->reader->read($base . '/default', $base . '/custom', self::SYNCED);
    }

    /**
     * @return list<string>
     */
    private function names(Dataset $dataset, string $table): array
    {
        return array_map(static fn ($r) => $r->name, $dataset->records($table));
    }

    public function testRecordsLoadInPathOrderDefaultBeforeCustom(): void
    {
        $dataset = $this->read('order');

        $this->assertSame(['tl_page'], $dataset->tables());
        $this->assertSame(['home', 'about', 'contact', 'extra'], $this->names($dataset, 'tl_page'));
        $this->assertSame('default/a.yaml#home', $dataset->records('tl_page')[0]->source);
        $this->assertSame('custom/c.yaml#extra', $dataset->records('tl_page')[3]->source);
        $this->assertSame('@page:home', $dataset->records('tl_page')[2]->values['pid']);
    }

    public function testACustomRecordMergesOverTheDefaultByName(): void
    {
        $records = $this->read('merge')->records('tl_page');

        $this->assertCount(1, $records);
        $this->assertSame(['title' => 'B', 'alias' => 'a'], $records[0]->values);
        $this->assertSame(3, $records[0]->id);
        $this->assertSame(['4.13' => ['y' => 5, 'x' => 1]], $records[0]->versionOverrides);
    }

    public function testDeleteRemovesTheRecord(): void
    {
        $this->assertSame(['about'], $this->names($this->read('delete'), 'tl_page'));
    }

    public function testTheExportReplacesDefaultsForSyncedTablesOnly(): void
    {
        $dataset = $this->read('export');

        $this->assertSame(['exported'], $this->names($dataset, 'tl_page'));
        $this->assertSame(7, $dataset->records('tl_page')[0]->id);
        $this->assertSame(['main'], $this->names($dataset, 'tl_layout'));
        $this->assertContains('fixtures/custom/export is in use', $this->reader->notices());
    }

    public function testAnUnknownTableAliasInAReferenceIsAnError(): void
    {
        try {
            $this->read('alias');
            $this->fail('Expected a FixtureException');
        } catch (FixtureException $e) {
            $this->assertStringContainsString('default/p.yaml', $e->getMessage());
            $this->assertStringContainsString('text', $e->getMessage());
            $this->assertStringContainsString('bogus', $e->getMessage());
        }
    }

    public function testAnUnknownUnderscoreKeyIsAnErrorNamingFileRecordAndKey(): void
    {
        $this->expectException(FixtureException::class);
        $this->expectExceptionMessageMatches('/default\/p\.yaml.*home.*_nope/');

        $this->read('badkey');
    }

    public function testAMalformedFileIsAnErrorNamingTheFile(): void
    {
        $this->expectException(FixtureException::class);
        $this->expectExceptionMessage('default/broken.yaml');

        $this->read('malformed');
    }

    public function testMissingDirectoriesGiveAnEmptyDataset(): void
    {
        $dataset = $this->reader->read('/nonexistent/default', '/nonexistent/custom', self::SYNCED);

        $this->assertSame([], $dataset->tables());
        $this->assertSame([], $this->reader->notices());
    }

    public function testDatasetOnlyAndWithout(): void
    {
        $dataset = $this->read('export');

        $this->assertSame(['tl_layout'], $dataset->without(['tl_page'])->tables());
        $this->assertSame(['tl_page'], $dataset->only(['tl_page'])->tables());
    }
}
