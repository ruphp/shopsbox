<?php

declare(strict_types=1);

namespace App\Storefront\Presentation\Http;

use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpKernel\Event\ResponseEvent;

#[AsEventListener]
final class FavoritesResponsePrivacy
{
    public function __invoke(ResponseEvent $event): void
    {
        if ($event->getRequest()->attributes->get('store_favorites_rendered')) {
            $event->getResponse()->headers->set('Cache-Control', 'private, no-store');
            $event->getResponse()->setVary('Cookie', false);
        }
    }
}
