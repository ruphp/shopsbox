<?php

declare(strict_types=1);

namespace App\Storefront\Presentation\Http\Controller;

use App\Storefront\Application\Exception\StorefrontCategoryNotFound;
use App\Storefront\Application\Exception\StorefrontProductNotFound;
use App\Storefront\Application\Exception\StorefrontStoreNotFound;
use App\Storefront\Application\UseCase\ListStorefrontProductsUseCase;
use App\Storefront\Presentation\Http\ProductViewSessionRecorder;
use App\Storefront\Presentation\Http\CatalogCriteriaInput;
use App\Storefront\Application\UseCase\ShowStorefrontHomeUseCase;
use App\Storefront\Application\UseCase\ShowStorefrontProductUseCase;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Twig\Environment;

#[Route('/s/{storeSlug}')]
final readonly class StorefrontController
{
    public function __construct(
        private Environment $twig,
        private ShowStorefrontHomeUseCase $showHome,
        private ListStorefrontProductsUseCase $listProducts,
        private ShowStorefrontProductUseCase $showProduct,
        private ProductViewSessionRecorder $productViewRecorder,
        private \App\Storefront\Presentation\Http\CatalogResponse $catalogResponse,
        private \App\Tenant\Application\UseCase\ShowStoreSettingsUseCase $ownerSettings,
        private \App\Storefront\Application\Contracts\StorefrontProductRepository $previewProducts,
        private \App\Tenant\Application\Contracts\MerchantPagesRepository $pages,
    ) {
    }

    #[Route('', name: 'storefront_home', methods: ['GET'])]
    public function home(string $storeSlug, Request $request): Response
    {
        try {
            $view = $this->showHome->execute($storeSlug);
        } catch (StorefrontStoreNotFound $exception) {
            if ($redirect = $this->ownerPreviewRedirect($request, $storeSlug)) return $redirect;
            throw new NotFoundHttpException($exception->getMessage(), $exception);
        }

        return new Response($this->twig->render('storefront/home.html.twig', [
            'view' => $view,
        ]));
    }

    #[Route('/preview', name: 'owner_preview_storefront_home', methods: ['GET'])]
    #[Route('/preview/products', name: 'owner_preview_storefront_products', methods: ['GET'])]
    #[Route('/preview/products/{productSlug}', name: 'owner_preview_storefront_product', methods: ['GET'])]
    #[Route('/preview/categories/{categorySlug}', name: 'owner_preview_storefront_category', methods: ['GET'])]
    #[Route('/preview/pages/{pageSlug}', name: 'owner_preview_storefront_page', methods: ['GET'])]
    public function ownerPreview(Request $request, string $storeSlug, ?string $productSlug = null, ?string $categorySlug = null, ?string $pageSlug = null): Response
    {
        $email = $request->getSession()->get('shopsbox_auth_email');
        if (!is_string($email) || $email === '') return new \Symfony\Component\HttpFoundation\RedirectResponse('/auth/login', 302, ['Cache-Control'=>'private, no-store']);
        try { $settings = $this->ownerSettings->execute($email); }
        catch (\App\Tenant\Application\Exception\StoreSettingsAccessDenied) { throw new NotFoundHttpException('Предпросмотр недоступен.'); }
        if ($settings->slug !== $storeSlug) throw new NotFoundHttpException('Предпросмотр недоступен.');
        $store = new \App\Storefront\Application\Dto\StorefrontStoreView($settings->storeId, $settings->tenantId, $settings->name, $settings->slug, $settings->previewDomain(), $settings->themeSettings, $settings->defaultCurrency, $settings->contactEmail, $settings->contactPhone, $settings->contactCity, $settings->contactAddress);
        $links = [];
        foreach ($this->pages->listForOwner($email, $store->id) as $page) if ($page['published_title'] !== null) $links[] = ['slug'=>$page['slug'], 'title'=>$page['published_title']];
        $extra = [];
        if ($productSlug !== null) {
            $product = $this->previewProducts->findActiveByStoreAndSlug($store->id, $productSlug, true);
            if ($product === null) throw new NotFoundHttpException('Товар не найден.');
            $view = new \App\Storefront\Application\Dto\StorefrontProductPageView($store, $product);$template='storefront/product.html.twig';
        } elseif ($pageSlug !== null) {
            $page = $this->pages->findForOwner($email, $store->id, $pageSlug);
            if ($page === null || $page['published_title'] === null) throw new NotFoundHttpException('Страница не найдена.');
            $view = null;$template='storefront/merchant_page.html.twig';
            $extra=['page'=>['title'=>$page['published_title'],'body'=>$page['published_body'],'layout'=>$page['published_layout']], 'canonicalPath'=>$request->getPathInfo()];
        } elseif ($request->attributes->get('_route') !== 'owner_preview_storefront_home') {
            try { $view=$this->listProducts->forStore($store,$categorySlug,\App\Storefront\Presentation\Http\CatalogPageNumber::fromRequest($request),true,CatalogCriteriaInput::fromRequest($request)); }
            catch (StorefrontCategoryNotFound|\App\Storefront\Application\Exception\StorefrontPageNotFound $exception) { throw new NotFoundHttpException($exception->getMessage(),$exception); }
            $template='storefront/products.html.twig';
        } else { $view=$this->showHome->forStore($store,true);$template='storefront/home.html.twig'; }
        return new Response($this->twig->render('tenant/storefront_preview.html.twig',$extra+['view'=>$view,'store'=>$store,'previewTemplate'=>$template,'ownerPreview'=>true,'moderationPageLinks'=>$links]),200,[
            'Cache-Control'=>'private, no-store, max-age=0','X-Robots-Tag'=>'noindex, nofollow, noarchive','Referrer-Policy'=>'no-referrer','Content-Security-Policy'=>"form-action 'none'; frame-ancestors 'self'; base-uri 'self'",
        ]);
    }

    #[Route('/products', name: 'storefront_products', methods: ['GET'])]
    public function products(string $storeSlug, Request $request): Response
    {
        try {
            $view = $this->listProducts->execute($storeSlug, \App\Storefront\Presentation\Http\CatalogPageNumber::fromRequest($request),CatalogCriteriaInput::fromRequest($request));
        } catch (StorefrontStoreNotFound|\App\Storefront\Application\Exception\StorefrontPageNotFound $exception) {
            throw new NotFoundHttpException($exception->getMessage(), $exception);
        }

        return $this->catalogResponse->render($view, $request);
    }

    #[Route('/categories/{categorySlug}', name: 'storefront_category', methods: ['GET'])]
    public function category(string $storeSlug, string $categorySlug, Request $request): Response
    {
        try {
            $view = $this->listProducts->byCategory($storeSlug, $categorySlug, \App\Storefront\Presentation\Http\CatalogPageNumber::fromRequest($request),CatalogCriteriaInput::fromRequest($request));
        } catch (StorefrontStoreNotFound|StorefrontCategoryNotFound|\App\Storefront\Application\Exception\StorefrontPageNotFound $exception) {
            throw new NotFoundHttpException($exception->getMessage(), $exception);
        }

        return $this->catalogResponse->render($view, $request);
    }

    #[Route('/products/{productSlug}', name: 'storefront_product', methods: ['GET'])]
    public function product(string $storeSlug, string $productSlug, Request $request): Response
    {
        try {
            $view = $this->showProduct->execute($storeSlug, $productSlug);
            $this->productViewRecorder->record($request, $view->product->id);
        } catch (StorefrontStoreNotFound $exception) {
            if ($redirect = $this->ownerPreviewRedirect($request, $storeSlug, $productSlug)) return $redirect;
            throw new NotFoundHttpException($exception->getMessage(), $exception);
        } catch (StorefrontProductNotFound $exception) {
            throw new NotFoundHttpException($exception->getMessage(), $exception);
        }

        return new Response($this->twig->render('storefront/product.html.twig', [
            'view' => $view,
        ]));
    }

    private function ownerPreviewRedirect(Request $request, string $storeSlug, ?string $productSlug = null): ?Response
    {
        $email = $request->hasSession() ? $request->getSession()->get('shopsbox_auth_email') : null;
        if (!is_string($email) || $email === '') return null;
        try {
            if ($this->ownerSettings->execute($email)->slug !== $storeSlug) return null;
        } catch (\App\Tenant\Application\Exception\StoreSettingsAccessDenied) { return null; }
        $path = '/s/'.rawurlencode($storeSlug).'/preview'.($productSlug === null ? '' : '/products/'.rawurlencode($productSlug));
        return new \Symfony\Component\HttpFoundation\RedirectResponse($path, 303, ['Cache-Control' => 'private, no-store']);
    }

}
