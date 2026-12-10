<?php

declare(strict_types=1);

namespace App\System\Presentation\Http\Controller;

use App\Storefront\Application\TemplateDemoFactory;
use App\Storefront\Application\Dto\StorefrontProductListView;
use App\Storefront\Application\Dto\StorefrontProductPageView;
use App\Storefront\Application\Dto\CatalogCriteria;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Twig\Environment;

final readonly class TemplateGalleryController
{
    public function __construct(private Environment $twig, private TemplateDemoFactory $demos) {}

    #[Route('/templates', name: 'site_templates', methods: ['GET'])]
    public function gallery(): Response
    {
        return new Response($this->twig->render('site/templates.html.twig', ['templates' => $this->demos->catalog()]));
    }

    #[Route('/templates/use/{storeSlug}', name: 'site_template_use', methods: ['GET'])]
    public function useTemplate(string $storeSlug, Request $request): Response
    {
        try { $selection = $this->demos->selection($storeSlug); } catch (\InvalidArgumentException) { throw new NotFoundHttpException(); }
        $target = '/owner/store/appearance?'.http_build_query(['kit' => $selection['theme'], 'kit_style' => $selection['style']]);
        if ($request->getSession()->get('shopsbox_auth_email')) return new RedirectResponse($target);
        $request->getSession()->set('shopsbox_template_choice', ['slug' => $storeSlug, 'time' => time()]);
        return new RedirectResponse('/register');
    }

    #[Route('/templates/demo/{storeSlug}', name: 'template_demo_storefront_home', methods: ['GET'])]
    #[Route('/templates/demo/{storeSlug}/products', name: 'template_demo_storefront_products', methods: ['GET'])]
    #[Route('/templates/demo/{storeSlug}/categories/{categorySlug}', name: 'template_demo_storefront_category', methods: ['GET'])]
    #[Route('/templates/demo/{storeSlug}/products/{productSlug}', name: 'template_demo_storefront_product', methods: ['GET'])]
    #[Route('/templates/demo/{storeSlug}/pages/{pageSlug}', name: 'template_demo_storefront_page', methods: ['GET'])]
    public function demo(string $storeSlug, Request $request, ?string $productSlug = null, ?string $categorySlug = null, ?string $pageSlug = null): Response
    {
        try { $home = $this->demos->home($storeSlug); } catch (\InvalidArgumentException) { throw new NotFoundHttpException(); }
        $selection = $this->demos->selection($storeSlug);
        $pages = \App\Tenant\Application\Service\StorefrontKitCatalog::pages($selection['theme']);
        $context = ['templateDemo' => true, 'appearanceCanvas' => true, 'moderationPageLinks' => $pages, 'demoSelection' => $selection];
        if ($pageSlug !== null) {
            $matches = array_values(array_filter($pages, static fn(array $page):bool=>$page['slug']===$pageSlug));
            if (!$matches) throw new NotFoundHttpException();
            return new Response($this->twig->render('storefront/merchant_page.html.twig', $context + ['store'=>$home->store,'page'=>$matches[0],'canonicalPath'=>'/templates/demo/'.$storeSlug.'/pages/'.$pageSlug]), headers:['X-Robots-Tag'=>'noindex, nofollow','Cache-Control'=>'no-store, private']);
        }
        $view = $home;
        $template = 'home';
        if ($productSlug !== null) {
            $matches = array_values(array_filter($home->featuredProducts, static fn($product): bool => $product->slug === $productSlug));
            if ($matches === []) throw new NotFoundHttpException();
            $view = new StorefrontProductPageView($home->store, $matches[0], array_slice(array_values(array_filter($home->featuredProducts, static fn($product): bool => $product->slug !== $productSlug)), 0, 3));
            $template = 'product';
        } elseif ($categorySlug !== null || $request->attributes->get('_route') === 'template_demo_storefront_products') {
            $category = null;
            if ($categorySlug !== null) {
                foreach ($home->categories as $candidate) if ($candidate->slug === $categorySlug) $category = $candidate;
                if ($category === null) throw new NotFoundHttpException();
            }
            $products = $category ? array_values(array_filter($home->featuredProducts, static fn($product): bool => $product->category?->slug === $categorySlug)) : $home->featuredProducts;
            try { $criteria = CatalogCriteria::fromArray($request->query->all()); } catch (\InvalidArgumentException $exception) { throw new BadRequestHttpException($exception->getMessage()); }
            $products = array_values(array_filter($products, static function ($product) use ($criteria): bool {
                if ($criteria->search !== '' && !str_contains(mb_strtolower($product->name.' '.$product->description.' '.implode(' ', array_column($product->variants, 'sku'))), mb_strtolower($criteria->search))) return false;
                $prices = $product->variants ? array_map(static fn($variant): int => (int) round($variant->finalPrice($product->price) * 100), $product->variants) : [(int) round((float) $product->price * 100)];
                foreach ($prices as $price) if (($criteria->minimum === null || $price >= $criteria->minimum) && ($criteria->maximum === null || $price <= $criteria->maximum)) return true;
                return false;
            }));
            if ($criteria->sort !== 'newest') usort($products, static fn($a, $b): int => match ($criteria->sort) {
                'name' => strcmp($a->name, $b->name),
                'price_desc' => $b->priceRange()['min'] <=> $a->priceRange()['min'],
                default => $a->priceRange()['min'] <=> $b->priceRange()['min'],
            });
            $view = new StorefrontProductListView($home->store, $products, $home->categories, $category, total: count($products), criteria: $criteria);
            $template = 'products';
        }
        return new Response($this->twig->render('storefront/'.$template.'.html.twig', $context + ['view' => $view]), headers: ['X-Robots-Tag' => 'noindex, nofollow', 'Cache-Control' => 'no-store, private']);
    }
}
