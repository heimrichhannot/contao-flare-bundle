<?php

declare(strict_types=1);

namespace HeimrichHannot\FlareSandbox\Export;

use HeimrichHannot\FlareSandbox\Fixture\FixtureReader;
use HeimrichHannot\FlareSandbox\Record\Dataset;
use Symfony\Component\Yaml\Yaml;

/**
 * Writes a Dataset as the fixtures' YAML, one file per table, so a human can move records into `fixtures/default/`.
 *
 * Every record keeps its `_id`; `tstamp` is not exported (the load stamps every record with its time). References to
 * other records become `@alias:name`; an id with no name stays raw.
 */
final class YamlExporter
{
    /** Columns whose value is a record of a fixed table, whatever the DCA says. */
    private const FIXED_TARGETS = [
        'layout' => 'tl_layout',
        'subpageLayout' => 'tl_layout',
        'flare_listId' => 'tl_flare_list',
    ];

    public function __construct(private readonly DcaReferences $dca)
    {
    }

    /**
     * Replaces $dir with the dataset's files, atomically: they are written to a hidden sibling directory first, which
     * then takes the place of $dir, so a failure leaves the old export as it was.
     *
     * @param array<string, array<int, string>> $externalNames Table => id => record name, for tables that are not in
     *        the dataset (layouts, themes, modules: their names come from the fixtures)
     */
    public function write(Dataset $dataset, string $dir, array $externalNames = []): void
    {
        $names = $externalNames;

        foreach ($dataset->tables() as $table) {
            foreach ($dataset->records($table) as $record) {
                $names[$table][(int) $record->id] = $record->name;
            }
        }

        $files = [];

        foreach ($dataset->tables() as $table) {
            $records = [];

            foreach ($dataset->records($table) as $record) {
                $values = ['_id' => $record->id];

                foreach ($record->values as $column => $value) {
                    if ('tstamp' === $column) {
                        continue;
                    }

                    $this->assertNoReferenceLookalike($value, $table, $record->name, (string) $column);
                    $values[$column] = $this->reference($table, (string) $column, $value, $record->values, $names)
                        ?? $value;
                }

                if (array_key_exists($record->name, $records)) {
                    throw new \RuntimeException(sprintf(
                        'Cannot export %s: two records are named "%s".',
                        $table,
                        $record->name,
                    ));
                }

                $records[$record->name] = $values;
            }

            $files[$table . '.yaml'] = Yaml::dump([$table => $records], 4, 2);
        }

        $dir = rtrim($dir, '/');
        $parent = dirname($dir);
        $suffix = bin2hex(random_bytes(4));
        $new = $parent . '/.' . basename($dir) . '.new-' . $suffix;
        $old = $parent . '/.' . basename($dir) . '.old-' . $suffix;

        $this->makeDirectory($new);

        try {
            foreach ($files as $file => $content) {
                if (false === file_put_contents($new . '/' . $file, $content)) {
                    throw new \RuntimeException(sprintf('Cannot write %s/%s.', $new, $file));
                }
            }

            if (is_dir($dir)) {
                if (!rename($dir, $old)) {
                    throw new \RuntimeException(sprintf('Cannot move the old export %s aside.', $dir));
                }

                if (!rename($new, $dir)) {
                    rename($old, $dir);

                    throw new \RuntimeException(sprintf('Cannot move the new export into %s.', $dir));
                }
            } elseif (!rename($new, $dir)) {
                throw new \RuntimeException(sprintf('Cannot move the new export into %s.', $dir));
            }
        } finally {
            $this->remove($new);
        }

        $this->remove($old);
    }

    /**
     * @param array<string, mixed> $values
     * @param array<string, array<int, string>> $names
     */
    private function reference(string $table, string $column, mixed $value, array $values, array $names): ?string
    {
        if (!is_int($value) && !(is_string($value) && ctype_digit($value))) {
            return null;
        }

        $target = $this->target($table, $column, $values);
        $name = null === $target ? null : ($names[$target][(int) $value] ?? null);
        $alias = null === $target ? null : array_search($target, FixtureReader::ALIASES, true);

        return null === $name || false === $alias ? null : sprintf('@%s:%s', $alias, $name);
    }

    /**
     * @param array<string, mixed> $values
     */
    private function target(string $table, string $column, array $values): ?string
    {
        if ('pid' === $column) {
            return match ($table) {
                'tl_page' => 'tl_page',
                'tl_content' => '' !== ($values['ptable'] ?? '') ? (string) $values['ptable'] : 'tl_article',
                default => $this->dca->parentTable($table),
            };
        }

        if (1 === preg_match('/^(flare_)?jumpTo/', $column)) {
            return 'tl_page';
        }

        return self::FIXED_TARGETS[$column] ?? $this->dca->columnTargets($table)[$column] ?? null;
    }

    /**
     * The loader reads every string starting with "@" as a reference, so such a value would not load again.
     */
    private function assertNoReferenceLookalike(mixed $value, string $table, string $name, string $column): void
    {
        if (is_array($value)) {
            foreach ($value as $item) {
                $this->assertNoReferenceLookalike($item, $table, $name, $column);
            }

            return;
        }

        if (is_string($value) && str_starts_with($value, '@')) {
            throw new \RuntimeException(sprintf(
                'Cannot export %s "%s" column "%s": the value %s starts with "@", '
                    . 'which the fixtures read as a reference.',
                $table,
                $name,
                $column,
                var_export($value, true),
            ));
        }
    }

    private function makeDirectory(string $dir): void
    {
        if (!is_dir($dir) && !mkdir($dir, 0777, true) && !is_dir($dir)) {
            throw new \RuntimeException(sprintf('Cannot create %s.', $dir));
        }
    }

    private function remove(string $path): void
    {
        if (is_link($path) || is_file($path)) {
            unlink($path);

            return;
        }

        if (!is_dir($path)) {
            return;
        }

        foreach (new \FilesystemIterator($path) as $entry) {
            $this->remove($entry->getPathname());
        }

        rmdir($path);
    }
}
