<?php

declare(strict_types=1);

namespace HeimrichHannot\FlareSandbox\Tests\Controller;

use Doctrine\DBAL\Connection;
use HeimrichHannot\FlareSandbox\Controller\ListPagesController;
use HeimrichHannot\FlareSandbox\Navigation\ListPageFinder;
use HeimrichHannot\FlareSandbox\Navigation\PagePaths;
use HeimrichHannot\FlareSandbox\Tests\Navigation\NavigationDatabase;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Contracts\Translation\TranslatorInterface;

final class ListPagesControllerTest extends TestCase
{
    public function testItAnswersTheListPagesAsJson(): void
    {
        $response = $this->call(NavigationDatabase::withNewsPage(), $this->paths());

        self::assertSame(200, $response->getStatusCode());
        self::assertSame(
            '{"pages":[{"title":"News","path":"/news","lists":[{"title":"News","type":"flare_news",'
            . '"typeLabel":"News","table":"tl_news","missing":false}]}]}',
            $response->getContent(),
        );
        self::assertSame(
            'http://flare-sandbox.localhost:8090',
            $response->headers->get('Access-Control-Allow-Origin'),
        );
        self::assertContains('Origin', $response->getVary());
        self::assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
    }

    public function testTitlesStayRaw(): void
    {
        $connection = NavigationDatabase::withNewsPage();
        $connection->update('tl_page', ['title' => 'A & <b>B</b>'], ['id' => 2]);

        $data = json_decode((string) $this->call($connection, $this->paths())->getContent(), true);

        self::assertSame('A & <b>B</b>', $data['pages'][0]['title']);
    }

    public function testAFailureAnswers500(): void
    {
        $paths = new class implements PagePaths {
            public function path(int $pageId): ?string
            {
                throw new \RuntimeException('boom');
            }
        };

        $response = $this->call(NavigationDatabase::withNewsPage(), $paths);

        self::assertSame(500, $response->getStatusCode());
        self::assertSame('{"error":"boom"}', $response->getContent());
        self::assertSame(
            'http://flare-sandbox.localhost:8090',
            $response->headers->get('Access-Control-Allow-Origin'),
        );
    }

    private function call(Connection $connection, PagePaths $paths): JsonResponse
    {
        $translator = $this->createMock(TranslatorInterface::class);
        $translator->method('trans')->willReturnCallback(
            static fn (string $id): string => ['flare_news' => 'News'][$id] ?? $id,
        );

        $controller = new ListPagesController(new ListPageFinder($connection, $paths, $translator));

        return $controller(Request::create('http://contao57.flare-sandbox.localhost:8090/_sandbox/list-pages'));
    }

    private function paths(): PagePaths
    {
        return new class implements PagePaths {
            public function path(int $pageId): ?string
            {
                return '/news';
            }
        };
    }
}
