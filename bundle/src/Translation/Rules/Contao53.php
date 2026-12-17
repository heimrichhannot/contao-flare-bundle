<?php

declare(strict_types=1);

namespace HeimrichHannot\FlareSandbox\Translation\Rules;

use HeimrichHannot\FlareSandbox\Translation\Rule\AbsentColumn;
use HeimrichHannot\FlareSandbox\Translation\VersionRules;

/**
 * Neutral (Contao 5.7) to Contao 5.3.
 */
final class Contao53 implements VersionRules
{
    public function versionKey(): string
    {
        return '5.3';
    }

    public function rules(): array
    {
        return [
            ...SearchIndexer::asNoSearch(),
            // Per-record search indexer settings for news and events: added with the page's in 5.6.
            new AbsentColumn('tl_news', 'searchIndexer'),
            new AbsentColumn('tl_calendar_events', 'searchIndexer'),
            // Virtual fields (DCA fields without their own column) stored as JSON: added after 5.3.
            new AbsentColumn('tl_content', 'jsonData'),
            // A title per content element: added after 5.3.
            new AbsentColumn('tl_content', 'title'),
            // The login content element's settings and redirects: added after 5.3.
            new AbsentColumn('tl_content', 'autologin'),
            new AbsentColumn('tl_content', 'jumpTo'),
            new AbsentColumn('tl_content', 'pwResetPage'),
            new AbsentColumn('tl_content', 'redirectBack'),
            // Player text tracks and the YouTube/Vimeo iframe title: added after 5.3.
            new AbsentColumn('tl_content', 'textTrackSRC'),
            new AbsentColumn('tl_content', 'playerTitle'),
            // Calendar feed pages (calendars, recurrence limit): added after 5.3.
            new AbsentColumn('tl_page', 'eventCalendars'),
            new AbsentColumn('tl_page', 'feedRecurrenceLimit'),
        ];
    }
}
