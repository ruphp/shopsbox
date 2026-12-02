<?php

declare(strict_types=1);

namespace App\Storefront\Presentation\Http;

use Doctrine\DBAL\Connection;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpKernel\Event\ControllerEvent;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

#[AsEventListener]
final readonly class StorefrontHostListener
{
    public function __construct(private Connection $connection)
    {
    }

    public function __invoke(ControllerEvent $event): void
    {
        $attributes = $event->getRequest()->attributes;
        $route = $attributes->getString('_route');
        if (!str_starts_with($route, 'host_storefront_') && !str_starts_with($route, 'local_host_storefront_')) {
            return;
        }

        $subdomain = strtolower($attributes->getString('storeSlug'));
        $slug = $this->connection->fetchOne(
            <<<'SQL'
                SELECT slug FROM stores
                WHERE status = 'active' AND publication_status = 'published'
                  AND (public_subdomain = :subdomain
                       OR (public_subdomain IS NULL AND (domain = :domain OR slug = :subdomain)))
                ORDER BY CASE WHEN public_subdomain = :subdomain THEN 0 WHEN domain = :domain THEN 1 ELSE 2 END, id
                LIMIT 1
                SQL,
            ['subdomain' => $subdomain, 'domain' => $subdomain . '.shopsbox.ru'],
        );
        if (!is_string($slug)) {
            throw new NotFoundHttpException('Магазин не найден.');
        }

        // Keep the requested host for URL generation; cart and catalog still use the store's slug.
        $attributes->set('storefront_host_slug', $subdomain);
        $attributes->set('storeSlug', $slug);
    }
}
