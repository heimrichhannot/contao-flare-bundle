<?php

declare(strict_types=1);

namespace HeimrichHannot\FlareSandbox\Reader;

/**
 * Which reader template a list's table gets: the job postings show their facts and content elements through the
 * sandbox's own template; every other table keeps FLARE's.
 */
final class JobReaderTemplate
{
    public const TABLE = 'tl_sandbox_job';
    public const NAME = 'content_element/flare_reader/sandbox_job';

    public static function for(string $table): ?string
    {
        return $table === self::TABLE ? self::NAME : null;
    }
}
