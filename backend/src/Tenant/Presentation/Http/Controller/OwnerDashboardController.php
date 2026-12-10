<?php

declare(strict_types=1);

namespace App\Tenant\Presentation\Http\Controller;

use App\System\Infrastructure\PlatformAccess;
use App\Tenant\Application\Contracts\UserPasswordRepository;
use App\Tenant\Application\Exception\StoreSettingsAccessDenied;
use App\Tenant\Application\UseCase\ShowStoreSettingsUseCase;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Twig\Environment;
use App\Tenant\Application\Service\StoreLaunchFlow;
use App\Commerce\Dashboard\StoreDashboard;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Security\Csrf\CsrfToken;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;

#[Route('/owner')]
final readonly class OwnerDashboardController
{
    public function __construct(
        private Environment $twig,
        private ShowStoreSettingsUseCase $showStoreSettings,
        private UserPasswordRepository $users,
        private PlatformAccess $platformAccess,
        private StoreLaunchFlow $launch,
        private StoreDashboard $dashboard,
        private CsrfTokenManagerInterface $csrfTokens,
    ) {
    }

    #[Route('', name: 'owner_dashboard', methods: ['GET'])]
    public function index(Request $request): Response
    {
        $ownerEmail = $this->ownerEmail($request);
        if ($ownerEmail === null) {
            return new RedirectResponse('/auth/login');
        }

        try {
            $settings = $this->showStoreSettings->execute($ownerEmail);
        } catch (StoreSettingsAccessDenied $exception) {
            return new Response($exception->getMessage(), Response::HTTP_FORBIDDEN);
        }

        $templateTarget = \App\Tenant\Presentation\Http\TemplateChoiceSession::consume($request->getSession());
        if (($settings->themeSettings['launch_setup']['version'] ?? 0)===2 && !isset($settings->themeSettings['launch_setup']['theme'])) {
            $query=[];if ($templateTarget!==null) parse_str(parse_url($templateTarget,PHP_URL_QUERY) ?? '',$query);
            return new RedirectResponse('/owner/store/appearance/start'.($query?'?'.http_build_query($query):''));
        }
        $launch = $this->launch->forSettings($settings);
        if ($launch->guidedStart && !$launch->initialComplete()) $templateTarget = null;
        if ($templateTarget) return new RedirectResponse($templateTarget);
        $request->attributes->set('_shopsbox_launch_progress', $launch);
        $success = $request->getSession()->remove('shopsbox_publication_success');
        $submissionSucceeded = is_array($success) && ($success['store'] ?? null) === $settings->storeId && in_array($settings->publicationStatus, ['pending_review', 'published'], true);
        $operational = $launch->initialComplete() && !$submissionSucceeded;
        $activation = ($launch->initialComplete() || $submissionSucceeded) ? $request->getSession()->remove('shopsbox_publication_support_activation') : null;
        if (!is_array($activation) || ($activation['store'] ?? null) !== $settings->storeId || $settings->publicationStatus !== 'pending_review') $activation = null;
        $overviewEligible = (!$launch->guidedStart ? $submissionSucceeded : !$submissionSucceeded)
            && $request->getSession()->get('shopsbox_publication_intro_store') === $settings->storeId
            && $this->launch->introPending($settings, $launch);
        return new Response($this->twig->render($operational ? 'tenant/owner_overview.html.twig' : ($launch->guidedStart ? 'tenant/owner_launch.html.twig' : 'tenant/owner_dashboard.html.twig'), [
            'settings' => $settings,
            'phoneVerified' => $this->users->hasVerifiedPhone($ownerEmail),
            'canModerate' => $this->platformAccess->findActorId($ownerEmail, true) !== null,
            'launch' => $launch,
            'dashboard' => $operational ? $this->dashboard->snapshot($settings, $request->query->getInt('days', 7)) : null,
            'autoOverviewIntro' => $overviewEligible,
            'launchGuidePending' => $this->launch->launchGuidePending($settings, $launch),
            'submissionSucceeded' => $submissionSucceeded,
            'supportActivation' => $activation['id'] ?? null,
        ]), Response::HTTP_OK, ['Cache-Control' => 'private, no-store, max-age=0']);
    }

    #[Route('/overview-intro/claim', name: 'owner_overview_intro_claim', methods: ['POST'])]
    public function claimIntro(Request $request): Response
    {
        $email = $this->ownerEmail($request);
        $headers = ['Cache-Control' => 'private, no-store'];
        if ($email === null) return new JsonResponse(['error' => 'authentication_required'], 401, $headers);
        try {
            $settings = $this->showStoreSettings->execute($email);
            if (!$this->csrfTokens->isTokenValid(new CsrfToken('owner_overview_intro_'.$settings->storeId, $request->request->getString('_token')))) return new JsonResponse(['error' => 'invalid_token'], 403, $headers);
            if ($request->getSession()->get('shopsbox_publication_intro_store') !== $settings->storeId) return new JsonResponse(['claimed' => false], 200, $headers);
            $claimed = $this->launch->claimIntro($email);
            if ($claimed) $request->getSession()->remove('shopsbox_publication_intro_store');
            return new JsonResponse(['claimed' => $claimed], 200, $headers);
        } catch (StoreSettingsAccessDenied) {
            return new JsonResponse(['error' => 'access_denied'], 403, $headers);
        }
    }

    #[Route('/launch-tour/claim', name: 'owner_launch_tour_claim', methods: ['POST'])]
    public function claimLaunchGuide(Request $request): Response
    {
        $email = $this->ownerEmail($request);
        $headers = ['Cache-Control'=>'private, no-store'];
        if ($email === null) return new JsonResponse(['error'=>'authentication_required'], 401, $headers);
        try {
            $settings = $this->showStoreSettings->execute($email);
            if (!$this->csrfTokens->isTokenValid(new CsrfToken('owner_launch_tour_'.$settings->storeId, $request->request->getString('_token')))) return new JsonResponse(['error'=>'invalid_token'], 403, $headers);
            return new JsonResponse(['claimed'=>$this->launch->claimLaunchGuide($email)], 200, $headers);
        } catch (StoreSettingsAccessDenied) {return new JsonResponse(['error'=>'access_denied'], 403, $headers);}
    }

    private function ownerEmail(Request $request): ?string
    {
        $email = $request->getSession()->get('shopsbox_auth_email');

        return is_string($email) && $email !== '' ? $email : null;
    }

}
