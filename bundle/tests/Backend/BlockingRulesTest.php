<?php

declare(strict_types=1);

namespace HeimrichHannot\FlareSandbox\Tests\Backend;

use HeimrichHannot\FlareSandbox\Backend\BlockingRules;
use PHPUnit\Framework\TestCase;

final class BlockingRulesTest extends TestCase
{
    private function newsDca(): array
    {
        return [
            'config' => ['dataContainer' => 'Table'],
            'palettes' => [
                '__selector__' => ['addImage', 'addEnclosure', 'source'],
                'default' => '{title_legend},headline,alias;{image_legend},addImage;'
                    . '{enclosure_legend},addEnclosure;{source_legend},source',
                'image' => '{title_legend},name;{source_legend},singleSRC,size',
            ],
            'subpalettes' => [
                'addImage' => 'singleSRC,size,floating',
                'addEnclosure' => 'enclosure',
                'source_external' => 'url',
            ],
            'fields' => [
                'headline' => ['inputType' => 'text'],
                'singleSRC' => ['inputType' => 'fileTree'],
                'enclosure' => ['inputType' => 'fileTree'],
                'size' => ['inputType' => 'imageSize'],
            ],
            'list' => [
                'operations' => [
                    'edit' => ['href' => 'table=tl_news'],
                    'editheader' => ['href' => 'act=edit'],
                    'copy' => ['href' => 'act=copy'],
                    'delete' => ['href' => 'act=delete'],
                    'toggle' => ['href' => 'act=toggle&amp;field=published'],
                    'show' => ['href' => 'act=show'],
                ],
                'global_operations' => [
                    'all' => ['href' => 'act=select'],
                    'toggleNodes' => ['href' => 'ptg=all'],
                    'import' => ['href' => 'key=import'],
                ],
            ],
        ];
    }

    public function testTheLeadLosesFileFieldsInSyncedTables(): void
    {
        $dca = BlockingRules::forDca($this->newsDca(), true, true);

        $this->assertSame(['source'], $dca['palettes']['__selector__']);
        $this->assertSame('{title_legend},headline,alias;{source_legend},source', $dca['palettes']['default']);
        $this->assertSame('{title_legend},name;{source_legend},size', $dca['palettes']['image']);
        $this->assertSame(['source_external' => 'url'], $dca['subpalettes']);
        $this->assertArrayHasKey('singleSRC', $dca['fields'], 'field definitions stay');
    }

    public function testTheLeadKeepsNonFileFields(): void
    {
        $dca = BlockingRules::forDca($this->newsDca(), true, true);
        $this->assertStringContainsString('headline,alias', $dca['palettes']['default']);
        $this->assertSame($this->newsDca()['list'], $dca['list']);
        $this->assertSame($this->newsDca(), BlockingRules::forDca($this->newsDca(), true, false));
    }

    public function testFollowersGetEveryTableReadOnly(): void
    {
        foreach ([true, false] as $synced) {
            $dca = BlockingRules::forDca($this->newsDca(), false, $synced);

            foreach (['closed', 'notEditable', 'notDeletable', 'notCopyable', 'notSortable', 'notCreatable'] as $flag) {
                $this->assertTrue($dca['config'][$flag], $flag);
            }

            $this->assertSame('Table', $dca['config']['dataContainer']);
            $this->assertSame(['edit', 'show'], \array_keys($dca['list']['operations']));
            $this->assertSame(['toggleNodes'], \array_keys($dca['list']['global_operations']));
        }
    }

    public function testTheLeadKeepsTheJobsModule(): void
    {
        $this->assertSame(
            ['content' => ['sandbox_jobs' => []]],
            BlockingRules::leadModules(['content' => ['sandbox_jobs' => [], 'comments' => []]]),
        );
    }

    public function testContentTypesWithFileFieldsAreRemoved(): void
    {
        $this->assertSame(['image'], BlockingRules::typesWithFileFields($this->newsDca()));

        $beMod = [
            'content' => ['article' => [], 'form' => []],
            'accounts' => ['user' => []],
            'design' => ['themes' => [], 'flare' => []],
        ];
        $this->assertSame(
            ['content' => ['article' => []], 'design' => ['flare' => []]],
            BlockingRules::leadModules($beMod),
        );
    }
}
