<?php

declare(strict_types=1);

namespace App\Tenant\Presentation\Twig;

use App\Tenant\Application\Contracts\StoreRepository;
use Doctrine\DBAL\Connection;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\KernelEvents;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

final class OwnerSupportExtension extends AbstractExtension
{
    public function __construct(
        private readonly RequestStack $requests,
        private readonly StoreRepository $stores,
        private readonly Connection $db,
    ) {
    }

    public function getFunctions(): array
    {
        return [new TwigFunction('owner_support_profile', $this->profile(...))];
    }

    public function profile(): ?array
    {
        $request = $this->requests->getMainRequest();
        if ($request === null || !$request->hasSession()
            || ($request->getPathInfo() !== '/owner' && !str_starts_with($request->getPathInfo(), '/owner/'))) {
            return null;
        }
        $email = $request->getSession()->get('shopsbox_auth_email');
        if (!is_string($email) || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            return null;
        }
        $email = strtolower(trim($email));
        $settings = $this->stores->findSettingsByOwnerEmail($email);
        if ($settings === null) {
            return null;
        }

        $persisted = $this->db->fetchAssociative(<<<'SQL'
            SELECT u.id,u.email,u.display_name,u.verified_phone,u.phone_verified_at FROM users u
            JOIN user_roles a ON a.user_id=u.id AND a.tenant_id=u.tenant_id
            JOIN roles r ON r.id=a.role_id
            JOIN stores s ON s.id=a.store_id AND s.tenant_id=a.tenant_id
            WHERE u.email=:email AND u.status='active'
              AND r.code='store_owner' AND r.scope='store'
              AND s.id=:store AND s.tenant_id=:tenant
            LIMIT 1
            SQL, ['email' => $email, 'store' => $settings->storeId, 'tenant' => $settings->tenantId]);

        if (!$persisted || !is_string($persisted['email']) || filter_var($persisted['email'], FILTER_VALIDATE_EMAIL) === false) {
            return null;
        }

        $request->attributes->set('_owner_support_profile_embedded', true);
        return [
            'id' => (string) $persisted['id'],
            'email' => $persisted['email'],
            'name' => trim((string) $persisted['display_name']) ?: null,
            'phone' => $persisted['phone_verified_at'] !== null ? (trim((string) $persisted['verified_phone']) ?: null) : null,
            'context' => hash('sha256', 'shopsbox-support:v1:'.$persisted['id'].':'.$settings->tenantId.':'.$settings->storeId),
        ];
    }

    #[AsEventListener(event: KernelEvents::RESPONSE)]
    public function protectProfileResponse(ResponseEvent $event): void
    {
        if (!$event->isMainRequest() || $event->getRequest()->attributes->get('_owner_support_profile_embedded') !== true) return;
        $response = $event->getResponse();
        $response->headers->set('Cache-Control', 'private, no-store, max-age=0');
        $response->setVary('Cookie', false);
    }
}
