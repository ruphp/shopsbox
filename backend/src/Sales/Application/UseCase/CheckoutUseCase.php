<?php

declare(strict_types=1);

namespace App\Sales\Application\UseCase;

use App\Sales\Application\Contracts\EntityFlusher;
use App\Sales\Application\Contracts\SalesRepository;
use App\Sales\Application\Contracts\UuidGenerator;
use App\Sales\Application\Dto\CheckoutInput;
use App\Sales\Application\Dto\OrderView;
use App\Sales\Application\Exception\InvalidCheckout;
use Symfony\Component\Uid\Uuid;
use InvalidArgumentException;

final readonly class CheckoutUseCase
{
    public function __construct(
        private SalesRepository $salesRepository,
        private EntityFlusher $entityFlusher,
        private UuidGenerator $uuidGenerator,
        private ?CheckoutShippingUseCase $shipping = null,
        private ?\App\Commerce\Promotions\CouponService $coupons = null,
    ) {
    }

    public function execute(CheckoutInput $input): OrderView
    {
        $name = trim($input->customerName);
        $email = strtolower(trim($input->customerEmail));
        $phone = $this->normalizePhone($input->customerPhone);
        $comment = trim((string) $input->comment);

        if (!preg_match('/^[a-f0-9]{64}$/D', $input->checkoutKey) || !preg_match('/^[a-f0-9]{64}$/D', $input->cartSignature)) {
            throw new InvalidCheckout('checkout', 'Обновите корзину перед оформлением заказа.');
        }
        if ($name === '' || mb_strlen($name) > 120) {
            throw new InvalidCheckout('customer_name', 'Укажите имя покупателя, не более 120 символов.');
        }
        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 180) {
            throw new InvalidCheckout('customer_email', 'Укажите корректный email.');
        }
        if (!preg_match('/^\+79\d{9}$/', $phone)) {
            throw new InvalidCheckout('customer_phone', 'Укажите мобильный номер РФ в формате +79XXXXXXXXX.');
        }
        if (mb_strlen($comment) > 2000) {
            throw new InvalidCheckout('comment', 'Комментарий не должен превышать 2000 символов.');
        }
        try { $couponCode=$input->couponCode===''?'':\App\Commerce\Promotions\CouponRule::code($input->couponCode); }
        catch(\DomainException $error) { throw new InvalidCheckout('coupon',$error->getMessage()); }

        $normalized = new CheckoutInput(
            $input->storeSlug, $input->lines, $name, $email, $phone,
            $comment === '' ? null : $comment, $input->checkoutKey, $input->cartSignature,
            trim($input->deliveryMethod), trim($input->deliveryAddress),
            $input->shippingOfferId, $input->shippingSessionHash,$couponCode,
        );
        $existing = $this->salesRepository->findCheckout($input->storeSlug, $input->checkoutKey);
        if ($existing !== null) {
            if (!hash_equals($existing->fingerprint, $normalized->fingerprint())) {
                throw new InvalidCheckout('checkout', 'Эта форма уже использована для другого заказа. Обновите корзину.');
            }

            return $existing->order;
        }

        $cart = $this->salesRepository->buildCart($input->storeSlug, $input->lines);
        if ($cart === null) {
            throw new InvalidCheckout('cart', 'Магазин не найден.');
        }
        if ($cart->items === []) {
            throw new InvalidCheckout('cart', 'Корзина пуста или товары больше недоступны.');
        }
        if($normalized->couponCode!=='') {
            if($this->coupons===null) throw new InvalidCheckout('coupon','Промокоды временно недоступны.');
            $cart=$this->coupons->apply($cart,$normalized->couponCode);
            if($cart->couponError!==null) throw new InvalidCheckout('coupon',$cart->couponError);
        }
        if (!hash_equals($input->cartSignature, $cart->signature())) {
            throw new InvalidCheckout('cart', 'Состав или цена корзины изменились. Проверьте обновленную сумму и оформите заказ снова.');
        }
        try {
            if ($normalized->deliveryMethod === 'apiship') {
                if ($this->shipping === null) {
                    throw new InvalidCheckout('delivery', 'Расчет доставки недоступен.');
                }
                $delivery = $this->shipping->resolve($cart, $normalized->shippingSessionHash, $normalized->shippingOfferId);
            } else {
                $delivery = $cart->deliverySettings->quote($normalized->deliveryMethod, $normalized->deliveryAddress, $cart->totalMinor);
            }
        } catch (InvalidArgumentException $exception) {
            throw new InvalidCheckout('delivery', $exception->getMessage());
        }
        if ($cart->totalMinor > 2147483647 - ($delivery->priceMinor ?? 0)) {
            throw new InvalidCheckout('delivery', 'Сумма заказа превышает допустимый предел. Разделите покупку на несколько заказов.');
        }

        $id = $this->uuidGenerator->generate();
        $order = $this->salesRepository->create(
            $id,
            'SB-' . Uuid::fromString($id)->toBase32(),
            $normalized,
            $cart,
        );
        $this->entityFlusher->flush();

        return $order;
    }

    private function normalizePhone(string $phone): string
    {
        $digits = preg_replace('/\D+/', '', $phone) ?? '';
        if (strlen($digits) === 11 && str_starts_with($digits, '8')) {
            $digits = '7' . substr($digits, 1);
        }

        return $digits === '' ? '' : '+' . $digits;
    }
}
