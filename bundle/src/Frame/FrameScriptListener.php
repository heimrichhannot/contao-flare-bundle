<?php

declare(strict_types=1);

namespace HeimrichHannot\FlareSandbox\Frame;

use HeimrichHannot\FlareSandbox\Sync\State;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\HttpKernel\Event\ResponseEvent;

/**
 * Adds the frame script (`public/frame.js`) to the HTML pages of the frontend, so the dashboard's previews report their
 * path, scroll position and sync state. Error pages count as well (the dev exception page is a response of the main
 * request): the previews must follow navigation there, too.
 *
 * Backend pages get the backend frame script (`public/backend-frame.js`) instead: it reports the page to the dashboard,
 * whose back and home buttons navigate the backend frame.
 *
 * Untouched: sub-requests, redirects, everything outside the frontend and backend scopes (`/_sandbox/*`, profiler),
 * responses that are not HTML or have no `</body>`.
 */
final class FrameScriptListener
{
    private const SCRIPT_SRC = '/bundles/flaresandbox/frame.js';
    private const BACKEND_SCRIPT_SRC = '/bundles/flaresandbox/backend-frame.js';

    public function __construct(private readonly State $state)
    {
    }

    public function __invoke(ResponseEvent $event): void
    {
        $request = $event->getRequest();
        $response = $event->getResponse();

        $scope = $this->scope($request);

        if (
            !$event->isMainRequest()
            || null === $scope
            || $response->isRedirection()
            || !$this->isHtml($response)
        ) {
            return;
        }

        $content = (string) $response->getContent();
        $position = strripos($content, '</body>');

        if (false === $position) {
            return;
        }

        $tag = 'backend' === $scope ? $this->backendTag($request) : $this->tag($request, $response);
        $response->setContent(substr($content, 0, $position) . $tag . substr($content, $position));

        if ($response->headers->has('Content-Length')) {
            $response->headers->set('Content-Length', (string) strlen((string) $response->getContent()));
        }
    }

    /** `frontend` or `backend`; null for anything else (and always for the internal `/_sandbox/*` endpoints). */
    private function scope(Request $request): ?string
    {
        $scope = $request->attributes->get('_scope');

        if (
            !in_array($scope, ['frontend', 'backend'], true)
            || str_starts_with($request->getPathInfo(), '/_sandbox/')
        ) {
            return null;
        }

        return $scope;
    }

    private function isHtml(Response $response): bool
    {
        if ($response instanceof StreamedResponse || $response instanceof BinaryFileResponse) {
            return false;
        }

        // Without a Content-Type, Response::prepare() makes it text/html later.
        $type = strtolower((string) $response->headers->get('Content-Type'));

        return '' === $type || str_starts_with($type, 'text/html');
    }

    private function tag(Request $request, Response $response): string
    {
        try {
            $generation = $this->state->get('generation') ?? '0';
            $error = $this->state->get('last_error') ?? '';
            $warnings = json_decode($this->state->get('last_warnings') ?? '[]', true);
            $warnings = is_array($warnings) ? count($warnings) : 0;
        } catch (\Throwable $e) {
            // The previews must still follow navigation: the dashboard shows the state as an error.
            $generation = '0';
            $error = 'The sync state is unreadable: ' . $e->getMessage();
            $warnings = 0;
        }

        $attributes = [
            'src' => $this->versioned(self::SCRIPT_SRC),
            'data-instance' => (string) getenv('SANDBOX_INSTANCE'),
            'data-generation' => $generation,
            'data-error' => $error,
            'data-warnings' => (string) $warnings,
            'data-status' => (string) $response->getStatusCode(),
            'data-dashboard-origin' => $this->dashboardOrigin($request),
        ];

        return $this->scriptTag($attributes);
    }

    private function backendTag(Request $request): string
    {
        return $this->scriptTag([
            'src' => $this->versioned(self::BACKEND_SCRIPT_SRC),
            'data-instance' => (string) getenv('SANDBOX_INSTANCE'),
            'data-dashboard-origin' => $this->dashboardOrigin($request),
        ]);
    }

    /**
     * The script's URL with a hash of its content: a browser that cached an older version (its server sends no
     * Cache-Control) loads the new one after a change.
     */
    private function versioned(string $src): string
    {
        $file = dirname(__DIR__, 2) . '/public/' . basename($src);
        $hash = is_file($file) ? substr((string) md5_file($file), 0, 8) : '0';

        return $src . '?v=' . $hash;
    }

    /** @param array<string, string> $attributes */
    private function scriptTag(array $attributes): string
    {
        $html = '';
        foreach ($attributes as $name => $value) {
            $html .= sprintf(' %s="%s"', $name, htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE));
        }

        return sprintf("<script%s defer></script>\n", $html);
    }

    /**
     * The request's scheme, host without its first label (the instance id) and port:
     * `http://flare-sandbox.localhost:8090`.
     */
    private function dashboardOrigin(Request $request): string
    {
        $host = $request->getHttpHost();
        $dot = strpos($host, '.');

        return $request->getScheme() . '://' . (false === $dot ? $host : substr($host, $dot + 1));
    }
}
