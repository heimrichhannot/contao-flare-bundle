<?php

declare(strict_types=1);

namespace HeimrichHannot\FlareSandbox\Translation;

use HeimrichHannot\FlareSandbox\Record\NeutralRecord;
use HeimrichHannot\FlareSandbox\Translation\Rule\AbsentColumn;
use HeimrichHannot\FlareSandbox\Translation\Rule\ConvertValue;
use HeimrichHannot\FlareSandbox\Translation\Rule\LossyValue;
use HeimrichHannot\FlareSandbox\Translation\Rule\RenameColumn;
use HeimrichHannot\FlareSandbox\Translation\Rule\Rule;

/**
 * Translates a neutral record (Contao 5.7 columns and formats, references resolved) to one Contao version's schema,
 * and a row of that schema back to the neutral form.
 *
 * Columns the record does not give are left out, so the database applies the schema default.
 */
final class Translator
{
    /** Flare's migration markers on tl_flare_filter: written as migrated, never part of the neutral form. */
    public const MARKERS = ['legacyBackfilled', 'calendarLimitRetired', 'calendarColumnsFilled'];

    private const MARKER_TABLE = 'tl_flare_filter';

    /** DBAL types that take a boolean as 1/0; every other type takes '1'/''. */
    private const INTEGER_TYPES = ['integer', 'smallint', 'bigint', 'boolean'];

    /**
     * @param array<string, mixed> $defaults Neutral values for columns the record leaves out (the lead's schema
     *        defaults of a snapshot): translated like the record's own, but skipped quietly when this schema has no
     *        such column, or no nullable one for a null
     */
    public function toTarget(
        NeutralRecord $record,
        TableSchema $schema,
        VersionRules $rules,
        array $defaults = [],
    ): TranslatedRow {
        $byColumn = $this->rulesByColumn($rules, $record->table);
        $values = [];
        $warnings = [];

        if (null !== $record->id) {
            $values['id'] = $record->id;
        }

        foreach ($record->values as $column => $value) {
            $column = (string) $column;

            if ('id' === $column && null !== $record->id) {
                $this->assertSameId($record, $value, 'column "id"');

                continue;
            }

            $target = $column;
            $absent = false;

            foreach ($byColumn[$column] ?? [] as $rule) {
                if ($rule instanceof AbsentColumn) {
                    $absent = true;
                } elseif ($rule instanceof RenameColumn) {
                    $target = $rule->to;
                } elseif ($rule instanceof ConvertValue) {
                    $value = $this->convert($rule->toTarget, $value, $record, $column, $warnings);
                }
            }

            if ($absent) {
                if (!$this->isEmpty($value)) {
                    $warnings[] = sprintf(
                        '%s: column "%s" dropped, Contao %s has none (value %s)',
                        $record->source,
                        $column,
                        $rules->versionKey(),
                        $this->describe($value),
                    );
                }

                continue;
            }

            if (!$schema->has($target)) {
                throw new TranslationException(sprintf(
                    '%s: unknown column "%s" (%s, Contao %s)',
                    $record->source,
                    $column,
                    $record->table,
                    $rules->versionKey(),
                ));
            }

            $values[$target] = $this->normalize($value, $schema->type($target));
        }

        foreach ($defaults as $column => $value) {
            $column = (string) $column;

            if ('id' === $column || array_key_exists($column, $record->values)) {
                continue;
            }

            $target = $column;
            $ignored = [];

            foreach ($byColumn[$column] ?? [] as $rule) {
                if ($rule instanceof AbsentColumn) {
                    continue 2;
                }

                if ($rule instanceof RenameColumn) {
                    $target = $rule->to;
                } elseif ($rule instanceof ConvertValue) {
                    $value = $this->convert($rule->toTarget, $value, $record, $column, $ignored);
                }
            }

            if (
                !$schema->has($target)
                || array_key_exists($target, $values)
                || (null === $value && !$schema->columns[$target]['nullable'])
            ) {
                continue;
            }

            $values[$target] = $this->normalize($value, $schema->type($target));
        }

        foreach ($record->versionOverrides[$rules->versionKey()] ?? [] as $column => $value) {
            $column = (string) $column;

            if (!$schema->has($column)) {
                throw new TranslationException(sprintf(
                    '%s: _versions "%s": unknown column "%s" (%s)',
                    $record->source,
                    $rules->versionKey(),
                    $column,
                    $record->table,
                ));
            }

            if ('id' === $column && null !== $record->id) {
                $this->assertSameId($record, $value, sprintf('_versions "%s": column "id"', $rules->versionKey()));
            }

            $values[$column] = $this->normalize($value, $schema->type($column));
        }

        // After the overrides: these hold for every row, whatever a record or an override says.
        if ('tl_page' === $record->table && $schema->has('dns')) {
            $values['dns'] = '';
        }

        if (self::MARKER_TABLE === $record->table) {
            foreach (self::MARKERS as $marker) {
                if ($schema->has($marker)) {
                    $values[$marker] = '1';
                }
            }
        }

        $types = [];

        foreach (array_keys($values) as $column) {
            $types[$column] = $schema->type($column);
        }

        return new TranslatedRow($values, $types, $warnings);
    }

    /**
     * The neutral form of a row read from a source schema: renamed columns get their neutral name back, converted
     * values their neutral format; markers are left out. Serialized values stay serialized strings.
     *
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    public function toNeutral(string $table, array $row, TableSchema $source, VersionRules $rules): array
    {
        $neutralName = [];
        $converters = [];

        foreach ($rules->rules() as $rule) {
            if ($rule->table() !== $table) {
                continue;
            }

            if ($rule instanceof RenameColumn) {
                $neutralName[$rule->to] = $rule->column;
            } elseif ($rule instanceof ConvertValue) {
                $converters[$rule->column] = $rule->toNeutral;
            }
        }

        $neutral = [];

        foreach ($row as $column => $value) {
            $column = (string) $column;

            if (self::MARKER_TABLE === $table && in_array($column, self::MARKERS, true)) {
                continue;
            }

            $name = $neutralName[$column] ?? $column;

            if (isset($converters[$name])) {
                $value = ($converters[$name])($value);
            }

            $neutral[$name] = $value;
        }

        return $neutral;
    }

    /**
     * @return array<string, list<Rule>>
     */
    private function rulesByColumn(VersionRules $rules, string $table): array
    {
        $byColumn = [];

        foreach ($rules->rules() as $rule) {
            if ($rule->table() === $table) {
                $byColumn[$rule->column()][] = $rule;
            }
        }

        return $byColumn;
    }

    /**
     * An `id` column must agree with the record's id (`_id` or assigned): ids are what raw references point to.
     */
    private function assertSameId(NeutralRecord $record, mixed $value, string $where): void
    {
        if (is_scalar($value) && (string) $value === (string) $record->id) {
            return;
        }

        throw new TranslationException(sprintf(
            '%s: %s is %s, but the record\'s id is %d (give the id as _id)',
            $record->source,
            $where,
            $this->describe($value),
            $record->id,
        ));
    }

    /**
     * @param \Closure(mixed): mixed $converter
     * @param list<string> $warnings A lossy conversion adds one
     */
    private function convert(
        \Closure $converter,
        mixed $value,
        NeutralRecord $record,
        string $column,
        array &$warnings,
    ): mixed {
        try {
            return $converter($value);
        } catch (LossyValue $e) {
            $warnings[] = sprintf(
                '%s: column "%s": %s (value %s)',
                $record->source,
                $column,
                $e->getMessage(),
                $this->describe($value),
            );

            return $e->replacement;
        } catch (\UnexpectedValueException $e) {
            throw new TranslationException(
                sprintf('%s: column "%s": %s', $record->source, $column, $e->getMessage()),
                0,
                $e,
            );
        }
    }

    private function normalize(mixed $value, string $type): mixed
    {
        if (is_array($value)) {
            return serialize($value);
        }

        if (is_bool($value)) {
            if (in_array($type, self::INTEGER_TYPES, true)) {
                return $value ? 1 : 0;
            }

            return $value ? '1' : '';
        }

        return $value;
    }

    private function isEmpty(mixed $value): bool
    {
        return in_array($value, ['', null, 0, '0', false, []], true);
    }

    private function describe(mixed $value): string
    {
        return is_scalar($value) ? var_export($value, true) : (string) json_encode($value);
    }
}
