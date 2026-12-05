<?php

declare(strict_types=1);

namespace App\System\Presentation\Http\Controller;

use App\System\Application\Service\ServiceTariffs;
use App\Tenant\Application\UseCase\ShowStoreSettingsUseCase;
use App\Tenant\Application\Exception\StoreSettingsAccessDenied;
use App\System\Infrastructure\ServiceInformationAccess;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Twig\Environment;

final readonly class ServiceInformationController
{
    public function __construct(
        private Environment $twig,
        private ServiceInformationAccess $access,
        private ServiceTariffs $tariffs,
        private array $serviceInformation,
        private ShowStoreSettingsUseCase $storeSettings,
    ) {
    }

    #[Route('/service', name: 'owner_service', methods: ['GET'])]
    #[Route('/service/terms', name: 'owner_service_terms', methods: ['GET'], defaults: ['page' => 'terms'])]
    #[Route('/service/details', name: 'owner_service_details', methods: ['GET'], defaults: ['page' => 'details'])]
    public function show(Request $request, string $page = 'overview'): Response
    {
        $email = $request->hasSession() ? $request->getSession()->get('shopsbox_auth_email') : null;
        if (!is_string($email) || $email === '') {
            $response = new RedirectResponse('/auth/login');
        } elseif (!$this->access->allows($email)) {
            $response = new Response('Раздел доступен только владельцам магазинов.', Response::HTTP_FORBIDDEN);
        } else {
            try {
                $settings = $this->storeSettings->execute($email);
                $response = new Response($this->twig->render('service/' . $page . '.html.twig', [
                    'service' => $this->serviceInformation,
                    'tariffs' => $this->tariffs->all(),
                    'page' => $page,
                    'settings' => $settings,
                ]));
            } catch (StoreSettingsAccessDenied) { $response = new Response('Раздел доступен только владельцам магазинов.', 403); }
        }

        $response->headers->set('Cache-Control', 'private, no-store, max-age=0');
        $response->headers->set('X-Robots-Tag', 'noindex, nofollow, noarchive');
        $response->headers->set('Referrer-Policy', 'no-referrer');
        $response->headers->set('Vary', 'Cookie');
        $response->headers->set('Content-Security-Policy', "default-src 'self'; script-src 'self' 'unsafe-inline' https://sitewidget.ru/static/lib.js; style-src 'self' 'unsafe-inline' https://sitewidget.ru/static/lib.css https://sitewidget.ru/custom/custom_14.css; img-src 'self' data: https://sitewidget.ru; connect-src 'self' https://sitewidget.ru/api/ wss://sitewidget.ru/ws-support; frame-ancestors 'none'; base-uri 'none'; form-action 'self'");

        return $response;
    }
}
