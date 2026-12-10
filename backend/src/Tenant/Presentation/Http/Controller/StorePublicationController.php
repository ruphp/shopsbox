<?php

declare(strict_types=1);

namespace App\Tenant\Presentation\Http\Controller;

use App\Tenant\Application\Contracts\UserPasswordRepository;
use App\Tenant\Application\Exception\InvalidTenantInput;
use App\Tenant\Application\Exception\StoreSettingsAccessDenied;
use App\Tenant\Application\UseCase\ShowStoreSettingsUseCase;
use App\Tenant\Application\UseCase\UpdateStorePublicationUseCase;
use App\Tenant\Application\Service\StoreLaunchFlow;
use App\Tenant\Presentation\Http\Form\UpdateStorePublicationForm;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Csrf\CsrfToken;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;
use Twig\Environment;

#[Route('/owner/store/publication')]
final readonly class StorePublicationController
{
    public function __construct(
        private Environment $twig,
        private ShowStoreSettingsUseCase $showStoreSettings,
        private UpdateStorePublicationUseCase $updateStorePublication,
        private UpdateStorePublicationForm $form,
        private UserPasswordRepository $users,
        private CsrfTokenManagerInterface $csrfTokens,
        private StoreLaunchFlow $launch,
        private ?\App\Tenant\Infrastructure\Persistence\Doctrine\StoreIndexing $indexing = null,
    ) {
    }

    #[Route('', name: 'owner_store_publication', methods: ['GET'])]
    public function show(Request $request): Response
    {
        $ownerEmail = $this->ownerEmail($request);
        if ($ownerEmail === null) {
            return new RedirectResponse('/auth/login');
        }
        if (!$this->users->hasVerifiedPhone($ownerEmail)) {
            return new RedirectResponse('/auth/code?phone_required=1');
        }

        try {
            $settings = $this->showStoreSettings->execute($ownerEmail);
            $progress = $this->launch->forSettings($settings);
            if ($progress->guidedStart && (!$progress->detailsReady || !$progress->appearanceReady)) return new RedirectResponse('/owner');
        } catch (StoreSettingsAccessDenied $exception) {
            return new Response($exception->getMessage(), Response::HTTP_FORBIDDEN);
        }

        $activation = $request->getSession()->remove('shopsbox_publication_support_activation');
        if (!is_array($activation) || ($activation['store'] ?? null) !== $settings->storeId || $settings->publicationStatus !== 'pending_review') {
            $activation = null;
        }
        return new Response($this->twig->render('tenant/store_publication.html.twig', [
            'settings' => $settings,
            'supportActivation' => $activation['id'] ?? null,
        ]), Response::HTTP_OK, ['Cache-Control' => 'private, no-store, max-age=0']);
    }

    #[Route('', name: 'owner_store_publication_update', methods: ['POST'])]
    public function update(Request $request): Response
    {
        $ownerEmail = $this->ownerEmail($request);
        if ($ownerEmail === null) {
            return new RedirectResponse('/auth/login');
        }
        if (!$this->users->hasVerifiedPhone($ownerEmail)) {
            return new RedirectResponse('/auth/code?phone_required=1');
        }
        if (!$this->csrfTokens->isTokenValid(new CsrfToken('store_publication', $request->request->getString('_token')))) {
            return new Response('Недействительный защитный токен.', Response::HTTP_FORBIDDEN);
        }

        try {
            $before = $this->launch->progress($ownerEmail);
            $settings = $this->updateStorePublication->execute($this->form->fromRequest($request, $ownerEmail));
            $after = $this->launch->recordCompleted($ownerEmail);
        } catch (InvalidTenantInput $exception) {
            $settings = $this->showStoreSettings->execute($ownerEmail);

            if ($request->getPreferredFormat() === 'json') return new JsonResponse(['error'=>$exception->getMessage()], 422, ['Cache-Control'=>'private, no-store']);
            return new Response($this->twig->render('tenant/store_publication.html.twig', [
                'settings' => $settings,
                'error' => $exception->getMessage(),
            ]), $exception->field === 'publication_status' ? Response::HTTP_CONFLICT : Response::HTTP_UNPROCESSABLE_ENTITY, ['Cache-Control' => 'private, no-store, max-age=0']);
        } catch (StoreSettingsAccessDenied $exception) {
            return new Response($exception->getMessage(), Response::HTTP_FORBIDDEN);
        }

        $request->getSession()->set('shopsbox_publication_support_activation', ['store' => $settings->storeId, 'id' => bin2hex(random_bytes(16))]);
        if (!$before->launchCompleted) {
            $request->getSession()->set('shopsbox_publication_success', ['store' => $settings->storeId]);
            if ($after->launchCompleted && in_array($settings->publicationStatus, ['pending_review','published'], true)) {
                $request->getSession()->set('shopsbox_publication_intro_store', $settings->storeId);
            }
            if ($request->getPreferredFormat() === 'json') return new JsonResponse(['url'=>$settings->publicStorefrontUrl(), 'next'=>'/owner'], 200, ['Cache-Control'=>'private, no-store']);
            return new RedirectResponse('/owner', Response::HTTP_SEE_OTHER);
        }
        if ($request->getPreferredFormat() === 'json') return new JsonResponse(['url'=>$settings->publicStorefrontUrl(), 'next'=>'/owner'], 200, ['Cache-Control'=>'private, no-store']);
        return new RedirectResponse('/owner/store/publication', Response::HTTP_SEE_OTHER);
    }

    #[Route('/indexing', name: 'owner_store_indexing_request', methods: ['POST'])]
    public function requestIndexing(Request $request): Response
    {
        $email = $this->ownerEmail($request);
        if ($email === null) return new RedirectResponse('/auth/login');
        if (!$this->users->hasVerifiedPhone($email)) return new RedirectResponse('/auth/code?phone_required=1');
        try {
            $settings = $this->showStoreSettings->execute($email);
            if (!$this->csrfTokens->isTokenValid(new CsrfToken('store_indexing_'.$settings->storeId, $request->request->getString('_token')))) return new Response('Обновите страницу.', 403);
            if ($this->indexing === null) return new Response('Действие недоступно.', 503);
            $this->indexing->request($settings->storeId, $settings->tenantId);
        } catch (StoreSettingsAccessDenied) {return new Response('Магазин недоступен.', 403);}
        catch (\InvalidArgumentException $error) {return new Response($error->getMessage(), 422);}
        return new RedirectResponse('/owner/store/publication', 303);
    }

    private function ownerEmail(Request $request): ?string
    {
        $email = $request->getSession()->get('shopsbox_auth_email');

        return is_string($email) && $email !== '' ? $email : null;
    }

}
