<?php

declare(strict_types=1);

namespace App\System\Presentation\Http;

use App\System\Infrastructure\PlatformAccess;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpKernel\Event\ControllerEvent;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\Security\Csrf\CsrfToken;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;

#[AsEventListener]
final readonly class PlatformRouteGuard
{
    public const ACTOR_ID = 'shopsbox_platform_actor_id';

    public function __construct(
        private PlatformAccess $platformAccess,
        private CsrfTokenManagerInterface $csrfTokens,
    ) {
    }

    public function __invoke(ControllerEvent $event): void
    {
        $request = $event->getRequest();
        $route = (string) $request->attributes->get('_route', '');
        $moderation = str_starts_with($route, 'moderator_');
        $admin = str_starts_with($route, 'platform_') || str_starts_with($route, 'admin_') || $route === 'tenant_create';
        if (!$moderation && !$admin) {
            return;
        }

        $email = $request->hasSession() ? $request->getSession()->get('shopsbox_auth_email') : null;
        if (!is_string($email) || $email === '') {
            throw new AccessDeniedHttpException('Platform access required.');
        }

        $actorId = $this->platformAccess->findActorId($email, $moderation);
        if ($actorId === null) {
            throw new AccessDeniedHttpException('Platform access required.');
        }

        if (!$request->isMethodSafe()) {
            $value = $request->headers->get('X-CSRF-Token') ?? $request->request->getString('_token');
            if (!$this->csrfTokens->isTokenValid(new CsrfToken('platform_write', $value))) {
                throw new AccessDeniedHttpException('Invalid CSRF token.');
            }
        }

        $request->attributes->set(self::ACTOR_ID, $actorId);
    }
}
