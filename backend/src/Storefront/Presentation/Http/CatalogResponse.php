<?php

declare(strict_types=1);

namespace App\Storefront\Presentation\Http;

use App\Storefront\Application\Dto\StorefrontProductListView;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Twig\Environment;

final readonly class CatalogResponse
{
    public function __construct(private Environment $twig) {}

    public function render(StorefrontProductListView $view, Request $request): Response
    {
        if ($request->headers->get('X-ShopsBox-Catalog') !== '1') return new Response($this->twig->render('storefront/products.html.twig', ['view' => $view]), headers: ['Vary' => 'X-ShopsBox-Catalog']);
        $route = $request->attributes->get('_route', '');
        $prefix = str_starts_with($route, 'local_host_') ? 'local_host_' : (str_starts_with($route, 'host_') ? 'host_' : '');
        $context = ['view' => $view, 'store' => $view->store, 'page_title' => $view->selectedCategory?->name ?? 'Товары', 'storefront_route_slug' => $request->attributes->get('storefront_host_slug', $view->store->slug), 'currency_symbol' => $view->store->currency === 'RUB' ? '₽' : $view->store->currency];
        $context['route_prefix']=$prefix;
        $context['cartIcon']=($view->store->themeSettings['storefront_tools']['icon_set'] ?? 'cart')==='bag' ? '/assets/editor-icons/shopping-bag.svg' : '/assets/editor-icons/shopping-cart.svg';
        foreach (['products', 'product', 'category', 'cart_add'] as $name) $context['storefront_'.$name.'_route'] = $prefix.'storefront_'.$name;
        $template = $this->twig->load('storefront/products.html.twig');
        $plain=static fn(string $block):string=>html_entity_decode(trim($template->renderBlock($block,$context)),ENT_QUOTES|ENT_HTML5,'UTF-8');
        return new JsonResponse([
            'html' => $this->twig->render('storefront/_catalog_component.html.twig', $context),
            'title' => $plain('title'),
            'description' => $plain('meta_description'),
            'canonical' => $plain('canonical_url'),
            'robots'=>$plain('meta_robots'),
            'url'=>$request->getPathInfo().$view->criteria->queryString($view->page),
        ], headers: ['Cache-Control' => 'no-store, private', 'Vary' => 'X-ShopsBox-Catalog', 'X-Robots-Tag' => 'noindex']);
    }
}
