<?php

declare(strict_types=1);

namespace HeimrichHannot\FlareSandbox\Frame;

use Symfony\Component\HttpFoundation\Request;

final class DashboardOrigin
{
    /**
     * The request's scheme, host without its first label (the instance id) and port:
     * `http://flare-sandbox.localhost:8090`.
     */
    public static function of(Request $request): string
    {
        $host = $request->getHttpHost();
        $dot = strpos($host, '.');

        return $request->getScheme() . '://' . (false === $dot ? $host : substr($host, $dot + 1));
    }
}
