<?php

declare(strict_types=1);

namespace HeimrichHannot\FlareSandbox\Controller;

use FOS\HttpCache\CacheInvalidator;
use HeimrichHannot\FlareSandbox\Instance;
use HeimrichHannot\FlareSandbox\Sync\Applier;
use HeimrichHannot\FlareSandbox\Sync\Snapshot;
use HeimrichHannot\FlareSandbox\Sync\State;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * `POST /_sandbox/apply` on a follower: the lead's snapshot, guarded by the `X-Sandbox-Token` header.
 *
 * 200 applied (JSON: generation, warnings), 204 ignored (not newer than the stored generation), 400 no snapshot,
 * 403 wrong token, 409 this is the lead, 500 the apply failed (JSON: error; the rows are unchanged).
 */
final class ApplyController
{
    public function __construct(
        private readonly Applier $applier,
        private readonly State $state,
        private readonly ?CacheInvalidator $cacheInvalidator = null,
        private readonly ?LoggerInterface $logger = null,
    ) {
    }

    public function __invoke(Request $request): Response
    {
        $token = (string) \getenv('SANDBOX_TOKEN');

        if ('' === $token || !hash_equals($token, (string) $request->headers->get('X-Sandbox-Token'))) {
            return new JsonResponse(['error' => 'Wrong or missing X-Sandbox-Token.'], Response::HTTP_FORBIDDEN);
        }

        $instance = Instance::fromEnvironment();

        if ($instance->isLead) {
            return new JsonResponse(
                ['error' => sprintf('%s is the lead, it does not apply snapshots.', $instance->name)],
                Response::HTTP_CONFLICT,
            );
        }

        try {
            $snapshot = Snapshot::fromJson($request->getContent());
        } catch (\InvalidArgumentException $e) {
            $this->state->set('last_error', 'invalid snapshot: ' . $e->getMessage());

            return new JsonResponse(['error' => $e->getMessage()], Response::HTTP_BAD_REQUEST);
        }

        try {
            if (!$this->applier->apply($snapshot)) {
                return new Response('', Response::HTTP_NO_CONTENT);
            }
        } catch (\Throwable $e) {
            return new JsonResponse(
                ['error' => $this->state->get('last_error') ?? $e->getMessage()],
                Response::HTTP_INTERNAL_SERVER_ERROR,
            );
        }

        $this->clearHttpCache();

        return new JsonResponse([
            'generation' => $snapshot->generation,
            'warnings' => json_decode($this->state->get('last_warnings') ?? '[]', true),
        ]);
    }

    /** Cached pages would show the old rows (only with Contao's HTTP cache, e.g. in prod). */
    private function clearHttpCache(): void
    {
        if (null === $this->cacheInvalidator || !$this->cacheInvalidator->supports(CacheInvalidator::CLEAR)) {
            return;
        }

        try {
            $this->cacheInvalidator->clearCache()->flush();
        } catch (\Throwable $e) {
            $this->logger?->warning('Sandbox apply: the HTTP cache was not cleared: ' . $e->getMessage());
        }
    }
}
