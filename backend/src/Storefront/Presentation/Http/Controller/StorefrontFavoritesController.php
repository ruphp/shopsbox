<?php

declare(strict_types=1);

namespace App\Storefront\Presentation\Http\Controller;

use App\Storefront\Application\Contracts\StorefrontProductRepository;
use App\Storefront\Application\Contracts\StorefrontStoreRepository;
use App\Storefront\Application\Service\FavoriteSelection;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Csrf\CsrfToken;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;
use Twig\Environment;

final readonly class StorefrontFavoritesController
{
    public function __construct(
        private StorefrontStoreRepository $stores,
        private StorefrontProductRepository $products,
        private CsrfTokenManagerInterface $csrf,
        private Environment $twig,
        private UrlGeneratorInterface $urls,
    ) {}

    #[Route('/s/{storeSlug}/favorites', name: 'storefront_favorites', methods: ['GET', 'POST'])]
    #[Route('/favorites', name: 'host_storefront_favorites', host: '{storeSlug}.shopsbox.ru', methods: ['GET', 'POST'])]
    #[Route('/favorites', name: 'local_host_storefront_favorites', host: '{storeSlug}.shopsbox.local', methods: ['GET', 'POST'])]
    public function favorites(string $storeSlug, Request $request): Response
    {
        $store = $this->stores->findActiveBySlug($storeSlug);
        if ($store === null || !($store->themeSettings['commerce_templates']['catalog']['favorites_enabled'] ?? false)) throw new NotFoundHttpException();
        $session = $request->getSession();
        $key = 'shopsbox_favorites_'.$store->id;
        $ids = FavoriteSelection::normalize($session->get($key, []));
        // Resolve only the bounded selection, never load the entire catalog.
        $products = $this->products->listActiveByStoreAndIds($store->id, $ids);
        $ids = array_map(static fn ($product): string => $product->id, $products);
        $status = 200;
        $error = null;
        if ($request->isMethod('POST')) {
            $token = $request->request->get('_token');
            if (!is_string($token) || !$this->csrf->isTokenValid(new CsrfToken('favorites_'.$store->id, $token))) throw new AccessDeniedHttpException();
            $id = $request->request->get('product_id');
            $action = $request->request->get('action');
            if (!is_string($id) || FavoriteSelection::normalize([$id]) !== [$id] || !in_array($action, ['add', 'remove'], true)) throw new BadRequestHttpException();
            if ($action === 'add' && $this->products->listActiveByStoreAndIds($store->id, [$id]) === []) throw new NotFoundHttpException();
            try { $ids = FavoriteSelection::change($ids, $id, $action === 'add'); }
            catch (\LengthException $exception) { $status = 422; $error = $exception->getMessage(); }
            $session->set($key, $ids);
        }
        $headers = ['Cache-Control' => 'private, no-store', 'Vary' => 'Cookie', 'X-Robots-Tag' => 'noindex, nofollow'];
        if ($request->headers->get('X-ShopsBox-Favorites') === '1') {
            return new JsonResponse(['ids' => $ids, 'count' => count($ids), 'error' => $error], $status, $headers);
        }
        if ($request->isMethod('POST') && $error === null) {
            return new RedirectResponse($this->urls->generate((string) $request->attributes->get('_route'), ['storeSlug' => $storeSlug]), 303, $headers);
        }
        return new Response($this->twig->render('storefront/favorites.html.twig', ['store' => $store, 'favorites' => $products, 'favoriteError' => $error]), $status, $headers);
    }
}
