<?php
declare(strict_types=1);
namespace App\Storefront\Presentation\Http;

use App\Storefront\Application\Contracts\StorefrontStoreRepository;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\KernelEvents;

#[AsEventListener(event: KernelEvents::RESPONSE)]
final readonly class StoreIndexingListener
{
    public function __construct(private StorefrontStoreRepository $stores) {}

    public function __invoke(ResponseEvent $event): void
    {
        if (!$event->isMainRequest()) return;
        $request = $event->getRequest();
        $route = $request->attributes->get('_route', '');
        $slug = $request->attributes->get('storeSlug');
        if (!is_string($slug) || !preg_match('/^(?:local_host_|host_)?storefront_/', $route)) return;
        $store = $this->stores->findActiveBySlug($slug);
        if ($store === null) return;
        if (($store->themeSettings['launch_setup']['version'] ?? 0) === 3 && ($store->themeSettings['indexing']['status'] ?? '') !== 'approved') {
            $event->getResponse()->headers->set('X-Robots-Tag', 'noindex, follow');
        }
    }
}
