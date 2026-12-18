<?php

declare(strict_types=1);

namespace HeimrichHannot\FlareSandbox\Backend;

/**
 * What the sandbox backends may not do, as pure array transformations (the hooks in {@see BlockingListener} only apply
 * them). `fields` definitions are never removed: the CLI and the export read them, and a field without a palette entry
 * is simply not editable.
 */
final class BlockingRules
{
    /** Backend modules the lead keeps, by key and independent of their group (5.x moved modules between groups). */
    public const LEAD_MODULES = [
        'page', 'article', 'news', 'calendar', 'sandbox_jobs', 'flare', 'maintenance', 'log', 'undo',
        // the user's own account, linked from the header (no content, nothing to sync)
        'login', 'security', 'favorites', 'jobs',
    ];

    /** Palette selectors that only switch file fields on. */
    public const FILE_SELECTORS = ['addImage', 'addEnclosure', 'useImage', 'overwriteMeta'];

    /** @param array<string, array<string, mixed>> $beMod `$GLOBALS['BE_MOD']`: group => module key => config */
    public static function leadModules(array $beMod): array
    {
        foreach ($beMod as $group => $modules) {
            $kept = \array_intersect_key($modules, \array_flip(self::LEAD_MODULES));

            if ($kept === []) {
                unset($beMod[$group]);
            } else {
                $beMod[$group] = $kept;
            }
        }

        return $beMod;
    }

    /**
     * @param array<string, mixed> $dca one table's `$GLOBALS['TL_DCA'][$table]`
     *
     * @return array<string, mixed>
     */
    public static function forDca(array $dca, bool $isLead, bool $isSynced): array
    {
        if (!$isLead) {
            return self::readOnly($dca);
        }

        return $isSynced ? self::withoutFileFields($dca) : $dca;
    }

    /**
     * Palettes (other than `__selector__`) that contain a file field directly, i.e. content element types like image,
     * gallery, downloads or player. Call it with the unmodified DCA.
     *
     * @param array<string, mixed> $dca
     *
     * @return list<string>
     */
    public static function typesWithFileFields(array $dca): array
    {
        $fileFields = self::fileFields($dca);
        $types = [];

        foreach ($dca['palettes'] ?? [] as $type => $palette) {
            if ($type === '__selector__' || !\is_string($palette)) {
                continue;
            }

            if (\array_intersect(self::fieldNames($palette), $fileFields) !== []) {
                $types[] = (string) $type;
            }
        }

        return $types;
    }

    /** @return list<string> */
    private static function fileFields(array $dca): array
    {
        $names = [];

        foreach ($dca['fields'] ?? [] as $name => $field) {
            if (\is_array($field) && ($field['inputType'] ?? null) === 'fileTree') {
                $names[] = (string) $name;
            }
        }

        return $names;
    }

    private static function withoutFileFields(array $dca): array
    {
        $remove = [...self::fileFields($dca), ...self::FILE_SELECTORS];

        foreach ($dca['palettes'] ?? [] as $type => $palette) {
            if ($type === '__selector__') {
                $dca['palettes'][$type] = \array_values(\array_diff((array) $palette, self::FILE_SELECTORS));
            } elseif (\is_string($palette)) {
                $dca['palettes'][$type] = self::stripPalette($palette, $remove);
            }
        }

        foreach ($dca['subpalettes'] ?? [] as $key => $palette) {
            if (self::isSelectorKey((string) $key)) {
                unset($dca['subpalettes'][$key]);
            } elseif (\is_string($palette)) {
                $dca['subpalettes'][$key] = self::stripPalette($palette, $remove);
            }
        }

        return $dca;
    }

    private static function isSelectorKey(string $key): bool
    {
        foreach (self::FILE_SELECTORS as $selector) {
            if ($key === $selector || \str_starts_with($key, $selector . '_')) {
                return true;
            }
        }

        return false;
    }

    /** @return list<string> */
    private static function fieldNames(string $palette): array
    {
        $names = [];

        foreach (\preg_split('/[;,]/', $palette) as $token) {
            $token = \trim($token);

            if ($token !== '' && !self::isLegend($token)) {
                $names[] = $token;
            }
        }

        return $names;
    }

    private static function isLegend(string $token): bool
    {
        return \str_starts_with($token, '{') && \str_ends_with($token, '}');
    }

    /** @param list<string> $names */
    private static function stripPalette(string $palette, array $names): string
    {
        $groups = [];

        foreach (\explode(';', $palette) as $group) {
            $tokens = \explode(',', $group);
            $kept = \array_values(\array_filter(
                $tokens,
                static fn (string $t): bool => !\in_array(\trim($t), $names, true),
            ));
            $hadFields = self::fieldNames($group) !== [];

            if ($hadFields && self::fieldNames(\implode(',', $kept)) === []) {
                continue; // nothing but the legend is left
            }

            if ($kept !== []) {
                $groups[] = \implode(',', $kept);
            }
        }

        return \implode(';', $groups);
    }

    /**
     * Read-only: no write path stays, only `show` and operations that lead on to a child table or another module.
     *
     * @return array<string, mixed>
     */
    private static function readOnly(array $dca): array
    {
        $dca['config'] = \array_merge($dca['config'] ?? [], [
            'closed' => true,
            'notEditable' => true,
            'notDeletable' => true,
            'notCopyable' => true,
            'notSortable' => true,
            'notCreatable' => true,
        ]);

        foreach (['operations', 'global_operations'] as $kind) {
            if (!isset($dca['list'][$kind]) || !\is_array($dca['list'][$kind])) {
                continue;
            }

            $dca['list'][$kind] = \array_filter(
                $dca['list'][$kind],
                static fn (mixed $operation, int|string $name): bool
                    => $name === 'show' || self::isNavigation($operation),
                ARRAY_FILTER_USE_BOTH,
            );
        }

        return $dca;
    }

    private static function isNavigation(mixed $operation): bool
    {
        $href = \is_array($operation) ? ($operation['href'] ?? null) : null;

        return \is_string($href) && \preg_match('/(^|&|&amp;)(table|do|ptg)=/', $href) === 1;
    }
}
