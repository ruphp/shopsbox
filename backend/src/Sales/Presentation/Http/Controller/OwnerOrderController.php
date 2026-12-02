<?php

declare(strict_types=1);

namespace App\Sales\Presentation\Http\Controller;

use App\Sales\Application\Dto\ChangeOrderStatusInput;
use App\Sales\Application\Exception\OwnerOrderNotFound;
use App\Sales\Application\UseCase\ChangeOrderStatusUseCase;
use App\Sales\Application\UseCase\ListOwnerOrdersUseCase;
use App\Sales\Domain\InvalidOrderTransition;
use App\Sales\Domain\OrderStatus;
use App\Sales\Domain\OrderStatusConflict;
use App\Tenant\Application\Exception\StoreSettingsAccessDenied;
use App\Tenant\Application\UseCase\ShowStoreSettingsUseCase;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Security\Csrf\CsrfToken;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;
use Twig\Environment;

final readonly class OwnerOrderController
{
    public function __construct(
        private Environment $twig,
        private ShowStoreSettingsUseCase $showStoreSettings,
        private ListOwnerOrdersUseCase $listOrders,
        private ChangeOrderStatusUseCase $changeOrderStatus,
        private CsrfTokenManagerInterface $csrfTokens,
    ) {
    }

    #[Route('/owner/orders', name: 'owner_orders', methods: ['GET'])]
    public function index(Request $request): Response
    {
        $email = $request->getSession()->get('shopsbox_auth_email');
        if (!is_string($email) || $email === '') {
            return new RedirectResponse('/auth/login');
        }

        try {
            $settings = $this->showStoreSettings->execute($email);
        } catch (StoreSettingsAccessDenied $exception) {
            return new Response($exception->getMessage(), Response::HTTP_FORBIDDEN);
        }

        $status = $request->query->getString('status');
        $search = mb_substr(trim($request->query->getString('q')), 0, 80);
        if ($status !== '' && OrderStatus::tryFrom($status) === null) {
            return new Response('Неизвестный статус заказа.', Response::HTTP_BAD_REQUEST);
        }
        $orders = $this->listOrders->execute($email, OrderStatus::tryFrom($status), $search);

        return new Response($this->twig->render('tenant/orders.html.twig', [
            'settings' => $settings,
            'orders' => $orders,
            'statuses' => OrderStatus::cases(),
            'selectedStatus' => $status,
            'search' => $search,
        ]), Response::HTTP_OK, ['Cache-Control' => 'private, no-store, max-age=0', 'X-Robots-Tag' => 'noindex, nofollow', 'Referrer-Policy' => 'no-referrer']);
    }

    #[Route('/owner/orders/{id}/status', name: 'owner_order_status', requirements: ['id' => '[0-9a-fA-F-]{36}'], methods: ['POST'])]
    public function changeStatus(Request $request, string $id): Response
    {
        $email = $request->getSession()->get('shopsbox_auth_email');
        if (!is_string($email) || $email === '') {
            return new RedirectResponse('/auth/login');
        }
        if (!$this->csrfTokens->isTokenValid(new CsrfToken('order_status', $request->request->getString('_token')))) {
            throw new AccessDeniedHttpException('Недействительный защитный токен.');
        }

        try {
            $settings = $this->showStoreSettings->execute($email);
            $changed = $this->changeOrderStatus->execute(new ChangeOrderStatusInput(
                $email,
                $settings->storeId,
                $id,
                $request->request->getString('expected_status'),
                $request->request->getString('status'),
                $request->request->getString('note'),
            ));
            $request->getSession()->getFlashBag()->add('order_success', $changed ? 'Статус заказа сохранен.' : 'Этот статус уже установлен.');
        } catch (OwnerOrderNotFound|StoreSettingsAccessDenied $exception) {
            throw new NotFoundHttpException('Заказ не найден.', $exception);
        } catch (InvalidOrderTransition|OrderStatusConflict $exception) {
            $request->getSession()->getFlashBag()->add('order_error', $exception->getMessage());
        }

        return new RedirectResponse('/owner/orders#order-' . $id, Response::HTTP_SEE_OTHER);
    }
}
