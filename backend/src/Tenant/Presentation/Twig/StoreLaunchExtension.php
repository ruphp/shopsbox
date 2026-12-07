<?php

declare(strict_types=1);

namespace App\Tenant\Presentation\Twig;

use App\Tenant\Application\Dto\StoreLaunchProgress;
use App\Tenant\Application\Exception\StoreSettingsAccessDenied;
use App\Tenant\Application\Service\StoreLaunchFlow;
use Symfony\Component\HttpFoundation\RequestStack;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

final class StoreLaunchExtension extends AbstractExtension
{
    public function __construct(
        private readonly RequestStack $requests,
        private readonly StoreLaunchFlow $launch,
    ) {
    }

    public function getFunctions(): array
    {
        return [new TwigFunction('owner_launch_progress', $this->progress(...))];
    }

    public function progress(): ?StoreLaunchProgress
    {
        $request = $this->requests->getMainRequest();
        if ($request === null || !$request->hasSession()) {
            return null;
        }

        $email = $request->getSession()->get('shopsbox_auth_email');
        if (!is_string($email) || $email === '') {
            return null;
        }

        $cacheKey = '_shopsbox_launch_progress';
        if ($request->attributes->has($cacheKey)) {
            return $request->attributes->get($cacheKey);
        }

        try {
            // Read persisted settings, never the submitted or preview form DTO.
            $progress = $this->launch->progress($email);
        } catch (StoreSettingsAccessDenied) {
            $progress = null;
        }

        $request->attributes->set($cacheKey, $progress);

        return $progress;
    }
}
