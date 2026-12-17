<?php

declare(strict_types=1);

namespace HeimrichHannot\FlareSandbox\Sync;

use Contao\BackendUser;
use Contao\CoreBundle\Routing\ScopeMatcher;
use HeimrichHannot\FlareSandbox\Instance;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpKernel\Event\TerminateEvent;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;

/**
 * After each main backend request of the lead with a logged-in user: push the synced tables to the followers if they
 * changed. Without a user (e.g. the login page) nothing can have changed them.
 */
final class SyncListener
{
    public function __construct(
        private readonly ScopeMatcher $scopeMatcher,
        private readonly TokenStorageInterface $tokenStorage,
        private readonly Syncer $syncer,
        private readonly ?LoggerInterface $logger = null,
    ) {
    }

    public function __invoke(TerminateEvent $event): void
    {
        if (
            !$event->isMainRequest()
            || !$this->scopeMatcher->isBackendRequest($event->getRequest())
            // The token storage still holds the request's token here (the request stack is already empty).
            || !$this->tokenStorage->getToken()?->getUser() instanceof BackendUser
        ) {
            return;
        }

        try {
            if (!Instance::fromEnvironment()->isLead) {
                return;
            }

            $result = $this->syncer->sync();
        } catch (\Throwable $e) {
            // Recorded in the state as well (sandbox:sync --status); a sync never breaks the backend.
            $this->logger?->error('Sandbox sync failed: ' . $e->getMessage(), ['exception' => $e]);

            return;
        }

        foreach ($result['followers'] ?? [] as $follower => $error) {
            if (null !== $error) {
                $this->logger?->error(sprintf('Sandbox sync to %s failed: %s', $follower, $error));
            }
        }
    }
}
