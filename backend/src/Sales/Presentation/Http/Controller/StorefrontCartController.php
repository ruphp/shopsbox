<?php

declare(strict_types=1);

namespace App\Sales\Presentation\Http\Controller;

use App\Sales\Application\Dto\CartLineInput;
use App\Sales\Application\Dto\CartView;
use App\Sales\Application\Dto\CheckoutInput;
use App\Sales\Application\Exception\InvalidCheckout;
use App\Sales\Application\UseCase\BuildCartUseCase;
use App\Sales\Application\UseCase\CheckoutUseCase;
use App\Sales\Application\UseCase\ShowCheckoutConfirmationUseCase;
use App\Sales\Application\UseCase\CheckoutShippingUseCase;
use App\Sales\Application\Exception\ShippingUnavailable;
use App\Sales\Domain\DeliveryQuote;
use InvalidArgumentException;
use App\Sales\Presentation\Http\CheckoutSession;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Csrf\CsrfToken;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;
use Twig\Environment;
use Symfony\Component\Uid\Uuid;

final readonly class StorefrontCartController
{
    public function __construct(
        private Environment $twig,
        private BuildCartUseCase $buildCart,
        private CheckoutUseCase $checkout,
        private CsrfTokenManagerInterface $csrfTokenManager,
        private CheckoutSession $checkoutSession,
        private ShowCheckoutConfirmationUseCase $showConfirmation,
        private CheckoutShippingUseCase $shipping,
        private ?\App\Commerce\Buyer\BuyerAccounts $buyers = null,
    ) {
    }

    #[Route('/s/{storeSlug}/cart', name: 'storefront_cart', methods: ['GET'])]
    #[Route('/cart', name: 'host_storefront_cart', host: '{storeSlug}.shopsbox.ru', methods: ['GET'])]
    #[Route('/cart', name: 'local_host_storefront_cart', host: '{storeSlug}.shopsbox.local', methods: ['GET'])]
    public function show(Request $request, string $storeSlug): Response
    {
        return $this->renderCart($request, $storeSlug);
    }

    #[Route('/s/{storeSlug}/cart/summary', name: 'storefront_cart_summary', methods: ['GET'])]
    #[Route('/cart/summary', name: 'host_storefront_cart_summary', host: '{storeSlug}.shopsbox.ru', methods: ['GET'])]
    #[Route('/cart/summary', name: 'local_host_storefront_cart_summary', host: '{storeSlug}.shopsbox.local', methods: ['GET'])]
    public function summary(Request $request, string $storeSlug): Response
    {
        $cart = $this->buildCart->execute($storeSlug, $this->lineInputs($request, $storeSlug),$this->couponCode($request,$storeSlug));
        if ($cart === null) return $this->json(['error' => 'Магазин недоступен.'], 404);
        $base = substr($this->cartPath($request, $storeSlug), 0, -5);
        $items = array_map(static fn ($item): array => ['name' => $item->productName, 'variant' => $item->variantName, 'quantity' => $item->quantity, 'totalMinor' => $item->lineTotalMinor, 'image' => $item->imageUrl ?: ($cart->store->themeSettings['storefront_tools']['placeholder_url'] ?? null), 'url' => $base.'/products/'.rawurlencode($item->productSlug)], array_slice($cart->items, 0, 20));
        return $this->json(['items' => $items, 'count' => $cart->itemCount(), 'totalMinor' => $cart->payableItemsMinor(), 'currency' => $cart->currency, 'more' => max(0, count($cart->items) - 20),'discountMinor'=>$cart->discount?->amountMinor ?? 0,'couponError'=>$cart->couponError,'checkoutAvailable'=>$cart->couponError===null,'deliveryProgress'=>$cart->deliveryProgress()]);
    }

    #[Route('/s/{storeSlug}/cart/coupon',name:'storefront_cart_coupon',methods:['POST'])]
    #[Route('/cart/coupon',name:'host_storefront_cart_coupon',host:'{storeSlug}.shopsbox.ru',methods:['POST'])]
    #[Route('/cart/coupon',name:'local_host_storefront_cart_coupon',host:'{storeSlug}.shopsbox.local',methods:['POST'])]
    public function coupon(Request $request,string $storeSlug): Response
    {
        $this->requireValidToken($request,'cart_coupon');
        if($request->request->getString('action')==='remove') {
            $request->getSession()->remove('shopsbox_coupon_'.strtolower($storeSlug));
            $this->checkoutSession->rotate($request->getSession(),$storeSlug);
            return new RedirectResponse($this->cartPath($request,$storeSlug));
        }
        try {
            $code=\App\Commerce\Promotions\CouponRule::code($request->request->getString('coupon'));
            $cart=$this->buildCart->execute($storeSlug,$this->lineInputs($request,$storeSlug),$code);
            if($cart===null) return $this->privateResponse('Магазин недоступен.',404);
            if($cart->couponError!==null || $cart->discount===null) throw new \DomainException($cart->couponError ?? 'Промокод недоступен.');
            $request->getSession()->set('shopsbox_coupon_'.strtolower($storeSlug),$code);
            $this->checkoutSession->rotate($request->getSession(),$storeSlug);
        } catch(\DomainException $error) {
            $request->getSession()->getFlashBag()->add('coupon_error',$error->getMessage());
            $request->getSession()->getFlashBag()->add('coupon_value',mb_substr($request->request->getString('coupon'),0,40));
        }
        return new RedirectResponse($this->cartPath($request,$storeSlug));
    }

    #[Route('/s/{storeSlug}/quick-order', name: 'storefront_quick_order', methods: ['POST'])]
    #[Route('/quick-order', name: 'host_storefront_quick_order', host: '{storeSlug}.shopsbox.ru', methods: ['POST'])]
    #[Route('/quick-order', name: 'local_host_storefront_quick_order', host: '{storeSlug}.shopsbox.local', methods: ['POST'])]
    public function quickOrder(Request $request, string $storeSlug): Response
    {
        $this->requireValidToken($request, 'cart_add');
        $product = $request->request->getString('product_id');
        $variant = $request->request->getString('variant_id') ?: null;
        $quantity = $request->request->getInt('quantity');
        if (!Uuid::isValid($product) || ($variant !== null && !Uuid::isValid($variant)) || $quantity < 1 || $quantity > 99) return $this->json(['error' => 'Выберите товар, вариант и количество.'], 422);
        $lines = [new CartLineInput($product, $variant, $quantity)];
        $cart = $this->buildCart->execute($storeSlug, $lines);
        if ($cart === null || count($cart->items) !== 1) return $this->json(['error' => 'Товар или вариант недоступен.'], 422);
        if ($cart->items[0]->availableQuantity !== null && $cart->items[0]->availableQuantity < $quantity) return $this->json(['error' => 'Недостаточно товара в наличии.'], 409);
        $buyer = $this->buyers?->current($request, $cart->store->id);
        $policy = $this->buyers?->settings($cart->store->id);
        if ($policy && !$policy['guest_allowed'] && $buyer === null) return $this->json(['error' => 'Для заказа нужно войти в кабинет покупателя.', 'loginUrl' => substr($this->cartPath($request, $storeSlug), 0, -5).'/account'], 403);
        // A quick draft shares checkout validation, but never replaces the ordinary cart.
        return $this->quickForm($request,$storeSlug,$cart,['product'=>$product,'variant'=>$variant,'quantity'=>$quantity],$buyer);
    }

    #[Route('/s/{storeSlug}/quick-order/coupon',name:'storefront_quick_coupon',methods:['POST'])]
    #[Route('/quick-order/coupon',name:'host_storefront_quick_coupon',host:'{storeSlug}.shopsbox.ru',methods:['POST'])]
    #[Route('/quick-order/coupon',name:'local_host_storefront_quick_coupon',host:'{storeSlug}.shopsbox.local',methods:['POST'])]
    public function quickCoupon(Request $request,string $storeSlug): Response
    {
        $this->requireValidToken($request,'checkout');
        $key=$request->request->getString('checkout_key');
        $draft=$request->getSession()->get($this->sessionKey($storeSlug).'_quick',[])[$key] ?? null;
        if($this->checkoutSession->signature($request->getSession(),'quick:'.$storeSlug,$key)===null || !is_array($draft)) return $this->json(['error'=>'Обновите быстрый заказ перед применением промокода.','refresh'=>true],409);
        $code=trim($request->request->getString('coupon'));
        if($request->request->getString('action')==='remove') $code='';
        elseif($code==='') return $this->json(['error'=>'Введите промокод.','field'=>'coupon'],422);
        $cart=$this->buildCart->execute($storeSlug,[new CartLineInput($draft['product'],$draft['variant'],$draft['quantity'])],$code);
        if($cart===null || count($cart->items)!==1) return $this->json(['error'=>'Товар или вариант недоступен.','refresh'=>true],422);
        if($cart->couponError!==null) return $this->json(['error'=>$cart->couponError,'field'=>'coupon'],422);
        if($cart->items[0]->availableQuantity!==null && $cart->items[0]->availableQuantity<$draft['quantity']) return $this->json(['error'=>'Недостаточно товара в наличии.'],409);
        $buyer=$this->buyers?->current($request,$cart->store->id);
        $policy=$this->buyers?->settings($cart->store->id);
        if($policy && !$policy['guest_allowed'] && $buyer===null) return $this->json(['error'=>'Для заказа нужно войти в кабинет покупателя.'],403);
        return $this->quickForm($request,$storeSlug,$cart,$draft,$buyer);
    }

    private function quickForm(Request $request,string $storeSlug,CartView $cart,array $draft,?array $buyer): Response
    {
        $key = $this->checkoutSession->issue($request->getSession(), 'quick:'.$storeSlug, $cart->signature(),$cart->couponCode,$cart->baseSignature());
        $drafts = $request->getSession()->get($this->sessionKey($storeSlug).'_quick', []);
        $drafts[$key] = $draft;
        $request->getSession()->set($this->sessionKey($storeSlug).'_quick', array_slice($drafts, -20, null, true));
        $base=substr($this->cartPath($request,$storeSlug),0,-5).'/quick-order';
        return $this->json(['html' => $this->twig->render('storefront/_quick_order_form.html.twig', ['cart' => $cart, 'checkoutKey' => $key, 'buyer' => $buyer, 'options' => $cart->deliverySettings->options($cart->totalMinor), 'action' => $base.'/checkout','couponAction'=>$base.'/coupon'])]);
    }

    #[Route('/s/{storeSlug}/quick-order/checkout', name: 'storefront_quick_checkout', methods: ['POST'])]
    #[Route('/quick-order/checkout', name: 'host_storefront_quick_checkout', host: '{storeSlug}.shopsbox.ru', methods: ['POST'])]
    #[Route('/quick-order/checkout', name: 'local_host_storefront_quick_checkout', host: '{storeSlug}.shopsbox.local', methods: ['POST'])]
    public function quickCheckout(Request $request, string $storeSlug): Response
    {
        $this->requireValidToken($request, 'checkout');
        $key = $request->request->getString('checkout_key');
        $signature = $this->checkoutSession->signature($request->getSession(), 'quick:'.$storeSlug, $key);
        $draft = $request->getSession()->get($this->sessionKey($storeSlug).'_quick', [])[$key] ?? null;
        if ($signature === null || !is_array($draft)) return $this->json(['error' => 'Обновите быстрый заказ перед отправкой.', 'refresh' => true], 409);
        $buyerStore = $this->buyers?->store($storeSlug);
        $buyer = $buyerStore ? $this->buyers->current($request, $buyerStore['id']) : null;
        if ($buyerStore && !$this->buyers->settings($buyerStore['id'])['guest_allowed'] && $buyer === null) return $this->json(['error' => 'Для заказа нужно войти в кабинет покупателя.'], 403);
        try {
            $code=$this->checkoutSession->coupon($request->getSession(),'quick:'.$storeSlug,$key);
            if($request->request->has('coupon') && strtoupper(trim($request->request->getString('coupon')))!==$code) throw new InvalidCheckout('coupon','Примените промокод или очистите поле перед отправкой заказа.');
            $order = $this->checkout->execute(new CheckoutInput($storeSlug, [new CartLineInput($draft['product'], $draft['variant'], $draft['quantity'])], $request->request->getString('customer_name'), $buyer['email'] ?? $request->request->getString('customer_email'), $request->request->getString('customer_phone'), $request->request->getString('comment'), $key, $signature, $request->request->getString('delivery_method'), $request->request->getString('delivery_address'),'','',$code));
        } catch (InvalidCheckout $exception) {
            return $this->json(['error' => $exception->getMessage(), 'field' => $exception->field, 'refresh' => in_array($exception->field, ['cart', 'checkout'], true)], 422);
        }
        if ($buyer !== null && $buyerStore !== null) $this->buyers->linkOrder($buyerStore['id'], $buyer['id'], $order->id);
        $this->checkoutSession->remember($request->getSession(), $storeSlug, $order->id, $key);
        $this->checkoutSession->remember($request->getSession(), 'quick:'.$storeSlug, $order->id, $key);
        return $this->json(['accepted' => true, 'url' => $this->confirmationPath($request, $storeSlug, $order->id)]);
    }

    private function json(array $data, int $status = 200): JsonResponse
    {
        return new JsonResponse($data, $status, ['Cache-Control' => 'private, no-store, max-age=0', 'Vary' => 'Cookie', 'X-Robots-Tag' => 'noindex, nofollow']);
    }

    #[Route('/s/{storeSlug}/cart/add', name: 'storefront_cart_add', methods: ['POST'])]
    #[Route('/cart/add', name: 'host_storefront_cart_add', host: '{storeSlug}.shopsbox.ru', methods: ['POST'])]
    #[Route('/cart/add', name: 'local_host_storefront_cart_add', host: '{storeSlug}.shopsbox.local', methods: ['POST'])]
    public function add(Request $request, string $storeSlug): Response
    {
        $this->requireValidToken($request, 'cart_add');
        $productId = trim((string) $request->request->get('product_id'));
        $variantId = trim((string) $request->request->get('variant_id')) ?: null;
        if (!Uuid::isValid($productId) || ($variantId !== null && !Uuid::isValid($variantId))) {
            return new Response('Некорректный товар или вариант.', Response::HTTP_BAD_REQUEST);
        }
        $quantity = max(1, min(99, $request->request->getInt('quantity', 1)));
        $json = str_contains($request->headers->get('Accept', ''), 'application/json');
        $requestId = $request->request->getString('request_id');
        $fingerprint = hash('sha256', json_encode([$productId, $variantId, $quantity], JSON_THROW_ON_ERROR));
        $receiptKey = $this->sessionKey($storeSlug).'_add_receipts';
        $receipts = $request->getSession()->get($receiptKey, []);
        if ($json) {
            if (!Uuid::isValid($requestId) || $request->request->getInt('quantity', 0) < 1 || $request->request->getInt('quantity') > 99) return new JsonResponse(['error' => 'Проверьте количество товара.'], 422, ['Cache-Control' => 'private, no-store']);
            if (isset($receipts[$requestId])) return new JsonResponse($receipts[$requestId]['fingerprint'] === $fingerprint ? $receipts[$requestId]['result'] : ['error' => 'Повторный запрос содержит другие данные.'], $receipts[$requestId]['fingerprint'] === $fingerprint ? 200 : 409, ['Cache-Control' => 'private, no-store']);
        }
        if ($productId !== '') {
            $lines = $this->sessionLines($request, $storeSlug);
            $key = $productId . ':' . ($variantId ?? 'base');
            if ($json && ($lines[$key]['quantity'] ?? 0) + $quantity > 99) return new JsonResponse(['error' => 'В корзине можно оставить до 99 единиц одной позиции.'], 409, ['Cache-Control' => 'private, no-store']);
            $lines[$key] = [
                'product_id' => $productId,
                'variant_id' => $variantId,
                'quantity' => min(99, ($lines[$key]['quantity'] ?? 0) + $quantity),
            ];
            if ($json) {
                $candidate = $this->buildCart->execute($storeSlug, array_map(static fn (array $line): CartLineInput => new CartLineInput($line['product_id'], $line['variant_id'], $line['quantity']), array_values($lines)));
                $item = null;
                foreach ($candidate?->items ?? [] as $row) if ($row->productId === $productId && $row->variantId === $variantId) $item = $row;
                if ($item === null) return new JsonResponse(['error' => 'Товар или вариант недоступен.'], 422, ['Cache-Control' => 'private, no-store']);
                if ($item->availableQuantity !== null && $item->availableQuantity < $lines[$key]['quantity']) return new JsonResponse(['error' => 'Недостаточно товара в наличии.'], 409, ['Cache-Control' => 'private, no-store']);
            }
            $request->getSession()->set($this->sessionKey($storeSlug), $lines);
        }

        if ($json) {
            $result = ['accepted' => true, 'productId' => $productId, 'variantId' => $variantId, 'quantity' => $quantity, 'cartUrl' => $this->cartPath($request, $storeSlug)];
            $receipts[$requestId] = ['fingerprint' => $fingerprint, 'result' => $result];
            $request->getSession()->set($receiptKey, array_slice($receipts, -20, null, true));
            return new JsonResponse($result, 200, ['Cache-Control' => 'private, no-store']);
        }

        return new RedirectResponse($this->cartPath($request, $storeSlug));
    }

    #[Route('/s/{storeSlug}/cart/update', name: 'storefront_cart_update', methods: ['POST'])]
    #[Route('/cart/update', name: 'host_storefront_cart_update', host: '{storeSlug}.shopsbox.ru', methods: ['POST'])]
    #[Route('/cart/update', name: 'local_host_storefront_cart_update', host: '{storeSlug}.shopsbox.local', methods: ['POST'])]
    public function update(Request $request, string $storeSlug): Response
    {
        $this->requireValidToken($request, 'cart_update');
        $quantities = $request->request->all('quantity');
        $lines = $this->sessionLines($request, $storeSlug);
        foreach ($lines as $key => $line) {
            $quantity = max(0, min(99, (int) ($quantities[$key] ?? $line['quantity'])));
            if ($quantity === 0) {
                unset($lines[$key]);
            } else {
                $lines[$key]['quantity'] = $quantity;
            }
        }
        $request->getSession()->set($this->sessionKey($storeSlug), $lines);

        return new RedirectResponse($this->cartPath($request, $storeSlug));
    }

    #[Route('/s/{storeSlug}/cart/shipping', name: 'storefront_cart_shipping', methods: ['POST'])]
    #[Route('/cart/shipping', name: 'host_storefront_cart_shipping', host: '{storeSlug}.shopsbox.ru', methods: ['POST'])]
    #[Route('/cart/shipping', name: 'local_host_storefront_cart_shipping', host: '{storeSlug}.shopsbox.local', methods: ['POST'])]
    public function shipping(Request $request, string $storeSlug): Response
    {
        $this->requireValidToken($request, 'cart_shipping');
        $cart = $this->buildCart->execute($storeSlug, $this->lineInputs($request, $storeSlug),$this->couponCode($request,$storeSlug));
        if ($cart === null) {
            return $this->privateResponse('Магазин не найден.', Response::HTTP_NOT_FOUND);
        }
        $values = [];
        foreach (['address', 'city', 'provider', 'point_id', 'target'] as $key) {
            $values[$key] = trim($request->request->getString($key));
        }
        $error = null;
        $points = [];
        try {
            $limitKey = 'shopsbox_shipping_attempt_' . $cart->store->id;
            if ((int) $request->getSession()->get($limitKey, 0) > time() - 3) {
                throw new InvalidArgumentException('Повторите запрос через несколько секунд.');
            }
            $request->getSession()->set($limitKey, time());
            if ($request->request->getString('action') === 'points') {
                $values['target'] = 'point';
                $points = $this->shipping->points($cart, $values['city'], $values['provider']);
                if ($points === []) {
                    $error = 'Пункты выдачи не найдены. Выберите другую службу или доставку до двери.';
                }
            } elseif ($request->request->getString('action') === 'calculate') {
                $request->getSession()->set('shopsbox_shipping_offers_' . $storeSlug, []);
                if (!in_array($values['target'], ['door', 'point'], true) || ($values['target'] === 'point' && $values['point_id'] === '')) {
                    throw new InvalidArgumentException('Выберите адресную доставку или конкретный пункт выдачи.');
                }
                $result = $this->shipping->calculate($cart, $this->checkoutSession->shippingHash($request->getSession(), $storeSlug), $values['address'], $values['city'], $values['provider'], $values['target'] === 'point' ? $values['point_id'] : '');
                $request->getSession()->set('shopsbox_shipping_offers_' . $storeSlug, array_column($result['offers'], 'id'));
                if ($result['offers'] === []) {
                    $error = 'Нет доступных тарифов с полной стоимостью. Выберите другой адрес, пункт или способ получения.';
                } elseif ($result['partial']) {
                    $request->getSession()->getFlashBag()->add('shipping_notice', 'Часть служб не ответила. Показаны только полученные тарифы с полной стоимостью.');
                }
            } else {
                throw new InvalidArgumentException('Неизвестное действие доставки.');
            }
        } catch (ShippingUnavailable|InvalidArgumentException $exception) {
            $error = $exception->getMessage();
        }

        return $this->renderCart($request, $storeSlug, null, [], $values, $points, $error);
    }

    #[Route('/s/{storeSlug}/checkout', name: 'storefront_checkout', methods: ['POST'])]
    #[Route('/checkout', name: 'host_storefront_checkout', host: '{storeSlug}.shopsbox.ru', methods: ['POST'])]
    #[Route('/checkout', name: 'local_host_storefront_checkout', host: '{storeSlug}.shopsbox.local', methods: ['POST'])]
    public function checkout(Request $request, string $storeSlug): Response
    {
        $this->requireValidToken($request, 'checkout');
        $checkoutKey = $request->request->getString('checkout_key');
        $signature = $this->checkoutSession->signature($request->getSession(), $storeSlug, $checkoutKey);
        if ($signature === null) {
            $this->checkoutSession->rotate($request->getSession(), $storeSlug);

            return $this->renderCart($request, $storeSlug, 'Обновите корзину перед оформлением заказа.');
        }
        $customer = [
            'name' => trim((string) $request->request->get('customer_name')),
            'email' => trim((string) $request->request->get('customer_email')),
            'phone' => trim((string) $request->request->get('customer_phone')),
            'comment' => trim((string) $request->request->get('comment')),
            'deliveryMethod' => $request->request->getString('delivery_method'),
            'deliveryAddress' => trim($request->request->getString('delivery_address')),
        ];
        $offerId = '';
        if (str_starts_with($customer['deliveryMethod'], 'apiship:')) {
            $offerId = substr($customer['deliveryMethod'], 8);
            $customer['deliveryMethod'] = 'apiship';
            // The destination is part of the stored offer, never an editable checkout field.
            $customer['deliveryAddress'] = '';
        }
        $customer['shippingOfferId'] = $offerId;

        try {
            $buyerStore = $this->buyers?->store($storeSlug);
            $buyer = $buyerStore ? $this->buyers->current($request,$buyerStore['id']) : null;
            if ($buyerStore && !$this->buyers->settings($buyerStore['id'])['guest_allowed'] && $buyer === null) {
                throw new InvalidCheckout('buyer','Для заказа нужно войти в кабинет покупателя.');
            }
            if ($buyer !== null) $customer['email'] = $buyer['email'];
            $order = $this->checkout->execute(new CheckoutInput(
                $storeSlug,
                $this->lineInputs($request, $storeSlug),
                $customer['name'],
                $customer['email'],
                $customer['phone'],
                $customer['comment'],
                $checkoutKey,
                $signature,
                $customer['deliveryMethod'],
                $customer['deliveryAddress'],
                $offerId,
                $this->checkoutSession->shippingHash($request->getSession(), $storeSlug),
                $this->checkoutSession->coupon($request->getSession(),$storeSlug,$checkoutKey),
            ));
        } catch (InvalidCheckout $exception) {
            if ($exception->field === 'checkout') {
                $this->checkoutSession->rotate($request->getSession(), $storeSlug);
            }

            return $this->renderCart($request, $storeSlug, $exception->getMessage(), $customer);
        }

        $currentCart = $this->buildCart->execute($storeSlug, $this->lineInputs($request, $storeSlug));
        if ($buyer !== null && $buyerStore !== null) $this->buyers->linkOrder($buyerStore['id'],$buyer['id'],$order->id);
        $reviewedBase=$this->checkoutSession->baseSignature($request->getSession(),$storeSlug,$checkoutKey);
        if ($currentCart !== null && $reviewedBase!==null && hash_equals($reviewedBase,$currentCart->baseSignature()) && $this->couponCode($request,$storeSlug)===$this->checkoutSession->coupon($request->getSession(),$storeSlug,$checkoutKey)) {
            $request->getSession()->remove($this->sessionKey($storeSlug));
            $request->getSession()->remove('shopsbox_coupon_'.strtolower($storeSlug));
        }
        $this->checkoutSession->remember($request->getSession(), $storeSlug, $order->id, $checkoutKey);

        return new RedirectResponse($this->confirmationPath($request, $storeSlug, $order->id), Response::HTTP_SEE_OTHER);
    }

    #[Route('/s/{storeSlug}/orders/{orderId}', name: 'storefront_order_confirmation', requirements: ['orderId' => '[0-9a-fA-F-]{36}'], methods: ['GET'])]
    #[Route('/orders/{orderId}', name: 'host_storefront_order_confirmation', host: '{storeSlug}.shopsbox.ru', requirements: ['orderId' => '[0-9a-fA-F-]{36}'], methods: ['GET'])]
    #[Route('/orders/{orderId}', name: 'local_host_storefront_order_confirmation', host: '{storeSlug}.shopsbox.local', requirements: ['orderId' => '[0-9a-fA-F-]{36}'], methods: ['GET'])]
    public function confirmation(Request $request, string $storeSlug, string $orderId): Response
    {
        $key = $this->checkoutSession->receiptKey($request->getSession(), $storeSlug, $orderId);
        $order = $key === null ? null : $this->showConfirmation->execute($storeSlug, $key, $orderId);
        if ($order === null) {
            return $this->privateResponse('Заказ не найден.', Response::HTTP_NOT_FOUND);
        }
        $emptyCart = $this->buildCart->execute($storeSlug, []);
        if ($emptyCart === null) {
            return new Response('Магазин не найден.', Response::HTTP_NOT_FOUND);
        }

        return $this->privateResponse($this->twig->render('storefront/order_confirmation.html.twig', [
            'store' => $emptyCart->store,
            'order' => $order,
        ]));
    }

    /** @param array{name: string, email: string, phone: string, comment: string} $customer */
    private function renderCart(Request $request, string $storeSlug, ?string $error = null, array $customer = [], array $shippingValues = [], array $points = [], ?string $shippingError = null): Response
    {
        $cart = $this->buildCart->execute($storeSlug, $this->lineInputs($request, $storeSlug),$this->couponCode($request,$storeSlug));
        if ($cart === null) {
            return new Response('Магазин не найден.', Response::HTTP_NOT_FOUND);
        }

        $deliveryOptions = $cart->deliverySettings->options($cart->totalMinor);
        $buyer = $this->buyers?->current($request,$cart->store->id);
        if ($buyer !== null) {
            $customer += ['name'=>$buyer['name'],'email'=>$buyer['email'],'phone'=>$buyer['phone'],'deliveryAddress'=>$buyer['address']];
            $customer['email']=$buyer['email'];
        }
        $shipping = $this->shipping->view($cart, $this->checkoutSession->shippingHash($request->getSession(), $storeSlug));
        $visibleIds = $request->getSession()->get('shopsbox_shipping_offers_' . $storeSlug, []);
        foreach ($shipping['offers'] as $offer) {
            if (is_array($visibleIds) && in_array($offer['id'], $visibleIds, true)) {
                $deliveryOptions[] = new DeliveryQuote('apiship:' . $offer['id'], $offer['carrier'] . ' - ' . ($offer['point'] !== null ? 'ПВЗ' : 'Курьер'), $offer['priceMinor'], $offer['address'],
                    $offer['tariffName'] . "\n" . ($offer['point'] !== null ? 'ПВЗ: ' . $offer['point']['name'] . "\n" : '')
                    . ($offer['daysMin'] !== null && $offer['daysMax'] !== null ? $offer['daysMin'] . '-' . $offer['daysMax'] . ' календарных дней. ' : '') . 'Расчет действует 15 минут с момента запроса.');
            }
        }
        $selectedDelivery = $deliveryOptions[0];
        foreach ($deliveryOptions as $option) {
            $requestedMethod = ($customer['deliveryMethod'] ?? '') === 'apiship' ? 'apiship:' . ($customer['shippingOfferId'] ?? '') : ($customer['deliveryMethod'] ?? '');
            if ($option->method === $requestedMethod) {
                $selectedDelivery = $option;
            }
        }

        return $this->privateResponse($this->twig->render('storefront/cart.html.twig', [
            'store' => $cart->store,
            'cart' => $cart,
            'checkoutError' => $error,
            'customer' => $customer,
            'buyer' => $buyer,
            'buyerPolicy' => $this->buyers?->settings($cart->store->id) ?? ['account_enabled'=>false,'guest_allowed'=>true],
            'buyerAccountPath' => preg_replace('~/cart$~','/account',$this->cartPath($request,$storeSlug)),
            'checkoutKey' => $this->checkoutSession->issue($request->getSession(), $storeSlug, $cart->signature(),$cart->couponCode,$cart->baseSignature()),
            'couponPath'=>$this->cartPath($request,$storeSlug).'/coupon',
            'deliveryOptions' => $deliveryOptions,
            'selectedDelivery' => $selectedDelivery,
            'shipping' => $shipping,
            'shippingValues' => $shippingValues + ['address' => '', 'city' => '', 'provider' => '', 'point_id' => '', 'target' => 'door'],
            'shippingPoints' => $points,
            'shippingError' => $shippingError,
            'shippingPath' => $this->cartPath($request, $storeSlug) . '/shipping',
        ]), $error === null ? Response::HTTP_OK : Response::HTTP_UNPROCESSABLE_ENTITY);
    }

    /** @return list<CartLineInput> */
    private function lineInputs(Request $request, string $storeSlug): array
    {
        return array_values(array_map(
            static fn (array $line): CartLineInput => new CartLineInput($line['product_id'], $line['variant_id'], $line['quantity']),
            $this->sessionLines($request, $storeSlug),
        ));
    }

    /** @return array<string, array{product_id: string, variant_id: ?string, quantity: int}> */
    private function sessionLines(Request $request, string $storeSlug): array
    {
        $raw = $request->getSession()->get($this->sessionKey($storeSlug), []);
        if (!is_array($raw)) {
            return [];
        }

        $lines = [];
        foreach ($raw as $key => $line) {
            if (!is_string($key) || !is_array($line) || !is_string($line['product_id'] ?? null)) {
                continue;
            }
            $variantId = $line['variant_id'] ?? null;
            if (!Uuid::isValid($line['product_id']) || (is_string($variantId) && $variantId !== '' && !Uuid::isValid($variantId))) {
                continue;
            }
            $lines[$key] = [
                'product_id' => $line['product_id'],
                'variant_id' => is_string($variantId) && $variantId !== '' ? $variantId : null,
                'quantity' => max(1, min(99, (int) ($line['quantity'] ?? 1))),
            ];
        }

        return $lines;
    }

    private function requireValidToken(Request $request, string $id): void
    {
        if (!$this->csrfTokenManager->isTokenValid(new CsrfToken($id, (string) $request->request->get('_token')))) {
            throw new \Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException('Недействительный защитный токен.');
        }
    }

    private function sessionKey(string $storeSlug): string
    {
        return 'shopsbox_cart_' . strtolower($storeSlug);
    }

    private function couponCode(Request $request,string $storeSlug): string
    {
        $code=$request->getSession()->get('shopsbox_coupon_'.strtolower($storeSlug),'');
        return is_string($code) && strlen($code)<=40 ? $code : '';
    }

    private function cartPath(Request $request, string $storeSlug): string
    {
        return str_starts_with((string) $request->attributes->get('_route'), 'storefront_')
            ? '/s/' . rawurlencode($storeSlug) . '/cart'
            : '/cart';
    }

    private function confirmationPath(Request $request, string $storeSlug, string $orderId): string
    {
        return (str_starts_with((string) $request->attributes->get('_route'), 'storefront_')
            ? '/s/' . rawurlencode($storeSlug)
            : '') . '/orders/' . rawurlencode($orderId);
    }

    private function privateResponse(string $content, int $status = Response::HTTP_OK): Response
    {
        return new Response($content, $status, [
            'Cache-Control' => 'private, no-store, max-age=0',
            'X-Robots-Tag' => 'noindex, nofollow',
            'Referrer-Policy' => 'no-referrer',
        ]);
    }
}
