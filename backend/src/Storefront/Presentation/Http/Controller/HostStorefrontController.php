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

final readonly class HostStorefrontController
{
    public function __construct(
        private Environment $twig,
        private ShowStorefrontHomeUseCase $showHome,
        private ListStorefrontProductsUseCase $listProducts,
        private ShowStorefrontProductUseCase $showProduct,
        private ProductViewSessionRecorder $productViewRecorder,
        private \App\Storefront\Presentation\Http\CatalogResponse $catalogResponse,
    ) {
    }

    #[Route('/', name: 'host_storefront_home', host: '{storeSlug}.shopsbox.ru', methods: ['GET'])]
    #[Route('/', name: 'local_host_storefront_home', host: '{storeSlug}.shopsbox.local', methods: ['GET'])]
    public function home(string $storeSlug): Response
    {
        try {
            $view = $this->showHome->execute($storeSlug);
        } catch (StorefrontStoreNotFound $exception) {
            throw new NotFoundHttpException($exception->getMessage(), $exception);
        }

        return new Response($this->twig->render('storefront/home.html.twig', [
            'view' => $view,
        ]));
    }

    #[Route('/products', name: 'host_storefront_products', host: '{storeSlug}.shopsbox.ru', methods: ['GET'])]
    #[Route('/products', name: 'local_host_storefront_products', host: '{storeSlug}.shopsbox.local', methods: ['GET'])]
    public function products(string $storeSlug, Request $request): Response
    {
        try {
            $view = $this->listProducts->execute($storeSlug, \App\Storefront\Presentation\Http\CatalogPageNumber::fromRequest($request),CatalogCriteriaInput::fromRequest($request));
        } catch (StorefrontStoreNotFound|\App\Storefront\Application\Exception\StorefrontPageNotFound $exception) {
            throw new NotFoundHttpException($exception->getMessage(), $exception);
        }

        return $this->catalogResponse->render($view, $request);
    }

    #[Route('/categories/{categorySlug}', name: 'host_storefront_category', host: '{storeSlug}.shopsbox.ru', methods: ['GET'])]
    #[Route('/categories/{categorySlug}', name: 'local_host_storefront_category', host: '{storeSlug}.shopsbox.local', methods: ['GET'])]
    public function category(string $storeSlug, string $categorySlug, Request $request): Response
    {
        try {
            $view = $this->listProducts->byCategory($storeSlug, $categorySlug, \App\Storefront\Presentation\Http\CatalogPageNumber::fromRequest($request),CatalogCriteriaInput::fromRequest($request));
        } catch (StorefrontStoreNotFound|StorefrontCategoryNotFound|\App\Storefront\Application\Exception\StorefrontPageNotFound $exception) {
            throw new NotFoundHttpException($exception->getMessage(), $exception);
        }

        return $this->catalogResponse->render($view, $request);
    }

    #[Route('/products/{productSlug}', name: 'host_storefront_product', host: '{storeSlug}.shopsbox.ru', methods: ['GET'])]
    #[Route('/products/{productSlug}', name: 'local_host_storefront_product', host: '{storeSlug}.shopsbox.local', methods: ['GET'])]
    public function product(string $storeSlug, string $productSlug, Request $request): Response
    {
        try {
            $view = $this->showProduct->execute($storeSlug, $productSlug);
            $this->productViewRecorder->record($request, $view->product->id);
        } catch (StorefrontStoreNotFound|StorefrontProductNotFound $exception) {
            throw new NotFoundHttpException($exception->getMessage(), $exception);
        }

        return new Response($this->twig->render('storefront/product.html.twig', [
            'view' => $view,
        ]));
    }

}
