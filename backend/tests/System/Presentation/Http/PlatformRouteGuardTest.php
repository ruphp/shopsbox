<?php

declare(strict_types=1);

namespace App\Tests\System\Presentation\Http;

use App\System\Infrastructure\PlatformAccess;
use App\System\Presentation\Http\PlatformRouteGuard;
use Doctrine\DBAL\Connection;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use Symfony\Component\HttpKernel\Event\ControllerEvent;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\HttpKernelInterface;
use Symfony\Component\Security\Csrf\CsrfToken;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;

final class PlatformRouteGuardTest extends TestCase
{
    #[DataProvider('protectedRoutes')]
    public function testGuestsCannotEnterPlatformRoutes(string $route): void
    {
        $connection = $this->createMock(Connection::class);
        $connection->expects(self::never())->method('fetchOne');
        $guard = new PlatformRouteGuard(new PlatformAccess($connection), $this->createStub(CsrfTokenManagerInterface::class));

        $this->expectException(AccessDeniedHttpException::class);
        $guard($this->event($route, 'GET'));
    }

    public static function protectedRoutes(): iterable
    {
        yield ['moderator_queue'];
        yield ['platform_moderator_assign'];
        yield ['admin_catalog_products_list'];
        yield ['tenant_create'];
    }

    public function testStoreOwnerHasNoPlatformAccess(): void
    {
        $connection = $this->createStub(Connection::class);
        $connection->method('fetchOne')->willReturn(false);
        $guard = new PlatformRouteGuard(new PlatformAccess($connection), $this->createStub(CsrfTokenManagerInterface::class));

        $this->expectException(AccessDeniedHttpException::class);
        $guard($this->event('admin_catalog_products_list', 'GET', 'owner@example.test'));
    }

    public function testModerationRequiresCsrfEvenWithPlatformRole(): void
    {
        $connection = $this->createStub(Connection::class);
        $connection->method('fetchOne')->willReturn('moderator-id');
        $tokens = $this->createMock(CsrfTokenManagerInterface::class);
        $tokens->expects(self::once())->method('isTokenValid')->with(new CsrfToken('platform_write', ''))->willReturn(false);
        $guard = new PlatformRouteGuard(new PlatformAccess($connection), $tokens);

        $this->expectException(AccessDeniedHttpException::class);
        $guard($this->event('moderator_review', 'POST', 'moderator@example.test'));
    }

    public function testAuthorizedReviewCarriesAuthenticatedActorId(): void
    {
        $connection = $this->createMock(Connection::class);
        $connection->expects(self::once())->method('fetchOne')
            ->with(self::isString(), ['email' => 'moderator@example.test', 'moderation' => 1])
            ->willReturn('moderator-id');
        $tokens = $this->createMock(CsrfTokenManagerInterface::class);
        $tokens->expects(self::once())->method('isTokenValid')->with(new CsrfToken('platform_write', 'valid'))->willReturn(true);
        $guard = new PlatformRouteGuard(new PlatformAccess($connection), $tokens);
        $event = $this->event('moderator_review', 'POST', 'moderator@example.test');
        $event->getRequest()->request->set('_token', 'valid');

        $guard($event);

        self::assertSame('moderator-id', $event->getRequest()->attributes->get(PlatformRouteGuard::ACTOR_ID));
    }

    private function event(string $route, string $method, ?string $email = null): ControllerEvent
    {
        $request = Request::create('/', $method);
        $request->attributes->set('_route', $route);
        if ($email !== null) {
            $session = new Session(new MockArraySessionStorage());
            $session->set('shopsbox_auth_email', $email);
            $request->setSession($session);
        }

        return new ControllerEvent($this->createStub(HttpKernelInterface::class), static fn () => null, $request, HttpKernelInterface::MAIN_REQUEST);
    }
}
