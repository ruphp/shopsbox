<?php

declare(strict_types=1);

namespace App\Sales\Presentation\Http\Controller;

use App\Sales\Application\UseCase\ConfigureCheckoutShippingUseCase;
use App\Sales\Application\Exception\ShippingUnavailable;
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

final readonly class OwnerShippingParcelsController
{
    public function __construct(private ShowStoreSettingsUseCase $stores, private ConfigureCheckoutShippingUseCase $shipping, private CsrfTokenManagerInterface $tokens, private Environment $twig)
    {
    }

    #[Route('/owner/store/delivery/parcels', name: 'owner_shipping_parcels', methods: ['GET', 'POST'])]
    public function show(Request $request): Response
    {
        $email = $request->getSession()->get('shopsbox_auth_email');
        if (!is_string($email) || $email === '') {
            return new RedirectResponse('/auth/login');
        }
        $page = max(1, min(100000, $request->query->getInt('page', 1)));
        try {
            $store = $this->stores->execute($email);
            $view = $this->shipping->show($email, $store->storeId, $page);
            $values = $view['values'];
            $rows = $view['rows'];
            $error = null;
            if ($request->isMethod('POST')) {
                if (!$this->tokens->isTokenValid(new CsrfToken('shipping_parcels', $request->request->getString('_token')))) {
                    throw new AccessDeniedHttpException('Недействительный защитный токен.');
                }
                try {
                    $input = ['enabled' => $request->request->getBoolean('enabled')];
                    foreach (['revision', 'action', 'fromAddress', 'item_key', 'kind', 'weightGrams', 'lengthCm', 'widthCm', 'heightCm'] as $field) {
                        $input[$field] = $request->request->getString($field);
                    }
                    $this->shipping->save($email, $store->storeId, $store->defaultCurrency, $page, $input);

                    return new RedirectResponse('/owner/store/delivery/parcels?page=' . $page . '&saved=1', Response::HTTP_SEE_OTHER);
                } catch (InvalidArgumentException|ShippingUnavailable $exception) {
                    $error = $exception->getMessage();
                }
            }

            return new Response($this->twig->render('tenant/shipping_parcels.html.twig', ['settings' => $store, 'values' => $values, 'rows' => array_slice($rows, 0, 20), 'page' => $page, 'hasNext' => count($rows) > 20, 'error' => $error, 'saved' => $request->query->getBoolean('saved')]), $error === null ? 200 : 422,
                ['Cache-Control' => 'private, no-store', 'X-Robots-Tag' => 'noindex, nofollow', 'Referrer-Policy' => 'no-referrer']);
        } catch (StoreSettingsAccessDenied) {
            throw new AccessDeniedHttpException('Настройки упаковки недоступны.');
        }
    }
}
