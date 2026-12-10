<?php

declare(strict_types=1);

use App\Tenant\Application\Service\StoreChromeNormalizer;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use Twig\Environment;
use Twig\Loader\FilesystemLoader;
use Twig\TwigFunction;

require_once dirname(__DIR__, 2).'/vendor/autoload.php';

// Render the real partial without a database, owner session, or merchant writes.
function storeChromeLayoutFixture(string $prefix = '', array $headerOverrides = [], bool $preview = false, bool $buyerEnabled = true, bool $favoritesEnabled = true): array
{
    $twig = new Environment(new FilesystemLoader(dirname(__DIR__, 2).'/templates'), ['strict_variables' => true]);
    $route = static function (string $name, array $parameters = []) use ($prefix): string {
        $base = $prefix === 'host_' ? '' : '/s/'.($parameters['storeSlug'] ?? 'fixture');
        return $base.match (true) {
            str_ends_with($name, 'storefront_home') => '/',
            str_ends_with($name, 'storefront_products') => '/products',
            str_ends_with($name, 'storefront_buyer_account') => '/account',
            str_ends_with($name, 'storefront_cart_summary') => '/cart/summary',
            str_ends_with($name, 'storefront_favorites') => '/favorites',
            default => '/cart',
        };
    };
    $twig->addFunction(new TwigFunction('path', $route));
    $twig->addFunction(new TwigFunction('csrf_token', static fn () => 'fixture-token'));
    $twig->addFunction(new TwigFunction('template_sections', static fn () => []));
    $twig->addFunction(new TwigFunction('template_product_blocks', static fn () => []));
    $twig->addFunction(new TwigFunction('store_contrast_text', static fn () => '#ffffff'));
    $twig->addFunction(new TwigFunction('buyer_header', static fn () => ['enabled' => $buyerEnabled, 'signedIn' => true, 'name' => 'Buyer with a long name']));
    $twig->addFunction(new TwigFunction('store_navigation_links', static fn ($id, $slug, $routePrefix, $links) => array_map(static fn ($link) => ['href' => $routePrefix === 'host_' ? '/categories/'.$link['target'] : '/s/'.$slug.'/categories/'.$link['target'], 'label' => $link['label'], 'new_tab' => false], $links)));
    $session = new Session(new MockArraySessionStorage());
    $session->set('shopsbox_cart_fixture', [['quantity' => 3]]);
    $request = Request::create('/?q=Flowers');
    $store = ['id' => 'fixture-id', 'slug' => 'fixture', 'name' => 'Merchant brand with a longer name', 'contactPhone' => '+7 (999) 123-45-67', 'contactEmail' => 'merchant-with-long-email@example.test', 'themeSettings' => ['commerce_templates' => ['catalog' => ['favorites_enabled' => $favoritesEnabled]]]];
    $output = [];
    foreach (['inline', 'stacked', 'centered', 'search', 'drawer'] as $layout) {
        $header = array_replace(StoreChromeNormalizer::HEADER, ['layout' => $layout, 'tagline' => 'Merchant tagline', 'show_phone' => true, 'show_email' => true, 'links' => [['label' => 'Category one', 'target' => 'one'], ['label' => 'Category two with a long name', 'target' => 'two']]], $headerOverrides);
        $output[$layout] = $twig->render('storefront/_chrome_header.html.twig', ['store' => $store, 'storefront_theme' => ['chrome' => ['header' => $header]], 'readOnlyPreview' => $preview, 'storefront_logo' => '/assets/brand/shopsbox-logo-header.png', 'show_store_name_with_logo' => true, 'storefront_home_route' => $prefix.'storefront_home', 'storefront_products_route' => $prefix.'storefront_products', 'storefront_cart_route' => $prefix.'storefront_cart', 'storefront_route_slug' => 'fixture', 'route_prefix' => $prefix, 'cartIcon' => '/assets/editor-icons/shopping-cart.svg', 'app' => ['request' => $request, 'session' => $session], 'view' => ['criteria' => ['search' => 'Flowers']]]);
    }
    $output['admin'] = $twig->render('tenant/_appearance_chrome_fields.html.twig', ['part' => 'header', 'group' => 'layout', 'theme' => ['chrome' => ['header' => StoreChromeNormalizer::HEADER]]]);
    $output['admin_all'] = $twig->render('tenant/_appearance_chrome_fields.html.twig', ['part' => 'header', 'group' => 'all', 'categories' => [], 'navigationPages' => [], 'settings' => ['name' => $store['name'], 'contactPhone' => $store['contactPhone']], 'theme' => ['chrome' => ['header' => array_replace(StoreChromeNormalizer::HEADER, $headerOverrides)]]]);
    return $output;
}

if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    echo json_encode(storeChromeLayoutFixture(), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
}
