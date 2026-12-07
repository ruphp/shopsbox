<?php

declare(strict_types=1);

namespace App\Moderation\Presentation\Http\Controller;

use App\Moderation\Application\UseCase\ListModerationQueueUseCase;
use App\Moderation\Application\UseCase\ReviewModerationItemUseCase;
use App\System\Presentation\Http\PlatformRouteGuard;
use App\Tenant\Application\Contracts\StoreRepository;
use RuntimeException;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Twig\Environment;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Uid\Uuid;
use App\Storefront\Infrastructure\Persistence\Doctrine\Repository\DoctrineStorefrontProductRepository;
use App\Storefront\Application\UseCase\ShowStorefrontHomeUseCase;
use App\Storefront\Application\UseCase\ListStorefrontProductsUseCase;
use App\Tenant\Infrastructure\Persistence\Doctrine\Repository\DoctrineMerchantPagesRepository;

#[Route('/moderator')]
final readonly class ModeratorQueueController
{
    public function __construct(
        private Environment $twig,
        private ListModerationQueueUseCase $listQueue,
        private ReviewModerationItemUseCase $reviewItem,
        private StoreRepository $stores,
        private DoctrineStorefrontProductRepository $previewProducts,
        private ShowStorefrontHomeUseCase $previewHome,
        private ListStorefrontProductsUseCase $previewCatalog,
        private DoctrineMerchantPagesRepository $pages,
    ) {
    }

    #[Route('', name: 'moderator_queue', methods: ['GET'])]
    public function queue(Request $request): Response
    {
        return $this->privateResponse($this->twig->render('moderation/queue.html.twig', [
            'queue' => $this->listQueue->execute(),
            'error' => $request->query->get('error'),
            'hasOwnerStore' => $this->stores->findSettingsByOwnerEmail(
                (string) $request->getSession()->get('shopsbox_auth_email', ''),
            ) !== null,
        ]));
    }

    #[Route('/stores/{storeId}', name: 'moderator_store_review', methods: ['GET'])]
    public function store(Request $request, string $storeId): Response
    {
        $review = $this->reviewStore($storeId, $request->query->getInt('page', 1));
        return $this->privateResponse($this->twig->render('moderation/store.html.twig', ['store' => $review]));
    }

    #[Route('/stores/{storeSlug}/preview', name: 'moderator_storefront_home', methods: ['GET'])]
    #[Route('/stores/{storeSlug}/preview/products', name: 'moderator_storefront_products', methods: ['GET'])]
    #[Route('/stores/{storeSlug}/preview/products/{productSlug}', name: 'moderator_storefront_product', methods: ['GET'])]
    #[Route('/stores/{storeSlug}/preview/categories/{categorySlug}', name: 'moderator_storefront_category', methods: ['GET'])]
    #[Route('/stores/{storeSlug}/preview/pages/{pageSlug}', name: 'moderator_storefront_page', methods: ['GET'])]
    public function preview(Request $request, string $storeSlug, ?string $productSlug = null, ?string $categorySlug = null, ?string $pageSlug = null): Response
    {
        $review = $this->reviewStore($storeSlug);
        $store = $review->previewStore;
        $extra = [];
        if ($productSlug !== null) {
            $product = $this->previewProducts->findForModerationByStoreAndSlug($store->id, $productSlug);
            if ($product === null) throw new NotFoundHttpException('Товар этого магазина не найден.');
            $view = new \App\Storefront\Application\Dto\StorefrontProductPageView($store, $product);
            $template = 'storefront/product.html.twig';
        } elseif ($pageSlug !== null) {
            $page = $this->pages->publishedForModeration($store->id, $pageSlug);
            if ($page === null) throw new NotFoundHttpException('Страница магазина не найдена.');
            $view = null;
            $extra = ['page' => $page, 'canonicalPath' => $request->getPathInfo()];
            $template = 'storefront/merchant_page.html.twig';
        } elseif ($request->attributes->get('_route') !== 'moderator_storefront_home') {
            try {
                $view = $this->previewCatalog->forStore($store, $categorySlug, \App\Storefront\Presentation\Http\CatalogPageNumber::fromRequest($request));
            } catch (\App\Storefront\Application\Exception\StorefrontCategoryNotFound|\App\Storefront\Application\Exception\StorefrontPageNotFound $exception) {
                throw new NotFoundHttpException($exception->getMessage(), $exception);
            }
            $template = 'storefront/products.html.twig';
        } else {
            $view = $this->previewHome->forStore($store);
            $template = 'storefront/home.html.twig';
        }
        $response = $this->privateResponse($this->twig->render('moderation/preview.html.twig', $extra + [
            'view' => $view, 'store' => $store, 'review' => $review, 'previewTemplate' => $template, 'moderationPreview' => true,
            'moderationPageLinks' => $this->pages->linksForModeration($store->id),
        ]));
        $response->headers->set('Content-Security-Policy', "form-action 'none'; frame-ancestors 'self'; base-uri 'self'");
        return $response;
    }

    private function reviewStore(string $storeId, int $page = 1): \App\Moderation\Application\Dto\ModerationStoreView
    {
        if (!Uuid::isValid($storeId)) throw new NotFoundHttpException('Магазин не найден.');
        return $this->listQueue->store($storeId, $page) ?? throw new NotFoundHttpException('Магазин или страница не найдены.');
    }

    private function privateResponse(string $html): Response
    {
        return new Response($html, 200, ['Cache-Control' => 'private, no-store, max-age=0', 'X-Robots-Tag' => 'noindex, nofollow, noarchive', 'Referrer-Policy' => 'no-referrer']);
    }

    #[Route('/{type}/{id}/review', name: 'moderator_review', methods: ['POST'])]
    public function review(Request $request, string $type, string $id): Response
    {
        try {
            $this->reviewItem->execute(
                $type,
                $id,
                (string) $request->request->get('decision', ''),
                (string) $request->request->get('reason', ''),
                $request->attributes->getString(PlatformRouteGuard::ACTOR_ID),
            );
        } catch (RuntimeException $exception) {
            return new RedirectResponse('/moderator?error=' . rawurlencode($exception->getMessage()));
        }

        return new RedirectResponse('/moderator');
    }
}
