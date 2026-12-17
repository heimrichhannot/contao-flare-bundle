<?php

declare(strict_types=1);

namespace HeimrichHannot\FlareSandbox\Translation\Rules;

use HeimrichHannot\FlareSandbox\Translation\Rule\ConvertValue;
use HeimrichHannot\FlareSandbox\Translation\Rule\LossyValue;
use HeimrichHannot\FlareSandbox\Translation\Rule\RenameColumn;
use HeimrichHannot\FlareSandbox\Translation\Rule\Rule;

/**
 * Contao 5.6 replaced the page's `noSearch` checkbox by `searchIndexer` (Version506\SearchIndexerSettingsMigration:
 * `noSearch = '1'` became `never_index`); older versions have only "never index" or the robots default.
 */
final class SearchIndexer
{
    /**
     * @return list<Rule>
     */
    public static function asNoSearch(): array
    {
        return [
            new RenameColumn('tl_page', 'searchIndexer', 'noSearch'),
            new ConvertValue(
                'tl_page',
                'searchIndexer',
                static fn (mixed $value): string => match ($value) {
                    'never_index' => '1',
                    '', null => '',
                    'always_index' => throw new LossyValue('', 'no "always index" before 5.6, robots default used'),
                    default => throw new \UnexpectedValueException(sprintf('unknown search indexer "%s"', $value)),
                },
                static fn (mixed $value): string => '1' === (string) $value ? 'never_index' : '',
            ),
        ];
    }
}
