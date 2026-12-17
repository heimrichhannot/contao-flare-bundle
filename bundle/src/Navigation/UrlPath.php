<?php

declare(strict_types=1);

namespace HeimrichHannot\FlareSandbox\Navigation;

final class UrlPath
{
    /**
     * The path and query of an absolute URL (`/en/news.html?x=1`), `/` when it has no path; the fragment is dropped.
     */
    public static function of(string $url): string
    {
        $path = (string) parse_url($url, PHP_URL_PATH);
        $query = (string) parse_url($url, PHP_URL_QUERY);

        return ('' === $path ? '/' : $path) . ('' === $query ? '' : '?' . $query);
    }
}
