<?php

declare(strict_types=1);

namespace HeimrichHannot\FlareSandbox\Translation\Rules;

use HeimrichHannot\FlareSandbox\Translation\Rule\AbsentColumn;
use HeimrichHannot\FlareSandbox\Translation\Rule\ConvertValue;
use HeimrichHannot\FlareSandbox\Translation\VersionRules;

/**
 * Neutral (Contao 5.7) to Contao 4.13: everything 5.3 lacks, and the columns 5.0–5.3 added.
 */
final class Contao413 implements VersionRules
{
    public function versionKey(): string
    {
        return '4.13';
    }

    public function rules(): array
    {
        return [
            ...(new Contao53())->rules(),
            // Canonical links and link texts of news and events: added in 5.x.
            new AbsentColumn('tl_news', 'canonicalLink'),
            new AbsentColumn('tl_news', 'linkText'),
            new AbsentColumn('tl_calendar_events', 'canonicalLink'),
            new AbsentColumn('tl_calendar_events', 'linkText'),
            // Accordion sections (sectionHeadline, closeSections) and the unfiltered HTML element: added in 5.x.
            new AbsentColumn('tl_content', 'sectionHeadline'),
            new AbsentColumn('tl_content', 'closeSections'),
            new AbsentColumn('tl_content', 'unfilteredHtml'),
            // Content security policy settings of root pages: added in 5.x.
            new AbsentColumn('tl_page', 'enableCsp'),
            new AbsentColumn('tl_page', 'csp'),
            new AbsentColumn('tl_page', 'cspReportOnly'),
            new AbsentColumn('tl_page', 'cspReportLog'),
            // News feeds became pages in 5.0 (4.13 keeps them in tl_news_feed): the feed page's columns.
            new AbsentColumn('tl_page', 'newsArchives'),
            new AbsentColumn('tl_page', 'feedFormat'),
            new AbsentColumn('tl_page', 'feedSource'),
            new AbsentColumn('tl_page', 'maxFeedItems'),
            new AbsentColumn('tl_page', 'feedFeatured'),
            new AbsentColumn('tl_page', 'feedDescription'),
            new AbsentColumn('tl_page', 'feedBase'),
            new AbsentColumn('tl_page', 'imgSize'),
            // 4.13 stores player start/stop as whole seconds (int), 5.x as text.
            self::seconds('playerStart'),
            self::seconds('playerStop'),
        ];
    }

    private static function seconds(string $column): ConvertValue
    {
        return new ConvertValue(
            'tl_content',
            $column,
            static function (mixed $value): int {
                if ('' === $value || null === $value) {
                    return 0;
                }

                if (\is_int($value) || (\is_string($value) && ctype_digit($value))) {
                    return (int) $value;
                }

                throw new \UnexpectedValueException(sprintf(
                    '"%s" is no whole number of seconds (Contao 4.13 stores an integer)',
                    \is_scalar($value) ? $value : get_debug_type($value),
                ));
            },
            static fn (mixed $value): string => \in_array($value, [0, '0', '', null], true) ? '' : (string) $value,
        );
    }
}
