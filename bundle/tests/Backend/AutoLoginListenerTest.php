<?php

declare(strict_types=1);

namespace HeimrichHannot\FlareSandbox\Tests\Backend;

use HeimrichHannot\FlareSandbox\Backend\AutoLoginListener;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\HttpKernelInterface;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Symfony\Component\Security\Core\Exception\AuthenticationException;
use Symfony\Component\Security\Core\User\InMemoryUser;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Component\Security\Core\User\UserProviderInterface;

final class AutoLoginListenerTest extends TestCase
{
    public function testABackendRequestWithoutLoginIsLoggedInAsTheUser(): void
    {
        $request = $this->request();

        $this->dispatch($request, 'admin');

        $token = unserialize($request->getSession()->get(AutoLoginListener::SESSION_KEY));
        $this->assertInstanceOf(UsernamePasswordToken::class, $token);
        $this->assertSame('admin', $token->getUserIdentifier());
        $this->assertSame(['ROLE_USER', 'ROLE_ADMIN'], $token->getRoleNames());
        $this->assertSame('contao_backend', $token->getFirewallName());
    }

    public function testAnExistingLoginIsKept(): void
    {
        $request = $this->request();
        $request->getSession()->set(AutoLoginListener::SESSION_KEY, 'their token');

        $this->dispatch($request, 'admin');

        $this->assertSame('their token', $request->getSession()->get(AutoLoginListener::SESSION_KEY));
    }

    public function testAMissingUserLeavesTheLoginForm(): void
    {
        $request = $this->request();

        $this->dispatch($request, 'nobody');

        $this->assertFalse($request->getSession()->has(AutoLoginListener::SESSION_KEY));
    }

    public function testOnlyMainBackendRequestsWithASessionAreLoggedIn(): void
    {
        $frontend = $this->request('frontend');
        $this->dispatch($frontend, 'admin');
        $this->assertFalse($frontend->getSession()->has(AutoLoginListener::SESSION_KEY));

        $unscoped = $this->request(null);
        $this->dispatch($unscoped, 'admin');
        $this->assertFalse($unscoped->getSession()->has(AutoLoginListener::SESSION_KEY));

        $sub = $this->request();
        $this->dispatch($sub, 'admin', HttpKernelInterface::SUB_REQUEST);
        $this->assertFalse($sub->getSession()->has(AutoLoginListener::SESSION_KEY));

        $sessionless = Request::create('/contao');
        $sessionless->attributes->set('_scope', 'backend');
        $this->dispatch($sessionless, 'admin');
        $this->assertFalse($sessionless->hasSession());
    }

    public function testAnEmptyUsernameTurnsItOff(): void
    {
        $request = $this->request();

        $this->dispatch($request, '');

        $this->assertFalse($request->getSession()->has(AutoLoginListener::SESSION_KEY));
    }

    private function request(?string $scope = 'backend'): Request
    {
        $request = Request::create('/contao');
        $request->setSession(new Session(new MockArraySessionStorage()));

        if (null !== $scope) {
            $request->attributes->set('_scope', $scope);
        }

        return $request;
    }

    private function dispatch(
        Request $request,
        string $username,
        int $type = HttpKernelInterface::MAIN_REQUEST,
    ): void {
        $provider = new class () implements UserProviderInterface {
            public function loadUserByIdentifier(string $identifier): UserInterface
            {
                if ('admin' !== $identifier) {
                    throw new class ('No such user.') extends AuthenticationException {
                    };
                }

                return new InMemoryUser('admin', null, ['ROLE_USER', 'ROLE_ADMIN']);
            }

            public function refreshUser(UserInterface $user): UserInterface
            {
                return $user;
            }

            public function supportsClass(string $class): bool
            {
                return true;
            }

            public function loadUserByUsername(string $username): UserInterface
            {
                return $this->loadUserByIdentifier($username);
            }
        };

        $kernel = $this->createMock(HttpKernelInterface::class);
        (new AutoLoginListener($provider, $username))(new RequestEvent($kernel, $request, $type));
    }
}
