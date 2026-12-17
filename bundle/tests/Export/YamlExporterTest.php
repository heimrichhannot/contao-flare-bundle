<?php

declare(strict_types=1);

namespace HeimrichHannot\FlareSandbox\Tests\Export;

use Doctrine\DBAL\Connection;
use HeimrichHannot\FlareSandbox\Export\DcaReferences;
use HeimrichHannot\FlareSandbox\Export\YamlExporter;
use HeimrichHannot\FlareSandbox\Record\Dataset;
use HeimrichHannot\FlareSandbox\Record\NeutralRecord;
use HeimrichHannot\FlareSandbox\Store\Reader;
use HeimrichHannot\FlareSandbox\Translation\TableSchema;
use HeimrichHannot\FlareSandbox\Translation\Translator;
use HeimrichHannot\FlareSandbox\Translation\Rules\Contao57;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Yaml\Yaml;

final class YamlExporterTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/flare-sandbox-export-' . bin2hex(random_bytes(4));
    }

    protected function tearDown(): void
    {
        $this->remove($this->dir);
    }

    public function testDefaultValuesAndMarkersAreOmitted(): void
    {
        $yaml = $this->export([
            'tl_flare_filter' => [[
                'id' => '4',
                'pid' => '0',
                'title' => 'Published',
                'alias' => '',
                'sorting' => '128',
                'published' => '1',
                'legacyBackfilled' => '1',
                'calendarLimitRetired' => '1',
                'calendarColumnsFilled' => '1',
            ]],
        ]);

        $this->assertSame(
            ['filter-4' => ['_id' => 4, 'title' => 'Published', 'sorting' => 128, 'published' => '1']],
            $yaml['tl_flare_filter'],
        );
    }

    public function testSerializedValuesBecomeLists(): void
    {
        $yaml = $this->export([
            'tl_flare_filter' => [[
                'id' => 1,
                'title' => 'Archive',
                'elm_whitelistParents' => serialize(['2', '5']),
                'ctl_options' => serialize(['a' => ['b' => 'c']]),
                'type' => 'a:1:{broken',
            ]],
        ]);

        $record = $yaml['tl_flare_filter']['filter-1'];

        $this->assertSame(['2', '5'], $record['elm_whitelistParents']);
        $this->assertSame(['a' => ['b' => 'c']], $record['ctl_options']);
        $this->assertSame('a:1:{broken', $record['type']);
    }

    public function testReferencesBecomeNamesAndOtherIdsStayRaw(): void
    {
        $yaml = $this->export([
            'tl_page' => [
                ['id' => 1, 'pid' => 0, 'alias' => 'root', 'layout' => 3],
                ['id' => 2, 'pid' => 1, 'alias' => 'news', 'layout' => 9],
            ],
            'tl_article' => [['id' => 5, 'pid' => 2, 'alias' => 'news']],
            'tl_content' => [
                ['id' => 7, 'pid' => 5, 'ptable' => 'tl_article', 'flare_listId' => 1, 'flare_jumpToListView' => 2],
                ['id' => 8, 'pid' => 3, 'ptable' => 'tl_news', 'flare_listId' => 77],
            ],
            'tl_news_archive' => [['id' => 3, 'title' => 'News', 'jumpTo' => 2]],
            'tl_news' => [['id' => 3, 'pid' => 3, 'alias' => 'first', 'author' => 1]],
            'tl_flare_list' => [['id' => 1, 'title' => 'News', 'jumpToReader' => 2]],
        ], ['tl_layout' => [3 => 'main']]);

        // pid: parent table by DCA (and tl_page's own); a layout with a fixture name becomes a reference
        $this->assertSame(1, $yaml['tl_page']['root']['_id']);
        $this->assertSame('@page:root', $yaml['tl_page']['news']['pid']);
        $this->assertSame('@layout:main', $yaml['tl_page']['root']['layout']);
        $this->assertSame(9, $yaml['tl_page']['news']['layout']);
        $this->assertSame('@page:news', $yaml['tl_article']['news']['pid']);
        // tl_content: pid through ptable; listId and jumpTo-like columns
        $this->assertSame('@article:news', $yaml['tl_content']['content-7']['pid']);
        $this->assertSame('@list:list-1', $yaml['tl_content']['content-7']['flare_listId']);
        $this->assertSame('@page:news', $yaml['tl_content']['content-7']['flare_jumpToListView']);
        $this->assertSame('@news:first', $yaml['tl_content']['content-8']['pid']);
        // an id that is not in the export stays raw
        $this->assertSame(77, $yaml['tl_content']['content-8']['flare_listId']);
        $this->assertSame('@page:news', $yaml['tl_news_archive']['news_archive-3']['jumpTo']);
        // a foreign key into a table that is not exported stays raw
        $this->assertSame(1, $yaml['tl_news']['first']['author']);
        $this->assertSame('@news_archive:news_archive-3', $yaml['tl_news']['first']['pid']);
        $this->assertSame('@page:news', $yaml['tl_flare_list']['list-1']['jumpToReader']);
    }

    public function testNamesFallBackToTableAndIdWhenAliasIsMissingOrDuplicate(): void
    {
        $yaml = $this->export([
            'tl_page' => [
                ['id' => 1, 'alias' => 'same'],
                ['id' => 2, 'alias' => 'same'],
                ['id' => 3, 'alias' => ''],
                ['id' => 4, 'alias' => 'unique'],
            ],
        ]);

        $this->assertSame(['page-1', 'page-2', 'page-3', 'unique'], array_keys($yaml['tl_page']));
    }

    public function testTwoRecordsWithTheSameNameAreRefusedInsteadOfOverwritten(): void
    {
        $dataset = new Dataset();
        $dataset->add(new NeutralRecord('tl_page', 'twin', 1, ['title' => 'One'], [], 'sync'));
        $dataset->add(new NeutralRecord('tl_page', 'twin', 2, ['title' => 'Two'], [], 'sync'));
        $dca = $this->createStub(DcaReferences::class);
        $dca->method('columnTargets')->willReturn([]);

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('two records are named "twin"');

        (new YamlExporter($dca))->write($dataset, $this->dir, []);
    }

    public function testTheExportDirectoryIsReplacedWhole(): void
    {
        mkdir($this->dir . '/sub', 0777, true);
        file_put_contents($this->dir . '/old.yaml', 'tl_news: {}');
        file_put_contents($this->dir . '/sub/leftover.txt', 'x');

        $this->export(['tl_page' => [['id' => 1, 'alias' => 'a']]]);

        $this->assertSame(['tl_page.yaml'], array_values(array_diff(scandir($this->dir) ?: [], ['.', '..'])));
    }

    public function testTstampIsNotExported(): void
    {
        $yaml = $this->export(['tl_page' => [['id' => 1, 'alias' => 'a', 'tstamp' => 1700000000, 'title' => 'T']]]);

        $this->assertSame(['_id' => 1, 'alias' => 'a', 'title' => 'T'], $yaml['tl_page']['a']);
    }

    public function testAFailedExportLeavesTheOldOneAndNoTemporaryDirectory(): void
    {
        mkdir($this->dir, 0777, true);
        file_put_contents($this->dir . '/old.yaml', 'tl_news: {}');

        try {
            $this->export(['tl_page' => [['id' => 1, 'alias' => 'a', 'title' => '@mention']]]);
            $this->fail('An @ value must fail the export.');
        } catch (\RuntimeException) {
        }

        $this->assertSame(['old.yaml'], array_values(array_diff(scandir($this->dir) ?: [], ['.', '..'])));
        $this->assertSame(
            [basename($this->dir)],
            array_values(array_filter(
                array_diff(scandir(dirname($this->dir)) ?: [], ['.', '..']),
                fn (string $f): bool => str_contains($f, basename($this->dir)),
            )),
        );
    }

    public function testAnExportIntoAMissingDirectoryCreatesIt(): void
    {
        $this->dir .= '/nested/export';

        $this->export(['tl_page' => [['id' => 1, 'alias' => 'a']]]);

        $this->assertFileExists($this->dir . '/tl_page.yaml');
    }

    public function testAnAtSignValueIsRefusedBecauseTheLoaderWouldReadItAsAReference(): void
    {
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('tl_page "a" column "title"');

        $this->export(['tl_page' => [['id' => 1, 'alias' => 'a', 'title' => '@mention']]]);
    }

    /**
     * @param array<string, list<array<string, mixed>>> $rows
     * @param array<string, array<int, string>> $externalNames
     * @return array<string, array<string, array<string, mixed>>> The parsed files, by table
     */
    private function export(array $rows, array $externalNames = []): array
    {
        $dataset = (new Reader($this->createStub(Connection::class), new Translator()))
            ->fromRows($rows, $this->schemas(), new Contao57());

        $dca = new class implements DcaReferences {
            public function parentTable(string $table): ?string
            {
                $parents = [
                    'tl_article' => 'tl_page',
                    'tl_news' => 'tl_news_archive',
                    'tl_flare_filter' => 'tl_flare_list',
                ];

                return $parents[$table] ?? null;
            }

            public function columnTargets(string $table): array
            {
                return ['tl_news' => ['author' => 'tl_user'], 'tl_content' => ['module' => 'tl_module']][$table] ?? [];
            }
        };

        (new YamlExporter($dca))->write($dataset, $this->dir, $externalNames);

        $parsed = [];

        foreach (glob($this->dir . '/*.yaml') ?: [] as $file) {
            $parsed[basename($file, '.yaml')] = Yaml::parseFile($file)[basename($file, '.yaml')];
        }

        return $parsed;
    }

    /**
     * @return array<string, TableSchema>
     */
    private function schemas(): array
    {
        $int = ['type' => 'integer', 'default' => '0', 'nullable' => false];
        $str = ['type' => 'string', 'default' => '', 'nullable' => false];
        $text = ['type' => 'text', 'default' => null, 'nullable' => true];
        $flag = ['type' => 'string', 'default' => '', 'nullable' => false];
        $base = ['id' => $int, 'tstamp' => $int, 'pid' => $int, 'sorting' => $int, 'title' => $str, 'alias' => $str];
        $columns = [
            'tl_page' => $base + ['layout' => $int],
            'tl_article' => $base,
            'tl_content' => $base + [
                'ptable' => $str, 'flare_listId' => $int, 'flare_jumpToListView' => $int, 'module' => $int,
            ],
            'tl_news_archive' => $base + ['jumpTo' => $int],
            'tl_news' => $base + ['author' => $int],
            'tl_flare_list' => $base + ['jumpToReader' => $int],
            'tl_flare_filter' => $base + [
                'type' => $str, 'published' => $flag, 'elm_whitelistParents' => $text, 'ctl_options' => $text,
                'legacyBackfilled' => $flag, 'calendarLimitRetired' => $flag, 'calendarColumnsFilled' => $flag,
            ],
        ];

        $schemas = [];

        foreach ($columns as $table => $tableColumns) {
            $schemas[$table] = new TableSchema($table, $tableColumns);
        }

        return $schemas;
    }

    private function remove(string $path): void
    {
        if (is_file($path)) {
            unlink($path);

            return;
        }

        foreach (is_dir($path) ? array_diff(scandir($path) ?: [], ['.', '..']) : [] as $entry) {
            $this->remove($path . '/' . $entry);
        }

        if (is_dir($path)) {
            rmdir($path);
        }
    }
}
