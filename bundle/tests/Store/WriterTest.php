<?php

declare(strict_types=1);

namespace HeimrichHannot\FlareSandbox\Tests\Store;

use Doctrine\DBAL\Connection;
use HeimrichHannot\FlareSandbox\Record\Dataset;
use HeimrichHannot\FlareSandbox\Record\NeutralRecord;
use HeimrichHannot\FlareSandbox\Store\SchemaReader;
use HeimrichHannot\FlareSandbox\Store\Writer;
use HeimrichHannot\FlareSandbox\Tests\Sync\SyncDatabase;
use HeimrichHannot\FlareSandbox\Translation\Rules\Contao413;
use HeimrichHannot\FlareSandbox\Translation\Translator;
use PHPUnit\Framework\TestCase;

final class WriterTest extends TestCase
{
    private Connection $connection;

    protected function setUp(): void
    {
        $this->connection = SyncDatabase::create();
    }

    public function testTheYamlLoadStampsRecordsWithoutOrWithZeroTstamp(): void
    {
        $this->replace([
            new NeutralRecord('tl_page', 'a', 1, ['title' => 'No tstamp'], [], 'x'),
            new NeutralRecord('tl_page', 'b', 2, ['title' => 'Zero', 'tstamp' => 0], [], 'x'),
            new NeutralRecord('tl_page', 'c', 3, ['title' => 'Own', 'tstamp' => 1234], [], 'x'),
        ], fillTstamp: true);

        $stamps = array_map('intval', $this->connection->fetchFirstColumn('SELECT tstamp FROM tl_page ORDER BY id'));

        $this->assertGreaterThan(1_000_000, $stamps[0]);
        $this->assertGreaterThan(1_000_000, $stamps[1]);
        $this->assertSame(1234, $stamps[2]);
    }

    public function testAnyOtherWriteKeepsTheTstampAsItIs(): void
    {
        $this->replace([
            new NeutralRecord('tl_page', 'draft', 1, ['title' => 'Draft', 'tstamp' => 0], [], 'x'),
        ]);

        $this->assertSame('0', (string) $this->connection->fetchOne('SELECT tstamp FROM tl_page'));
    }

    public function testOmittedColumnsGetTheLeadsDefaultWhereTheTargetHasThem(): void
    {
        $this->replace(
            [new NeutralRecord('tl_page', 'a', 1, ['title' => 'Home'], [], 'x')],
            ['tl_page' => ['alias' => 'lead-default', 'title' => 'ignored', 'noSuchColumn' => 'x', 'dns' => null]],
        );

        $row = $this->connection->fetchAssociative('SELECT title, alias, dns FROM tl_page');

        $this->assertSame(['title' => 'Home', 'alias' => 'lead-default', 'dns' => ''], $row);
    }

    /**
     * @param list<NeutralRecord> $records
     * @param array<string, array<string, mixed>> $defaults
     */
    private function replace(array $records, array $defaults = [], bool $fillTstamp = false): void
    {
        $dataset = new Dataset();

        foreach ($records as $record) {
            $dataset->add($record);
        }

        (new Writer($this->connection, new Translator()))->replace(
            $dataset,
            (new SchemaReader($this->connection))->read(['tl_page']),
            new Contao413(),
            ['tl_page'],
            $defaults,
            $fillTstamp,
        );
    }
}
