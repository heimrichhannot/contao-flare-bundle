<?php

declare(strict_types=1);

namespace HeimrichHannot\FlareSandbox\Backend;

use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Symfony\Component\Security\Core\User\UserProviderInterface;

/**
 * Logs every backend request in as the sandbox's backend user (`SANDBOX_AUTO_LOGIN`, default `admin`; empty: off) if
 * that user exists and the session has no login yet. It writes the token into the session before the firewall runs
 * (priority 16: after the router, which sets the scope, before the firewall at 8); the firewall's context listener
 * then loads it as if the user had logged in. A request without a session cookie yet gets the cookie and Contao's
 * redirect to the login page, which then finds the login. Logging out logs straight back in.
 */
final class AutoLoginListener
{
    /** The session key of the `contao_backend` firewall's security context. */
    public const SESSION_KEY = '_security_contao_backend';

    private const FIREWALL = 'contao_backend';

    private readonly string $username;

    public function __construct(private readonly UserProviderInterface $userProvider, ?string $username = null)
    {
        $this->username = $username ?? (string) \getenv('SANDBOX_AUTO_LOGIN');
    }

    public function __invoke(RequestEvent $event): void
    {
        $request = $event->getRequest();

        if (
            '' === $this->username
            || !$event->isMainRequest()
            || 'backend' !== $request->attributes->get('_scope')
            || !$request->hasSession()
        ) {
            return;
        }

        $session = $request->getSession();

        if ($session->has(self::SESSION_KEY)) {
            return;
        }

        try {
            $user = $this->userProvider->loadUserByIdentifier($this->username);
        } catch (\Exception) {
            // No such user (e.g. before the fixtures are loaded): the login form as usual.
            return;
        }

        $token = new UsernamePasswordToken($user, self::FIREWALL, $user->getRoles());
        $session->set(self::SESSION_KEY, serialize($token));
    }
}
