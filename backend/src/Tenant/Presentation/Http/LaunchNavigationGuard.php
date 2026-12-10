<?php
declare(strict_types=1);
namespace App\Tenant\Presentation\Http;

use App\Tenant\Application\Exception\StoreSettingsAccessDenied;
use App\Tenant\Application\Service\StoreLaunchFlow;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\KernelEvents;

#[AsEventListener(event: KernelEvents::REQUEST, priority: -10)]
final readonly class LaunchNavigationGuard
{
    public function __construct(private StoreLaunchFlow $launch) {}

    public function __invoke(RequestEvent $event): void
    {
        $request = $event->getRequest();
        if (!$event->isMainRequest() || !str_starts_with($request->getPathInfo(), '/owner') || !$request->hasSession()) return;
        $email = $request->getSession()->get('shopsbox_auth_email');
        if (!is_string($email) || $email === '') return;
        try {$progress = $this->launch->progress($email);} catch (StoreSettingsAccessDenied) {return;}
        $request->attributes->set('_shopsbox_launch_progress', $progress);
        if (!$progress->guidedStart || $progress->initialComplete() || $progress->publicationReady) return;
        $route = $request->attributes->get('_route', '');
        if (str_starts_with($request->getPathInfo(), '/owner/help/')) return;
        $allowed = ['owner_dashboard','owner_store_settings','owner_store_settings_update','owner_launch_tour_claim'];
        if ($progress->detailsReady) $allowed[] = 'owner_store_start';
        if ($progress->detailsReady && $progress->appearanceReady) $allowed = array_merge($allowed, ['owner_store_publication','owner_store_publication_update']);
        if (in_array($route, $allowed, true)) return;
        $event->setResponse($request->isXmlHttpRequest()
            ? new JsonResponse(['error'=>'Сначала завершите первые шаги.', 'next'=>'/owner'], 409, ['Cache-Control'=>'private, no-store'])
            : new RedirectResponse('/owner#launch-'.$progress->nextStep(), 303));
    }
}
