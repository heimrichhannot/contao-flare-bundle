<?php

declare(strict_types=1);

namespace HeimrichHannot\FlareSandbox\Tests\Translation;

use HeimrichHannot\FlareSandbox\Record\Dataset;
use HeimrichHannot\FlareSandbox\Record\NeutralRecord;
use HeimrichHannot\FlareSandbox\Reference\ReferenceResolver;
use HeimrichHannot\FlareSandbox\Translation\Rule\AbsentColumn;
use HeimrichHannot\FlareSandbox\Translation\Rule\ConvertValue;
use HeimrichHannot\FlareSandbox\Translation\Rule\LossyValue;
use HeimrichHannot\FlareSandbox\Translation\Rule\RenameColumn;
use HeimrichHannot\FlareSandbox\Translation\Rule\Rule;
use HeimrichHannot\FlareSandbox\Translation\TableSchema;
use HeimrichHannot\FlareSandbox\Translation\TranslationException;
use HeimrichHannot\FlareSandbox\Translation\Translator;
use HeimrichHannot\FlareSandbox\Translation\VersionRules;
use PHPUnit\Framework\TestCase;

final class TranslatorTest extends TestCase
{
    private Translator $translator;

    protected function setUp(): void
    {
        $this->translator = new Translator();
    }

    public function testAnUnknownColumnIsAnErrorNamingFileRecordAndKey(): void
    {
        $record = $this->record('tl_flare_filter', 'archive', ['title' => 'Archive', 'elm_doesNotExist' => 'x']);

        try {
            $this->translator->toTarget($record, $this->schema('tl_flare_filter', ['title']), $this->rules());
            $this->fail('An unknown column must stop the translation.');
        } catch (TranslationException $e) {
            $this->assertStringContainsString('custom/flare.yaml', $e->getMessage());
            $this->assertStringContainsString('archive', $e->getMessage());
            $this->assertStringContainsString('elm_doesNotExist', $e->getMessage());
        }
    }

    public function testAnIdColumnThatDiffersFromTheRecordIdIsAnError(): void
    {
        $schema = $this->schema('tl_page', ['title', 'dns']);

        $record = $this->record('tl_page', 'home', ['id' => '5'], 5);

        $same = $this->translator->toTarget($record, $schema, $this->rules());
        $this->assertSame(5, $same->values['id']);

        $this->expectException(TranslationException::class);
        $this->expectExceptionMessage('custom/flare.yaml#home: column "id" is 5, but the record\'s id is 8');

        $this->translator->toTarget($this->record('tl_page', 'home', ['id' => 5], 8), $schema, $this->rules());
    }

    public function testAnIdOverrideThatDiffersFromTheRecordIdIsAnError(): void
    {
        $record = new NeutralRecord('tl_page', 'home', 8, [], ['4.13' => ['id' => 5]], 'default/pages.yaml#home');

        $this->expectException(TranslationException::class);
        $this->expectExceptionMessage('default/pages.yaml#home: _versions "4.13": column "id" is 5');

        $this->translator->toTarget($record, $this->schema('tl_page', ['dns']), $this->rules());
    }

    public function testADroppedNonDefaultValueWarns(): void
    {
        $record = $this->record('tl_page', 'home', ['title' => 'Home', 'searchIndexer' => 'never_index']);
        $rules = $this->rules(new AbsentColumn('tl_page', 'searchIndexer'));

        $row = $this->translator->toTarget($record, $this->schema('tl_page', ['title', 'dns']), $rules);

        $this->assertArrayNotHasKey('searchIndexer', $row->values);
        $this->assertCount(1, $row->warnings);
        $this->assertStringContainsString('custom/flare.yaml#home', $row->warnings[0]);
        $this->assertStringContainsString('searchIndexer', $row->warnings[0]);
    }

    public function testADroppedDefaultValueIsSilent(): void
    {
        $rules = $this->rules(new AbsentColumn('tl_page', 'searchIndexer'));
        $schema = $this->schema('tl_page', ['title', 'dns']);

        foreach (['', null, 0, '0', false, []] as $empty) {
            $record = $this->record('tl_page', 'home', ['title' => 'Home', 'searchIndexer' => $empty]);
            $row = $this->translator->toTarget($record, $schema, $rules);

            $this->assertArrayNotHasKey('searchIndexer', $row->values);
            $this->assertSame([], $row->warnings, var_export($empty, true));
        }
    }

    public function testARenamedColumnIsWrittenUnderTheTargetName(): void
    {
        $rules = $this->rules(new RenameColumn('tl_layout', 'newName', 'oldName'));
        $schema = $this->schema('tl_layout', ['oldName']);

        $row = $this->translator->toTarget($this->record('tl_layout', 'main', ['newName' => 'x'], 5), $schema, $rules);

        $this->assertSame(['id' => 5, 'oldName' => 'x'], $row->values);
        $this->assertSame('integer', $row->types['id']);
        $this->assertSame('string', $row->types['oldName']);

        $neutral = $this->translator->toNeutral('tl_layout', ['id' => 5, 'oldName' => 'x'], $schema, $rules);

        $this->assertSame(['id' => 5, 'newName' => 'x'], $neutral);
    }

    public function testAConvertedValueIsConvertedBack(): void
    {
        $rules = $this->rules(new ConvertValue(
            'tl_content',
            'playerStart',
            static fn (mixed $value): int => (int) $value,
            static fn (mixed $value): string => (string) $value,
        ));
        $schema = $this->schema('tl_content', ['playerStart' => 'integer']);

        $record = $this->record('tl_content', 'video', ['playerStart' => '12']);

        $row = $this->translator->toTarget($record, $schema, $rules);
        $this->assertSame(12, $row->values['playerStart']);

        $this->assertSame(
            ['playerStart' => '12'],
            $this->translator->toNeutral('tl_content', ['playerStart' => 12], $schema, $rules),
        );
    }

    public function testAnUnconvertibleValueIsAnErrorNamingRecordAndColumn(): void
    {
        $rules = $this->rules(new ConvertValue(
            'tl_content',
            'playerStart',
            static fn (mixed $value): never => throw new \UnexpectedValueException('not a number: ' . $value),
            static fn (mixed $value): mixed => $value,
        ));

        $this->expectException(TranslationException::class);
        $this->expectExceptionMessage('custom/flare.yaml#video: column "playerStart": not a number: soon');

        $this->translator->toTarget(
            $this->record('tl_content', 'video', ['playerStart' => 'soon']),
            $this->schema('tl_content', ['playerStart' => 'integer']),
            $rules,
        );
    }

    public function testALossyConversionWarnsAndWritesTheReplacement(): void
    {
        $rules = $this->rules(new ConvertValue(
            'tl_page',
            'searchIndexer',
            static fn (mixed $value): never => throw new LossyValue('', 'no "always" in this version'),
            static fn (mixed $value): mixed => $value,
        ));

        $row = $this->translator->toTarget(
            $this->record('tl_page', 'home', ['searchIndexer' => 'always_index']),
            $this->schema('tl_page', ['searchIndexer', 'dns']),
            $rules,
        );

        $this->assertSame('', $row->values['searchIndexer']);
        $this->assertSame(
            ['custom/flare.yaml#home: column "searchIndexer": no "always" in this version (value \'always_index\')'],
            $row->warnings,
        );
    }

    public function testListsAreSerializedAfterReferencesResolve(): void
    {
        $dataset = new Dataset();
        $dataset->add(new NeutralRecord('tl_news_archive', 'default', 4, ['title' => 'News'], [], 'a.yaml#default'));
        $dataset->add(new NeutralRecord('tl_flare_filter', 'archive', null, [
            'elm_whitelistParents' => ['@news_archive:default'],
            'outputs' => ['list_view'],
        ], [], 'a.yaml#archive'));

        $resolver = new ReferenceResolver();
        $filter = $resolver->resolve($resolver->assignIds($dataset)->records('tl_flare_filter')[0]);
        $schema = $this->schema('tl_flare_filter', ['elm_whitelistParents' => 'blob', 'outputs' => 'blob']);

        $row = $this->translator->toTarget($filter, $schema, $this->rules());

        $this->assertSame(serialize([4]), $row->values['elm_whitelistParents']);
        $this->assertSame(serialize(['list_view']), $row->values['outputs']);
    }

    public function testBooleansFollowTheColumnType(): void
    {
        $schema = $this->schema('tl_news', [
            'published' => 'string',
            'featured' => 'string',
            'noComments' => 'boolean',
            'addImage' => 'boolean',
        ]);
        $record = $this->record('tl_news', 'n1', [
            'published' => true,
            'featured' => false,
            'noComments' => true,
            'addImage' => false,
        ]);

        $row = $this->translator->toTarget($record, $schema, $this->rules());

        $this->assertSame('1', $row->values['published']);
        $this->assertSame('', $row->values['featured']);
        $this->assertSame(1, $row->values['noComments']);
        $this->assertSame(0, $row->values['addImage']);
    }

    public function testDefaultsFillOmittedColumnsThroughTheRulesAndSkipWhatTheTargetLacks(): void
    {
        $schema = new TableSchema('tl_news', [
            'id' => ['type' => 'integer', 'default' => null, 'nullable' => false],
            'title' => ['type' => 'string', 'default' => null, 'nullable' => true],
            'oldName' => ['type' => 'string', 'default' => null, 'nullable' => true],
            'flag' => ['type' => 'string', 'default' => null, 'nullable' => false],
            'notNull' => ['type' => 'string', 'default' => null, 'nullable' => false],
        ]);
        $record = $this->record('tl_news', 'n', ['title' => 'Own'], 1);

        $row = $this->translator->toTarget($record, $schema, $this->rules(
            new RenameColumn('tl_news', 'newName', 'oldName'),
            new AbsentColumn('tl_news', 'gone'),
        ), [
            'title' => 'default title',
            'newName' => 'renamed default',
            'gone' => 'x',
            'unknown' => 'y',
            'flag' => true,
            'notNull' => null,
        ]);

        $this->assertSame(['id' => 1, 'title' => 'Own', 'oldName' => 'renamed default', 'flag' => '1'], $row->values);
        $this->assertSame([], $row->warnings);
    }

    public function testTheRootPageDnsIsAlwaysEmpty(): void
    {
        $schema = $this->schema('tl_page', ['type', 'dns']);

        $root = $this->translator->toTarget(
            $this->record('tl_page', 'root', ['type' => 'root', 'dns' => 'example.org']),
            $schema,
            $this->rules(),
        );
        $other = $this->translator->toTarget(
            $this->record('tl_page', 'news', ['type' => 'regular']),
            $schema,
            $this->rules(),
        );

        $this->assertSame('', $root->values['dns']);
        $this->assertSame('', $other->values['dns']);

        $overridden = $this->translator->toTarget(
            new NeutralRecord('tl_page', 'root', 1, ['type' => 'root'], ['4.13' => ['dns' => 'example.org']], 'p#root'),
            $schema,
            $this->rules(),
        );

        $this->assertSame('', $overridden->values['dns']);
    }

    public function testMarkersAreSetWhenTheColumnExistsAndNeverExported(): void
    {
        $schema = $this->schema('tl_flare_filter', ['title', 'legacyBackfilled']);

        $row = $this->translator->toTarget(
            $this->record('tl_flare_filter', 'archive', ['title' => 'Archive']),
            $schema,
            $this->rules(),
        );

        $this->assertSame('1', $row->values['legacyBackfilled']);
        $this->assertArrayNotHasKey('calendarLimitRetired', $row->values);

        $overridden = $this->translator->toTarget(
            new NeutralRecord('tl_flare_filter', 'a', 1, [], ['4.13' => ['legacyBackfilled' => '0']], 'f#a'),
            $schema,
            $this->rules(),
        );
        $this->assertSame('1', $overridden->values['legacyBackfilled']);
        $this->assertArrayNotHasKey('calendarColumnsFilled', $row->values);

        $neutral = $this->translator->toNeutral(
            'tl_flare_filter',
            ['id' => 1, 'title' => 'Archive', 'legacyBackfilled' => '1'],
            $schema,
            $this->rules(),
        );

        $this->assertSame(['id' => 1, 'title' => 'Archive'], $neutral);
    }

    public function testAVersionOverrideWinsOverTheRules(): void
    {
        $rules = $this->rules(
            new RenameColumn('tl_layout', 'newName', 'oldName'),
            new ConvertValue('tl_layout', 'cols', static fn (): string => 'converted', static fn ($v) => $v),
        );
        $schema = $this->schema('tl_layout', ['oldName', 'cols']);
        $record = new NeutralRecord('tl_layout', 'main', 1, ['newName' => 'neutral', 'cols' => '2cll'], [
            '4.13' => ['oldName' => 'override', 'cols' => '1cl', 'enabled' => true],
            '5.3' => ['oldName' => 'not this version'],
        ], 'default/theme.yaml#main');

        $row = $this->translator->toTarget($record, $this->schema('tl_layout', [
            'oldName',
            'cols',
            'enabled' => 'boolean',
        ]), $rules);

        $this->assertSame('override', $row->values['oldName']);
        $this->assertSame('1cl', $row->values['cols']);
        $this->assertSame(1, $row->values['enabled']);

        $this->expectException(TranslationException::class);
        $this->expectExceptionMessage('default/theme.yaml#main');
        $this->translator->toTarget($record, $schema, $rules);
    }

    /**
     * @param array<string, mixed> $values
     */
    private function record(string $table, string $name, array $values, ?int $id = null): NeutralRecord
    {
        return new NeutralRecord($table, $name, $id, $values, [], 'custom/flare.yaml#' . $name);
    }

    /**
     * @param array<int|string, string> $columns Column names (type string) or column => DBAL type name
     */
    private function schema(string $table, array $columns): TableSchema
    {
        $definitions = ['id' => ['type' => 'integer', 'default' => null, 'nullable' => false]];

        foreach ($columns as $key => $value) {
            [$column, $type] = \is_int($key) ? [$value, 'string'] : [$key, $value];
            $definitions[$column] = ['type' => $type, 'default' => null, 'nullable' => true];
        }

        return new TableSchema($table, $definitions);
    }

    private function rules(Rule ...$rules): VersionRules
    {
        return new class ($rules) implements VersionRules {
            /**
             * @param list<Rule> $rules
             */
            public function __construct(private readonly array $rules)
            {
            }

            public function versionKey(): string
            {
                return '4.13';
            }

            public function rules(): array
            {
                return $this->rules;
            }
        };
    }
}
