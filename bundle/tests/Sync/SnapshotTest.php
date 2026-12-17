<?php

declare(strict_types=1);

namespace HeimrichHannot\FlareSandbox\Tests\Sync;

use HeimrichHannot\FlareSandbox\Record\Dataset;
use HeimrichHannot\FlareSandbox\Record\NeutralRecord;
use HeimrichHannot\FlareSandbox\Sync\Snapshot;
use PHPUnit\Framework\TestCase;

final class SnapshotTest extends TestCase
{
    public function testARoundTripKeepsGenerationIdsNamesAndValues(): void
    {
        $uuid = hex2bin('9e3a5bd1c2f011eeb1a40242ac120002');
        $dataset = new Dataset();
        $dataset->add(new NeutralRecord('tl_page', 'home', 1, ['title' => 'Home', 'published' => 1], [], 'export'));
        $dataset->add(new NeutralRecord('tl_content', 'tl_content-9', 9, [
            'singleSRC' => $uuid,
            'multiSRC' => [$uuid],
            'headline' => ['unit' => 'h2', 'value' => 'Grüße'],
        ], [], 'export'));

        $copy = Snapshot::fromJson((new Snapshot(5, 'contao57', $dataset))->toJson());

        $this->assertSame(5, $copy->generation);
        $this->assertSame('contao57', $copy->source);
        $this->assertSame(['tl_page', 'tl_content'], $copy->records->tables());

        $page = $copy->records->records('tl_page')[0];
        $this->assertSame([1, 'home', ['title' => 'Home', 'published' => 1]], [$page->id, $page->name, $page->values]);

        $content = $copy->records->records('tl_content')[0];
        $this->assertSame($uuid, $content->values['singleSRC']);
        $this->assertSame([$uuid], $content->values['multiSRC']);
        $this->assertSame(['unit' => 'h2', 'value' => 'Grüße'], $content->values['headline']);
    }

    public function testRecordSourcesNameTheSnapshotTableAndRecord(): void
    {
        $dataset = new Dataset();
        $dataset->add(new NeutralRecord('tl_news', 'news-1', 1, [], [], 'export'));

        $record = Snapshot::fromJson((new Snapshot(3, 'contao57', $dataset))->toJson())->records->records('tl_news')[0];

        $this->assertSame('contao57 generation 3: tl_news#news-1', $record->source);
    }

    public function testTheLeadsDefaultsTravelWithTheSnapshot(): void
    {
        $defaults = ['tl_page' => ['useSSL' => false, 'alias' => '', 'note' => null], 'tl_news' => ['pid' => 0]];

        $copy = Snapshot::fromJson((new Snapshot(2, 'contao57', new Dataset(), $defaults))->toJson());

        $this->assertSame($defaults, $copy->defaults);
    }

    public function testASnapshotWithoutDefaultsHasNone(): void
    {
        $this->assertSame([], Snapshot::fromJson('{"generation": 1, "source": "s", "tables": {}}')->defaults);
    }

    public function testMalformedJsonIsRejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        Snapshot::fromJson('{"generation": "two"}');
    }
}
