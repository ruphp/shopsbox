<?php

declare(strict_types=1);

namespace App\Sales\Presentation\Http;

use Symfony\Component\HttpFoundation\Session\SessionInterface;

final class CheckoutSession
{
    public function shippingHash(SessionInterface $session, string $slug): string
    {
        $key = 'shopsbox_shipping_binding_' . strtolower($slug);
        $binding = $session->get($key);
        if (!is_string($binding) || !preg_match('/^[a-f0-9]{64}$/D', $binding)) {
            $binding = bin2hex(random_bytes(32));
            $session->set($key, $binding);
        }

        return hash('sha256', $binding);
    }

    public function issue(SessionInterface $session, string $slug, string $signature): string
    {
        $state = $this->state($session, $slug);
        $current = $state['current'] ?? '';
        if (is_string($current) && ($state['issued'][$current] ?? null) === $signature) {
            return $current;
        }
        $key = bin2hex(random_bytes(32));
        $state['issued'][$key] = $signature;
        $state['issued'] = array_slice($state['issued'], -20, null, true);
        $state['current'] = $key;
        $session->set($this->key($slug), $state);

        return $key;
    }

    public function signature(SessionInterface $session, string $slug, string $key): ?string
    {
        $value = $this->state($session, $slug)['issued'][$key] ?? null;

        return is_string($value) ? $value : null;
    }

    public function rotate(SessionInterface $session, string $slug): void
    {
        $state = $this->state($session, $slug);
        unset($state['current']);
        $session->set($this->key($slug), $state);
    }

    public function remember(SessionInterface $session, string $slug, string $orderId, string $key): void
    {
        $state = $this->state($session, $slug);
        $state['receipts'][$orderId] = $key;
        $state['receipts'] = array_slice($state['receipts'], -20, null, true);
        unset($state['current']);
        $session->set($this->key($slug), $state);
    }

    public function receiptKey(SessionInterface $session, string $slug, string $orderId): ?string
    {
        $value = $this->state($session, $slug)['receipts'][$orderId] ?? null;

        return is_string($value) ? $value : null;
    }

    private function state(SessionInterface $session, string $slug): array
    {
        $value = $session->get($this->key($slug), []);

        return is_array($value) ? $value + ['issued' => [], 'receipts' => []] : ['issued' => [], 'receipts' => []];
    }

    private function key(string $slug): string
    {
        return 'shopsbox_checkout_' . strtolower($slug);
    }
}
