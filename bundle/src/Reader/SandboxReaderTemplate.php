<?php

declare(strict_types=1);

namespace HeimrichHannot\FlareSandbox\Reader;

/**
 * Which reader template a list's table gets: the job postings and the news show their facts and their content
 * elements through the sandbox's own templates; every other table keeps FLARE's. (FLARE's default reader template does
 * not render an entry's content elements yet: dev/superpowers/ideas/2026-12-18-reader-shows-content-elements.md on
 * v0.2.)
 */
final class SandboxReaderTemplate
{
    public const TEMPLATES = [
        'tl_sandbox_job' => 'content_element/flare_reader/sandbox_job',
        'tl_news' => 'content_element/flare_reader/sandbox_news',
    ];

    public static function for(string $table): ?string
    {
        return self::TEMPLATES[$table] ?? null;
    }
}
