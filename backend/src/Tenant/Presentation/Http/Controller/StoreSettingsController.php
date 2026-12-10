<?php

declare(strict_types=1);

namespace App\Tenant\Presentation\Http\Controller;

use App\Tenant\Application\Exception\InvalidTenantInput;
use App\Tenant\Application\Dto\StoreSettingsView;
use App\Tenant\Application\Exception\StoreSettingsAccessDenied;
use App\Tenant\Application\UseCase\ShowStoreSettingsUseCase;
use App\Tenant\Application\UseCase\UpdateStoreSettingsUseCase;
use App\Tenant\Application\Service\StoreLaunchFlow;
use App\Tenant\Presentation\Http\Form\UpdateStoreSettingsForm;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Twig\Environment;

#[Route('/owner/store/settings')]
final readonly class StoreSettingsController
{
    public function __construct(
        private Environment $twig,
        private ShowStoreSettingsUseCase $showStoreSettings,
        private UpdateStoreSettingsUseCase $updateStoreSettings,
        private UpdateStoreSettingsForm $form,
        private StoreLaunchFlow $launch,
    ) {
    }

    #[Route('', name: 'owner_store_settings', methods: ['GET'])]
    public function show(Request $request): Response
    {
        $ownerEmail = $this->ownerEmail($request);
        if ($ownerEmail === null) {
            return new RedirectResponse('/auth/login');
        }

        try {
            $view = $this->showStoreSettings->execute($ownerEmail);
            $progress = $this->launch->forSettings($view);
            if ($progress->guidedStart && !$progress->initialComplete()) return new RedirectResponse('/owner',303);
        } catch (StoreSettingsAccessDenied $exception) {
            return new Response($exception->getMessage(), Response::HTTP_FORBIDDEN);
        }

        return new Response($this->twig->render('tenant/store_settings.html.twig', [
            'settings' => $view,
            'returnTo' => $this->returnPath($request),
            'saved' => $request->query->getBoolean('saved'),
        ]));
    }

    #[Route('', name: 'owner_store_settings_update', methods: ['POST'])]
    public function update(Request $request): Response
    {
        $ownerEmail = $this->ownerEmail($request);
        if ($ownerEmail === null) {
            return new RedirectResponse('/auth/login');
        }

        try {$progress = $this->launch->progress($ownerEmail);} catch (StoreSettingsAccessDenied $error) {return new Response($error->getMessage(),403);}
        if ($progress->guidedStart && !$progress->initialComplete()) return new RedirectResponse('/owner',303);
        $input = $this->form->fromRequest($request, $ownerEmail);
        try {
            $before = $this->launch->progress($ownerEmail);
            $this->updateStoreSettings->execute($input);
        } catch (InvalidTenantInput $exception) {
            $current = $this->showStoreSettings->execute($ownerEmail);
            $submitted = get_object_vars($input);
            unset($submitted['ownerEmail'], $submitted['themeSettings']);

            return new Response($this->twig->render('tenant/store_settings.html.twig', [
                'settings' => new StoreSettingsView(...array_replace(get_object_vars($current), $submitted)),
                'error' => $exception->getMessage(),
                'returnTo' => $this->returnPath($request),
            ]), Response::HTTP_UNPROCESSABLE_ENTITY);
        } catch (StoreSettingsAccessDenied $exception) {
            return new Response($exception->getMessage(), Response::HTTP_FORBIDDEN);
        }

        $after = $this->launch->recordCompleted($ownerEmail);
        $destination = $before->returnAfter($after, 'details');
        if (!$before->initialComplete() && !$after->detailsReady) $destination = '/owner/store/settings?saved=1';
        return new RedirectResponse($destination ?? $this->returnPath($request), Response::HTTP_SEE_OTHER);
    }

    private function returnPath(Request $request): string
    {
        $target = $request->request->getString('_return_to', '/owner');
        if ($request->isMethod('GET') && $request->query->has('return_to')) {
            $target = $request->query->getString('return_to');
        } elseif ($request->isMethod('GET')) {
            $referer = $request->headers->get('referer', '');
            $url = parse_url($referer);
            $origin = parse_url($request->getSchemeAndHttpHost());
            $sameOrigin = is_array($url) && ($url['scheme'] ?? null) === ($origin['scheme'] ?? null)
                && ($url['host'] ?? null) === ($origin['host'] ?? null)
                && ($url['port'] ?? null) === ($origin['port'] ?? null);
            $target = $sameOrigin ? ($url['path'] ?? '/owner') : '/owner';
        }

        return in_array($target, [
            '/owner', '/owner/products', '/owner/orders', '/owner/media',
            '/owner/store/appearance', '/owner/store/pages', '/owner/store/publication',
            '/owner/inventory', '/owner/buyers', '/owner/notifications', '/owner/exchange',
            '/owner/delivery', '/owner/service',
        ], true) ? $target : '/owner';
    }

    private function ownerEmail(Request $request): ?string
    {
        $email = $request->getSession()->get('shopsbox_auth_email');

        return is_string($email) && $email !== '' ? $email : null;
    }
}
