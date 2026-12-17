<?php

declare(strict_types=1);

namespace HeimrichHannot\FlareSandbox\Tests\Translation\Rules;

use HeimrichHannot\FlareSandbox\Record\NeutralRecord;
use HeimrichHannot\FlareSandbox\Translation\Rules\RulesCatalog;
use HeimrichHannot\FlareSandbox\Translation\TableSchema;
use HeimrichHannot\FlareSandbox\Translation\TranslationException;
use HeimrichHannot\FlareSandbox\Translation\Translator;
use PHPUnit\Framework\TestCase;

final class VersionRulesTest extends TestCase
{
    /**
     * @return iterable<string, array{string}>
     */
    public static function olderVersions(): iterable
    {
        yield '4.13' => ['4.13'];
        yield '5.3' => ['5.3'];
    }

    /**
     * @dataProvider olderVersions
     */
    public function testSearchIndexerBecomesNoSearch(string $versionKey): void
    {
        $schema = $this->schema('tl_page', ['noSearch' => 'string', 'dns' => 'string']);
        $rules = RulesCatalog::forVersionKey($versionKey);
        $translator = new Translator();

        $never = $translator->toTarget($this->page(['searchIndexer' => 'never_index']), $schema, $rules);
        $this->assertSame('1', $never->values['noSearch']);
        $this->assertArrayNotHasKey('searchIndexer', $never->values);
        $this->assertSame([], $never->warnings);

        $always = $translator->toTarget($this->page(['searchIndexer' => 'always_index']), $schema, $rules);
        $this->assertSame('', $always->values['noSearch']);
        $this->assertCount(1, $always->warnings);

        $this->assertSame(
            ['searchIndexer' => 'never_index'],
            $translator->toNeutral('tl_page', ['noSearch' => '1'], $schema, $rules),
        );
    }

    /**
     * @dataProvider olderVersions
     */
    public function testANewColumnIsDroppedWithAWarning(string $versionKey): void
    {
        $row = (new Translator())->toTarget(
            new NeutralRecord('tl_content', 'video', 1, ['title' => 'A video'], [], 'sync#video'),
            $this->schema('tl_content', ['type' => 'string']),
            RulesCatalog::forVersionKey($versionKey),
        );

        $this->assertArrayNotHasKey('title', $row->values);
        $this->assertCount(1, $row->warnings);
    }

    public function testAPlayerStartIsANumberOnContao413(): void
    {
        $schema = $this->schema('tl_content', ['playerStart' => 'integer']);
        $rules = RulesCatalog::forVersionKey('4.13');
        $translator = new Translator();
        $record = static fn (string $start): NeutralRecord
            => new NeutralRecord('tl_content', 'video', 1, ['playerStart' => $start], [], 'sync#video');

        $this->assertSame(12, $translator->toTarget($record('12'), $schema, $rules)->values['playerStart']);
        $this->assertSame(
            ['playerStart' => '12'],
            $translator->toNeutral('tl_content', ['playerStart' => 12], $schema, $rules),
        );

        $this->expectException(TranslationException::class);
        $this->expectExceptionMessage('sync#video: column "playerStart"');

        $translator->toTarget($record('1:30'), $schema, $rules);
    }

    /**
     * @param array<string, mixed> $values
     */
    private function page(array $values): NeutralRecord
    {
        return new NeutralRecord('tl_page', 'home', 1, $values, [], 'sync#home');
    }

    /**
     * @param array<string, string> $columns
     */
    private function schema(string $table, array $columns): TableSchema
    {
        $definitions = ['id' => ['type' => 'integer', 'default' => null, 'nullable' => false]];

        foreach ($columns as $column => $type) {
            $definitions[$column] = ['type' => $type, 'default' => null, 'nullable' => false];
        }

        return new TableSchema($table, $definitions);
    }
}
