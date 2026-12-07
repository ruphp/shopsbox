<?php

declare(strict_types=1);

namespace App\Storefront\Presentation\Http\Controller;

use App\Storefront\Application\Contracts\StorefrontStoreRepository;
use App\Tenant\Application\Contracts\MerchantPagesRepository;
use App\Tenant\Domain\MerchantPageDraft;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Twig\Environment;

final readonly class StorefrontMerchantPagesController
{
    public function __construct(private StorefrontStoreRepository $stores, private MerchantPagesRepository $pages, private Environment $twig, private \App\Storefront\Application\Service\MerchantPageProductBlocks $products)
    {
    }

    #[Route('/s/{storeSlug}/{documentSlug}', name: 'storefront_merchant_page', requirements: ['documentSlug' => 'contacts|delivery|returns|offer|privacy|cookies'], methods: ['GET'])]
    #[Route('/{documentSlug}', name: 'host_storefront_merchant_page', host: '{storeSlug}.shopsbox.ru', requirements: ['documentSlug' => 'contacts|delivery|returns|offer|privacy|cookies'], methods: ['GET'])]
    #[Route('/{documentSlug}', name: 'local_host_storefront_merchant_page', host: '{storeSlug}.shopsbox.local', requirements: ['documentSlug' => 'contacts|delivery|returns|offer|privacy|cookies'], methods: ['GET'])]
    #[Route('/s/{storeSlug}/pages/{documentSlug}', name: 'storefront_custom_page', requirements: ['documentSlug' => '[a-z][a-z0-9-]{0,63}'], methods: ['GET'])]
    #[Route('/pages/{documentSlug}', name: 'host_storefront_custom_page', host: '{storeSlug}.shopsbox.ru', requirements: ['documentSlug' => '[a-z][a-z0-9-]{0,63}'], methods: ['GET'])]
    #[Route('/pages/{documentSlug}', name: 'local_host_storefront_custom_page', host: '{storeSlug}.shopsbox.local', requirements: ['documentSlug' => '[a-z][a-z0-9-]{0,63}'], methods: ['GET'])]
    public function show(Request $request, string $storeSlug, string $documentSlug): Response
    {
        $hostRoute = str_contains($request->attributes->getString('_route'), 'host_storefront_');
        if ($hostRoute) {
            $hostSlug = explode('.', $request->getHost())[0];
            $storeSlug = $this->pages->storeSlugForHost($hostSlug) ?? '';
            $request->attributes->set('storefront_host_slug', $hostSlug);
        }
        $store = $this->stores->findActiveBySlug($storeSlug);
        $page = $store === null ? null : $this->pages->published($store->id, $documentSlug);
        if ($store !== null && $page === null && $documentSlug === 'cookies') {
            $page = ['title' => MerchantPageDraft::OPTIONAL['cookies'], 'body' => MerchantPageDraft::templateBody('cookies'), 'layout' => null];
        }
        if ($store === null || $page === null) throw new NotFoundHttpException('Страница магазина не найдена.');
        $canonicalPath = MerchantPageDraft::publicPath($documentSlug, $store->slug, $hostRoute);
        if ($canonicalPath !== $request->getPathInfo()) return new RedirectResponse($canonicalPath, 301);

        return new Response($this->twig->render('storefront/merchant_page.html.twig', ['store' => $store, 'page' => $page, 'canonicalPath' => $canonicalPath, 'layoutProductBlocks' => $this->products->forStore($store, $page['layout'] ?? null)]), 200, ['X-Robots-Tag' => 'noindex, follow', 'Cache-Control' => 'private, no-cache']);
    }
}
