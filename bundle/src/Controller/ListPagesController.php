<?php

declare(strict_types=1);

namespace HeimrichHannot\FlareSandbox\Controller;

use HeimrichHannot\FlareSandbox\Frame\DashboardOrigin;
use HeimrichHannot\FlareSandbox\Navigation\ListPageFinder;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;

/**
 * `GET /_sandbox/list-pages`: the pages with a list view as JSON (`{"pages": [...]}`), readable by the dashboard.
 * 500 with `{"error": ...}` when they cannot be found.
 */
final class ListPagesController
{
    public function __construct(private readonly ListPageFinder $finder)
    {
    }

    public function __invoke(Request $request): JsonResponse
    {
        try {
            $response = new JsonResponse(['pages' => $this->finder->find()]);
        } catch (\Exception $e) {
            $response = new JsonResponse(['error' => $e->getMessage()], 500);
        }

        $response->setEncodingOptions(JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        $response->headers->set('Access-Control-Allow-Origin', DashboardOrigin::of($request));
        $response->setVary('Origin', false);
        $response->headers->set('Cache-Control', 'no-store');

        return $response;
    }
}
