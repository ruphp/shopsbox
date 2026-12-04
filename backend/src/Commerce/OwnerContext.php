<?php

declare(strict_types=1);

namespace App\Commerce;

use App\System\Infrastructure\OwnerHelpIdentity;
use App\Tenant\Application\Dto\StoreSettingsView;
use App\Tenant\Application\UseCase\ShowStoreSettingsUseCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\Security\Csrf\CsrfToken;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;

final readonly class OwnerContext
{
    public function __construct(private ShowStoreSettingsUseCase $settings, private OwnerHelpIdentity $identity, private CsrfTokenManagerInterface $csrf) {}

    public function require(Request $request): StoreSettingsView
    {
        $email = $request->getSession()->get('shopsbox_auth_email');
        if (!is_string($email) || $email === '') throw new AccessDeniedHttpException('Войдите в кабинет владельца магазина.');
        try { $settings = $this->settings->execute($email); }
        catch (\App\Tenant\Application\Exception\StoreSettingsAccessDenied) { throw new AccessDeniedHttpException('Нет доступа к магазину.'); }
        if ($this->identity->resolve($email, $settings) === null) throw new AccessDeniedHttpException('Нет доступа к магазину.');
        if (!$request->isMethodSafe() && !$this->csrf->isTokenValid(new CsrfToken('commerce_write', $request->request->getString('_token')))) {
            throw new AccessDeniedHttpException('Обновите страницу и повторите действие.');
        }
        return $settings;
    }

    public static function plan(StoreSettingsView $settings): string
    {
        if ($settings->planExpiresAt !== null && new \DateTimeImmutable($settings->planExpiresAt) <= new \DateTimeImmutable()) return 'free';
        return in_array($settings->plan, ['start', 'business'], true) ? $settings->plan : 'free';
    }
}
