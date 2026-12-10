<?php

declare(strict_types=1);

namespace App\Tenant\Presentation\Twig;

use App\Catalog\Application\Contracts\CategoryRepository;
use App\Tenant\Application\Contracts\MerchantPagesRepository;
use App\Tenant\Domain\MerchantPageDraft;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

final class StoreNavigationExtension extends AbstractExtension
{
    public function __construct(private readonly CategoryRepository $categories, private readonly MerchantPagesRepository $pages, private readonly UrlGeneratorInterface $router) {}
    public function getFunctions(): array { return [new TwigFunction('store_navigation_links', $this->links(...))]; }
    public function links(string $storeId, string $slug, string $prefix, array $links, array $previewPages = []): array
    {
        if ($links === []) return [];
        $categories = [];
        if (array_filter($links, static fn (array $link): bool => $link['type'] === 'category')) foreach ($this->categories->listByStore($storeId) as $category) $categories[] = $category->slug;
        $privatePreview = in_array($prefix, ['moderator_', 'owner_preview_', 'template_demo_'], true);
        $pages = $privatePreview ? array_column($previewPages, 'slug') : (array_filter($links, static fn (array $link): bool => $link['type'] === 'page') ? array_column($this->pages->publicLinks($storeId), 'slug') : []);
        $result = [];
        foreach ($links as $link) {
            $type = $link['type']; $target = $link['target'];
            if ($type === 'category' && !in_array($target, $categories, true)) continue;
            if ($type === 'page' && !in_array($target, $pages, true)) continue;
            $href = match ($type) {
                'home' => $this->router->generate($prefix.'storefront_home', ['storeSlug' => $slug]),
                'catalog' => $this->router->generate($prefix.'storefront_products', ['storeSlug' => $slug]),
                'category' => $this->router->generate($prefix.'storefront_category', ['storeSlug' => $slug, 'categorySlug' => $target]),
                'page' => $privatePreview ? $this->router->generate($prefix.'storefront_page', ['storeSlug' => $slug, 'pageSlug' => $target]) : MerchantPageDraft::publicPath($target, $slug, $prefix !== ''),
                'url' => $prefix === '' && str_starts_with($target, '/') && !str_starts_with($target, '/s/') ? '/s/'.rawurlencode($slug).$target : $target,
            };
            $result[] = ['label' => $link['label'], 'href' => $href, 'new_tab' => $link['new_tab']];
        }
        return $result;
    }
}
