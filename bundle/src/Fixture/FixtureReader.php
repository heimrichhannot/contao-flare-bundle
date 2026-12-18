<?php

declare(strict_types=1);

namespace HeimrichHannot\FlareSandbox\Fixture;

use HeimrichHannot\FlareSandbox\Record\Dataset;
use HeimrichHannot\FlareSandbox\Record\NeutralRecord;
use HeimrichHannot\FlareSandbox\Translation\Rules\RulesCatalog;
use Symfony\Component\Yaml\Exception\ParseException;
use Symfony\Component\Yaml\Yaml;

/**
 * @phpstan-type MergedRecord array{
 *     id: ?int,
 *     values: array<string, mixed>,
 *     versions: array<string, array<string, mixed>>,
 *     source: string
 * }
 *
 * Reads the YAML fixtures into a Dataset of neutral records; references stay unresolved strings.
 */
final class FixtureReader
{
    /** Reference alias => table. */
    public const ALIASES = [
        'page' => 'tl_page',
        'article' => 'tl_article',
        'content' => 'tl_content',
        'news_archive' => 'tl_news_archive',
        'news' => 'tl_news',
        'calendar' => 'tl_calendar',
        'event' => 'tl_calendar_events',
        'job_archive' => 'tl_sandbox_job_archive',
        'job' => 'tl_sandbox_job',
        'list' => 'tl_flare_list',
        'filter' => 'tl_flare_filter',
        'theme' => 'tl_theme',
        'layout' => 'tl_layout',
        'module' => 'tl_module',
    ];

    /** @var list<string> */
    private array $notices = [];

    /** @var list<string> */
    private array $syncedTables = [];

    /**
     * Load order: `default/` (without the synced tables while an export exists), then `custom/export/`, then the
     * other files of `custom/` in path order.
     *
     * @param list<string> $syncedTables
     * @param bool $useExport false: `custom/export/` is neither loaded nor replacing the defaults (the records the
     *        fixtures name themselves, without the export)
     */
    public function read(string $defaultDir, string $customDir, array $syncedTables, bool $useExport = true): Dataset
    {
        $this->notices = [];
        $this->syncedTables = $syncedTables;
        $root = $this->commonParent($defaultDir, $customDir);

        $exportDir = rtrim($customDir, '/') . '/export';
        $exportFiles = $useExport ? $this->yamlFiles($exportDir) : [];
        $exportInUse = [] !== $exportFiles;

        if ($exportInUse) {
            $this->notices[] = 'fixtures/custom/export is in use';
        }

        /** @var array<string, array<string, MergedRecord>> $merged */
        $merged = [];

        foreach ($this->yamlFiles($defaultDir) as $file) {
            $this->load($file, $root, $merged, $exportInUse ? $syncedTables : []);
        }

        foreach ($exportFiles as $file) {
            $this->load($file, $root, $merged, []);
        }

        foreach ($this->yamlFiles($customDir) as $file) {
            if (!str_starts_with($file, $exportDir . '/')) {
                $this->load($file, $root, $merged, []);
            }
        }

        $dataset = new Dataset();

        foreach ($merged as $table => $records) {
            foreach ($records as $name => $record) {
                $dataset->add(new NeutralRecord(
                    (string) $table,
                    (string) $name,
                    $record['id'],
                    $record['values'],
                    $record['versions'],
                    $record['source'],
                ));
            }
        }

        return $dataset;
    }

    /**
     * @return list<string>
     */
    public function notices(): array
    {
        return $this->notices;
    }

    /**
     * @param array<string, array<string, MergedRecord>> $merged
     * @param list<string> $skipTables Tables whose records of this file are dropped
     */
    private function load(string $file, string $root, array &$merged, array $skipTables): void
    {
        $relative = $this->relativePath($file, $root);

        try {
            $data = Yaml::parseFile($file);
        } catch (ParseException $e) {
            throw new FixtureException(sprintf('%s: malformed YAML: %s', $relative, $e->getMessage()), 0, $e);
        }

        if (null === $data) {
            return;
        }

        if (!is_array($data)) {
            throw new FixtureException(sprintf('%s: expected a map of tables', $relative));
        }

        foreach ($data as $table => $records) {
            $table = (string) $table;

            if (null === $records) {
                continue;
            }

            if (!is_array($records)) {
                throw new FixtureException(sprintf('%s: table "%s" must hold a map of records', $relative, $table));
            }

            foreach ($records as $name => $columns) {
                $name = (string) $name;
                $source = $relative . '#' . $name;

                if (!is_array($columns)) {
                    throw new FixtureException(sprintf(
                        '%s: record "%s" of "%s" must be a map of columns',
                        $relative,
                        $name,
                        $table,
                    ));
                }

                $this->checkReferences($columns, $relative, $name);

                if (in_array($table, $skipTables, true)) {
                    continue;
                }

                $this->merge($merged, $table, $name, $columns, $source, $relative);
            }
        }
    }

    /**
     * @param array<string, array<string, MergedRecord>> $merged
     * @param array<string|int, mixed> $columns
     */
    private function merge(
        array &$merged,
        string $table,
        string $name,
        array $columns,
        string $source,
        string $file,
    ): void
    {
        $id = null;
        $versions = [];
        $delete = false;
        $values = [];

        foreach ($columns as $key => $value) {
            $key = (string) $key;

            if (!str_starts_with($key, '_')) {
                $values[$key] = $value;
                continue;
            }

            switch ($key) {
                case '_id':
                    if (!is_int($value)) {
                        throw new FixtureException(sprintf('%s: record "%s": _id must be an integer', $file, $name));
                    }
                    $id = $value;
                    break;
                case '_versions':
                    if (!is_array($value)) {
                        throw new FixtureException(sprintf('%s: record "%s": _versions must be a map', $file, $name));
                    }
                    if (in_array($table, $this->syncedTables, true)) {
                        throw new FixtureException(sprintf(
                            '%s: record "%s": _versions is not allowed on %s: it is synced from the lead, so a '
                            . 'follower\'s own values would be overwritten. Put a per-version difference into the '
                            . 'version rules (src/Translation/Rules/Contao*.php) instead.',
                            $file,
                            $name,
                            $table,
                        ));
                    }
                    foreach ($value as $version => $partial) {
                        if (!is_string($version) || !in_array($version, RulesCatalog::versionKeys(), true)) {
                            throw new FixtureException(sprintf(
                                '%s: record "%s": _versions key %s is no Contao version with rules (%s; quote the '
                                . 'key, \'5.7\' not 5.7)',
                                $file,
                                $name,
                                var_export($version, true),
                                implode(', ', RulesCatalog::versionKeys()),
                            ));
                        }
                        if (!is_array($partial)) {
                            throw new FixtureException(sprintf(
                                '%s: record "%s": _versions "%s" must be a map of columns',
                                $file,
                                $name,
                                $version,
                            ));
                        }
                        $versions[(string) $version] = $partial;
                    }
                    break;
                case '_delete':
                    if (!is_bool($value)) {
                        throw new FixtureException(sprintf(
                            '%s: record "%s": _delete must be true or false, not %s',
                            $file,
                            $name,
                            is_scalar($value) ? var_export($value, true) : get_debug_type($value),
                        ));
                    }
                    $delete = $value;
                    break;
                default:
                    throw new FixtureException(sprintf('%s: record "%s": unknown key "%s"', $file, $name, $key));
            }
        }

        if ($delete) {
            unset($merged[$table][$name]);

            if ([] === ($merged[$table] ?? null)) {
                unset($merged[$table]);
            }

            return;
        }

        $earlier = $merged[$table][$name] ?? null;

        if (null === $earlier) {
            $merged[$table][$name] = ['id' => $id, 'values' => $values, 'versions' => $versions, 'source' => $source];

            return;
        }

        foreach ($versions as $version => $partial) {
            $versions[$version] = $partial + ($earlier['versions'][$version] ?? []);
        }

        $merged[$table][$name] = [
            'id' => $id ?? $earlier['id'],
            'values' => $values + $earlier['values'],
            'versions' => $versions + $earlier['versions'],
            'source' => $source,
        ];
    }

    private function checkReferences(mixed $value, string $file, string $record): void
    {
        if (is_array($value)) {
            foreach ($value as $item) {
                $this->checkReferences($item, $file, $record);
            }

            return;
        }

        if (!is_string($value) || !str_starts_with($value, '@')) {
            return;
        }

        $alias = substr($value, 1, strpos($value, ':') === false ? null : strpos($value, ':') - 1);

        if (!isset(self::ALIASES[$alias])) {
            throw new FixtureException(sprintf(
                '%s: record "%s": unknown table alias "%s" in reference "%s"',
                $file,
                $record,
                $alias,
                $value,
            ));
        }
    }

    /**
     * @return list<string>
     */
    private function yamlFiles(string $dir): array
    {
        if (!is_dir($dir)) {
            return [];
        }

        $files = [];
        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS),
        );

        foreach ($iterator as $info) {
            // Hidden directories hold the export in the making (or what a failed export left behind).
            $hidden = 1 === preg_match('#/\.[^/]+/#', substr($info->getPathname(), strlen(rtrim($dir, '/'))));

            if (!$hidden && $info->isFile() && in_array(strtolower($info->getExtension()), ['yaml', 'yml'], true)) {
                $files[] = $info->getPathname();
            }
        }

        sort($files, SORT_STRING);

        return $files;
    }

    private function commonParent(string $a, string $b): string
    {
        $partsA = explode('/', rtrim($a, '/'));
        $partsB = explode('/', rtrim($b, '/'));
        $common = [];

        foreach ($partsA as $i => $part) {
            if (!isset($partsB[$i]) || $partsB[$i] !== $part) {
                break;
            }
            $common[] = $part;
        }

        return implode('/', $common);
    }

    private function relativePath(string $file, string $root): string
    {
        return str_starts_with($file, $root . '/') ? substr($file, strlen($root) + 1) : $file;
    }
}
