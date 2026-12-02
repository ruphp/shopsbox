<?php

declare(strict_types=1);

namespace App\Sales\Presentation\Http\Controller;

use App\Sales\Application\UseCase\StoreDeliverySettingsUseCase;
use App\Sales\Application\Service\DeliveryProviderCatalog;
use App\Tenant\Application\Exception\StoreSettingsAccessDenied;
use App\Tenant\Application\UseCase\ShowStoreSettingsUseCase;
use InvalidArgumentException;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Csrf\CsrfToken;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;
use Twig\Environment;

final readonly class OwnerDeliverySettingsController
{
    public function __construct(
        private Environment $twig,
        private ShowStoreSettingsUseCase $stores,
        private StoreDeliverySettingsUseCase $delivery,
        private CsrfTokenManagerInterface $tokens,
        private DeliveryProviderCatalog $providers,
    ) {
    }

    #[Route('/owner/store/delivery', name: 'owner_delivery_settings', methods: ['GET', 'POST'])]
    public function settings(Request $request): Response
    {
        $email = $request->getSession()->get('shopsbox_auth_email');
        if (!is_string($email) || $email === '') {
            return new RedirectResponse('/auth/login');
        }
        try {
            $store = $this->stores->execute($email);
            $delivery = $this->delivery->show($email, $store->storeId);
        } catch (StoreSettingsAccessDenied) {
            throw new AccessDeniedHttpException('Настройки доставки недоступны.');
        }
        $values = $delivery->toArray() + [
            'courierPrice' => number_format($delivery->courierPriceMinor / 100, 2, '.', ''),
            'freeFrom' => $delivery->freeFromMinor === null ? '' : number_format($delivery->freeFromMinor / 100, 2, '.', ''),
        ];
        $error = null;
        if ($request->isMethod('POST')) {
            if (!$this->tokens->isTokenValid(new CsrfToken('delivery_settings', $request->request->getString('_token')))) {
                throw new AccessDeniedHttpException('Недействительный защитный токен.');
            }
            $values = [];
            foreach (['pickupEnabled', 'courierEnabled', 'quoteEnabled'] as $name) {
                $values[$name] = $request->request->getBoolean($name);
            }
            foreach (['pickupAddress', 'pickupHours', 'pickupInstructions', 'courierZone', 'courierPrice', 'freeFrom', 'quoteInstructions'] as $name) {
                $values[$name] = trim($request->request->getString($name));
            }
            try {
                $this->delivery->save($email, $store->storeId, $values);

                return new RedirectResponse('/owner/store/delivery?saved=1', Response::HTTP_SEE_OTHER);
            } catch (InvalidArgumentException $exception) {
                $error = $exception->getMessage();
            } catch (StoreSettingsAccessDenied) {
                throw new AccessDeniedHttpException('Настройки доставки недоступны.');
            }
        }

        return new Response($this->twig->render('tenant/store_delivery.html.twig', [
            'settings' => $store,
            'values' => $values,
            'error' => $error,
            'saved' => $request->query->getBoolean('saved'),
            'providers' => $this->providers->planned(),
        ]), $error === null ? Response::HTTP_OK : Response::HTTP_UNPROCESSABLE_ENTITY, [
            'Cache-Control' => 'private, no-store',
        ]);
    }
}
