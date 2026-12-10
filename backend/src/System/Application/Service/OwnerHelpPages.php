<?php

declare(strict_types=1);

namespace App\System\Application\Service;

final readonly class OwnerHelpPages
{
    public const TARGETS = [
        '/owner' => ['overview.heading', 'overview.navigation', 'overview.status', 'overview.launch', 'overview.details', 'overview.products', 'overview.appearance', 'overview.publication', 'overview.work'],
        '/owner/store/settings' => ['settings.heading', 'settings.main', 'settings.contacts', 'settings.seller', 'settings.fulfillment'],
        '/owner/products' => ['products.heading', 'products.create'],
        '/owner/products/new' => ['product.name', 'product.address', 'product.price', 'product.category', 'product.description'],
        '/owner/products/edit' => ['product.name', 'product.address', 'product.price', 'product.category', 'product.description', 'product.gallery', 'product.characteristics', 'product.options', 'product.variants'],
        '/owner/media' => ['media.heading', 'media.filters', 'media.storage'],
        '/owner/store/pages' => ['pages.required-heading', 'pages.create'],
        '/owner/store/appearance' => ['editor.tools', 'editor.history', 'editor.draft-status', 'editor.menu.layout', 'editor.menu.style', 'editor.menu.pages', 'editor.menu.templates', 'editor.menu.menus', 'editor.menu.settings'],
        '/owner/store/publication' => ['publication.status'],
        '/owner/inventory' => ['inventory.heading','inventory.availability','inventory.documents','inventory.warehouses','inventory.reservations'],
        '/owner/buyers' => ['buyer-settings.heading','buyer-settings.account','buyer-settings.guest-orders','buyer-settings.email-login'],
        '/owner/notifications' => ['notifications.heading','notifications.channels','notifications.recipients'],
        '/owner/exchange' => ['import.heading','import.source','import.mapping','jobs.heading','jobs.status','integration.connection','integration.scope','integration.schedule','integration.status'],
    ];

    private const ROUTES = [
        'owner_dashboard' => '/owner',
        'owner_store_settings' => '/owner/store/settings',
        'owner_store_settings_update' => '/owner/store/settings',
        'owner_products' => '/owner/products',
        'owner_product_new' => '/owner/products/new',
        'owner_product_create' => '/owner/products/new',
        'owner_product_edit' => '/owner/products/edit',
        'owner_product_update' => '/owner/products/edit',
        'owner_media_library' => '/owner/media',
        'owner_merchant_pages' => '/owner/store/pages',
        'owner_store_appearance' => '/owner/store/appearance',
        'owner_store_appearance_update' => '/owner/store/appearance',
        'owner_store_publication' => '/owner/store/publication',
        'owner_store_publication_update' => '/owner/store/publication',
        'owner_inventory' => '/owner/inventory',
        'owner_buyers' => '/owner/buyers',
        'owner_notifications' => '/owner/notifications',
        'owner_exchange' => '/owner/exchange',
    ];

    public function __construct(private int $publicKey = 0, private int $introTourId = 0, private bool $accountHistory = false)
    {
    }

    public function enabled(): bool
    {
        return $this->publicKey > 0;
    }

    public function publicKey(): int
    {
        return $this->publicKey;
    }

    public function introTourId(): int
    {
        return max(0, $this->introTourId);
    }

    public function launchTourId(): int
    {
        return 26;
    }

    public function historyEnabled(): bool
    {
        return $this->enabled() && $this->accountHistory;
    }

    public function context(string $route): ?string
    {
        return self::ROUTES[$route] ?? null;
    }

    public function paths(): array
    {
        return array_keys(self::TARGETS);
    }
}
