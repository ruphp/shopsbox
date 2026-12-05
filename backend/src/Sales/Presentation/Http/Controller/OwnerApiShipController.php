<?php

declare(strict_types=1);

namespace App\Sales\Presentation\Http\Controller;

use App\Sales\Application\Exception\ShippingUnavailable;
use App\Sales\Application\UseCase\ManageApiShipUseCase;
use App\Sales\Domain\ShippingMode;
use App\Sales\Domain\ShippingRateRequest;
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

final readonly class OwnerApiShipController
{
    public function __construct(
        private ShowStoreSettingsUseCase $stores,
        private ManageApiShipUseCase $apiShip,
        private CsrfTokenManagerInterface $tokens,
        private Environment $twig,
    ) {
    }

    #[Route('/owner/store/delivery/apiship', name: 'owner_apiship', methods: ['GET', 'POST'])]
    public function show(Request $request): Response
    {
        $email = $request->getSession()->get('shopsbox_auth_email');
        if (!is_string($email) || $email === '') {
            return $this->protect(new RedirectResponse('/auth/login'));
        }
        $mode = ShippingMode::tryFrom($request->isMethod('POST') ? $request->request->getString('mode') : $request->query->getString('mode', 'test'));
        if ($mode === null) {
            return $this->protect(new Response('Неизвестный контур доставки.', Response::HTTP_BAD_REQUEST));
        }
        try {
            $store = $this->stores->execute($email);
            $view = $this->apiShip->show($email, $store->storeId, $mode);
        } catch (StoreSettingsAccessDenied) {
            throw new AccessDeniedHttpException('Подключение доставки недоступно.');
        }
        $values = [
            'fromAddress' => $mode === ShippingMode::Test ? ShippingRateRequest::DEMO_FROM : '',
            'toAddress' => $mode === ShippingMode::Test ? ShippingRateRequest::DEMO_TO : '',
            'weightGrams' => '', 'lengthCm' => '', 'widthCm' => '', 'heightCm' => '',
            'assessedCost' => '', 'city' => '', 'provider' => '',
        ];
        $rates = null;
        $points = null;
        $error = null;
        $status = Response::HTTP_OK;
        if ($request->isMethod('POST')) {
            if (!$this->tokens->isTokenValid(new CsrfToken('apiship_connection', $request->request->getString('_token')))) {
                throw new AccessDeniedHttpException('Недействительный защитный токен.');
            }
            foreach (array_keys($values) as $field) {
                $values[$field] = trim($request->request->getString($field, $values[$field]));
            }
            try {
                $action = $request->request->getString('action');
                if ($action === 'connect') {
                    $limitKey = 'shopsbox_apiship_check_' . $store->storeId . '_' . $mode->value;
                    $lastAttempt = $request->getSession()->get($limitKey, 0);
                    if (is_int($lastAttempt) && $lastAttempt > time() - 5) {
                        throw new ShippingUnavailable('request_busy', 'Повторная проверка доступна через несколько секунд.');
                    }
                    $request->getSession()->set($limitKey, time());
                    $this->apiShip->connect($email, $store->storeId, $mode, $request->request->getString('token'), $request->request->getString('revision'));
                    $request->getSession()->getFlashBag()->add('apiship_success', 'Доступ к ApiShip проверен, ключ сохранен в защищенном хранилище.');

                    return $this->protect(new RedirectResponse('/owner/store/delivery/apiship?mode=' . $mode->value, Response::HTTP_SEE_OTHER));
                }
                if ($action === 'disconnect') {
                    $this->apiShip->disconnect($email, $store->storeId, $mode, $request->request->getString('revision'));
                    $request->getSession()->getFlashBag()->add('apiship_success', 'Ключ удален из ShopsBox. Для отзыва самого токена используйте кабинет ApiShip.');

                    return $this->protect(new RedirectResponse('/owner/store/delivery/apiship?mode=' . $mode->value, Response::HTTP_SEE_OTHER));
                }
                if ($action === 'calculate') {
                    if ($store->defaultCurrency !== 'RUB') {
                        throw new InvalidArgumentException('Калькулятор ApiShip работает с рублями. Автоматическая конвертация валюты не выполняется.');
                    }
                    $rates = $this->apiShip->calculate($email, $store->storeId, $mode, ShippingRateRequest::fromInput($values));
                } elseif ($action === 'points') {
                    $points = $this->apiShip->points($email, $store->storeId, $mode, $values['city'], $values['provider']);
                } else {
                    throw new InvalidArgumentException('Неизвестное действие.');
                }
            } catch (ShippingUnavailable $exception) {
                $error = $exception->getMessage();
                $status = in_array($exception->reason, ['connection_changed', 'request_busy'], true) ? Response::HTTP_CONFLICT : Response::HTTP_BAD_GATEWAY;
            } catch (InvalidArgumentException $exception) {
                $error = $exception->getMessage();
                $status = Response::HTTP_UNPROCESSABLE_ENTITY;
            } catch (StoreSettingsAccessDenied) {
                throw new AccessDeniedHttpException('Подключение доставки недоступно.');
            }
            $view = $this->apiShip->show($email, $store->storeId, $mode);
        }

        return $this->protect(new Response($this->twig->render('tenant/apiship.html.twig', [
            'settings' => $store, 'mode' => $mode->value, 'view' => $view, 'values' => $values,
            'rates' => $rates, 'points' => $points, 'error' => $error,
        ]), $status));
    }

    private function protect(Response $response): Response
    {
        $response->headers->set('Cache-Control', 'private, no-store, max-age=0');
        $response->headers->set('X-Robots-Tag', 'noindex, nofollow, noarchive');
        $response->headers->set('Referrer-Policy', 'no-referrer');
        $response->headers->set('Vary', 'Cookie');
        $response->headers->set('Content-Security-Policy', "default-src 'self'; script-src 'self' 'unsafe-inline' https://sitewidget.ru/static/lib.js; style-src 'self' 'unsafe-inline' https://sitewidget.ru/static/lib.css https://sitewidget.ru/custom/custom_14.css; img-src 'self' data: https://sitewidget.ru; connect-src 'self' https://sitewidget.ru/api/ wss://sitewidget.ru/ws-support; frame-ancestors 'none'; base-uri 'none'; form-action 'self'");

        return $response;
    }
}
