<?php

declare(strict_types=1);

namespace HeimrichHannot\FlareSandbox\Tests\Frame;

use HeimrichHannot\FlareSandbox\Frame\FrameScriptListener;
use HeimrichHannot\FlareSandbox\Sync\State;
use HeimrichHannot\FlareSandbox\Tests\Sync\SyncDatabase;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\HttpKernelInterface;

final class FrameScriptListenerTest extends TestCase
{
    private const PAGE = '<html><body><p>Hi</p></body></html>';

    private State $state;

    protected function setUp(): void
    {
        putenv('SANDBOX_INSTANCE=contao53');
        $this->state = new State(SyncDatabase::create());
    }

    protected function tearDown(): void
    {
        putenv('SANDBOX_INSTANCE');
    }

    public function testTheScriptIsInjectedIntoFrontendHtmlOnly(): void
    {
        $this->state->set('generation', '7');
        $this->state->set('last_error', 'tl_news: broken "value"');
        $this->state->set('last_warnings', '["a","b"]');

        $response = $this->dispatch($this->request('/news'), new Response(self::PAGE));
        $html = (string) $response->getContent();

        $this->assertStringContainsString(
            '<script src="/bundles/flaresandbox/frame.js?v=' . self::hash('frame.js') . '" data-instance="contao53"'
            . ' data-generation="7"'
            . ' data-error="tl_news: broken &quot;value&quot;" data-warnings="2" data-status="200"'
            . ' data-dashboard-origin="http://flare-sandbox.localhost:8090" defer></script>' . "\n</body>",
            $html,
        );
        $this->assertStringStartsWith('<html><body><p>Hi</p>', $html);
        $this->assertSame(1, substr_count($html, '<script'));
    }

    public function testAnErrorPageIsInjectedToo(): void
    {
        $page = new Response(self::PAGE, 500, ['Content-Type' => 'text/html']);
        $response = $this->dispatch($this->request('/news'), $page);

        $this->assertStringContainsString('frame.js', (string) $response->getContent());
    }

    public function testAFreshInstanceReportsGenerationZeroWithoutErrors(): void
    {
        $html = (string) $this->dispatch($this->request('/'), new Response(self::PAGE))->getContent();

        $this->assertStringContainsString('data-generation="0" data-error="" data-warnings="0"', $html);
    }

    public function testTheLastClosingBodyTagIsUsedAndContentLengthKept(): void
    {
        $response = new Response('<body>' . htmlspecialchars('</body>') . '</body>');
        $response->headers->set('Content-Length', '3');

        $this->dispatch($this->request('/'), $response);

        $this->assertSame(strlen((string) $response->getContent()), (int) $response->headers->get('Content-Length'));
        $this->assertSame(1, substr_count((string) $response->getContent(), '<script'));
        $this->assertMatchesRegularExpression('#</script>\n</body>$#', (string) $response->getContent());
    }

    public function testBackendPagesGetTheBackendScriptOnly(): void
    {
        $this->state->set('last_error', 'not shown in the backend');

        $backend = $this->dispatch($this->request('/contao', 'backend'), new Response(self::PAGE));

        $this->assertSame(
            '<html><body><p>Hi</p><script src="/bundles/flaresandbox/backend-frame.js?v='
            . self::hash('backend-frame.js') . '" data-instance="contao53"'
            . ' data-dashboard-origin="http://flare-sandbox.localhost:8090" defer></script>' . "\n</body></html>",
            $backend->getContent(),
        );
    }

    public function testApplyAndUnscopedResponsesStayUntouched(): void
    {
        $unscoped = $this->dispatch($this->request('/_profiler/x', null), new Response(self::PAGE));
        $this->assertSame(self::PAGE, $unscoped->getContent());

        $apply = $this->dispatch($this->request('/_sandbox/apply', null), new Response(self::PAGE));
        $this->assertSame(self::PAGE, $apply->getContent());

        // Even if a scope were set: the internal endpoint is never touched.
        $scoped = $this->dispatch($this->request('/_sandbox/apply'), new Response(self::PAGE));
        $this->assertSame(self::PAGE, $scoped->getContent());
    }

    public function testOtherResponsesStayUntouched(): void
    {
        $request = $this->request('/news');

        $plain = new Response(self::PAGE, 200, ['Content-Type' => 'text/plain']);
        $this->assertSame(self::PAGE, $this->dispatch($request, $plain)->getContent());
        $response = $this->dispatch($request, new Response('<p>no body end</p>'));
        $this->assertSame('<p>no body end</p>', $response->getContent());
        $json = new Response('{"a":"</body>"}', 200, ['Content-Type' => 'application/json']);
        $this->assertSame('{"a":"</body>"}', $this->dispatch($request, $json)->getContent());

        $streamed = new StreamedResponse(static function (): void {
            echo self::PAGE;
        });
        $this->assertSame($streamed, $this->dispatch($request, $streamed));
        $this->assertFalse($streamed->getContent());
    }

    public function testARedirectStaysUntouched(): void
    {
        $response = new Response(self::PAGE, 302, ['Location' => '/elsewhere']);

        $this->assertSame(self::PAGE, $this->dispatch($this->request('/news'), $response)->getContent());
    }

    public function testTheStatusCodeIsReported(): void
    {
        $html = (string) $this->dispatch($this->request('/news'), new Response(self::PAGE, 500))->getContent();

        $this->assertStringContainsString('data-status="500"', $html);
    }

    public function testASubRequestStaysUntouched(): void
    {
        $request = $this->request('/news');
        $response = $this->dispatch($request, new Response(self::PAGE), HttpKernelInterface::SUB_REQUEST);

        $this->assertSame(self::PAGE, $response->getContent());
    }

    public function testTheOriginIsTheHostWithoutTheInstanceLabel(): void
    {
        $request = $this->request('/', 'frontend', 'https://contao413.example.test/');
        $html = (string) $this->dispatch($request, new Response(self::PAGE))->getContent();

        $this->assertStringContainsString('data-dashboard-origin="https://example.test"', $html);
    }

    /** The version the listener puts into a script's URL: the start of its content's MD5. */
    private static function hash(string $script): string
    {
        return substr((string) md5_file(dirname(__DIR__, 2) . '/public/' . $script), 0, 8);
    }

    private function request(string $path, ?string $scope = 'frontend', string $uri = ''): Request
    {
        $request = Request::create('' !== $uri ? $uri : 'http://contao53.flare-sandbox.localhost:8090' . $path);

        if (null !== $scope) {
            $request->attributes->set('_scope', $scope);
        }

        return $request;
    }

    private function dispatch(
        Request $request,
        Response $response,
        int $type = HttpKernelInterface::MAIN_REQUEST,
    ): Response {
        $kernel = $this->createMock(HttpKernelInterface::class);
        (new FrameScriptListener($this->state))(new ResponseEvent($kernel, $request, $type, $response));

        return $response;
    }
}
