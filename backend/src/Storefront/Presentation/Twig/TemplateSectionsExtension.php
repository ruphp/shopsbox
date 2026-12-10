<?php

declare(strict_types=1);

namespace App\Storefront\Presentation\Twig;

use App\Storefront\Application\Dto\StorefrontStoreView;
use App\Storefront\Application\Dto\StorefrontProductListView;
use App\Storefront\Application\UseCase\ListStorefrontProductsUseCase;
use App\Storefront\Application\UseCase\ShowStorefrontHomeUseCase;
use App\Tenant\Application\Service\LayoutDocumentNormalizer;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

final class TemplateSectionsExtension extends AbstractExtension
{
    public function __construct(
        private readonly ShowStorefrontHomeUseCase $home,
        private readonly ListStorefrontProductsUseCase $catalog,
    ) {}

    public function getFunctions(): array
    {
        return [
            new TwigFunction('template_sections', $this->sections(...)),
            new TwigFunction('template_product_blocks', $this->blocks(...)),
            new TwigFunction('template_commerce_section', $this->commerceSection(...)),
            new TwigFunction('appearance_commerce_layout', LayoutDocumentNormalizer::withCommerceSections(...)),
            new TwigFunction('template_catalog_view', $this->embeddedCatalog(...)),
        ];
    }

    public function embeddedCatalog(StorefrontStoreView $store, bool $ownerPreview): StorefrontProductListView
    {
        return $this->catalog->forStore($store, ownerPreview: $ownerPreview);
    }

    public function commerceSection(StorefrontStoreView $store, string $surface): array
    {
        $default = LayoutDocumentNormalizer::commerceSection($surface);
        foreach ($store->themeSettings['layout_document']['sections'] ?? [] as $section) {
            if ($section['id'] === $default['id']) return $section;
        }
        return $default;
    }

    public function sections(StorefrontStoreView $store, string $surface, int $page = 1): array
    {
        $enabled = $store->themeSettings['sections'] ?? [];
        $result = [];
        foreach ($store->themeSettings['layout_document']['sections'] ?? [] as $section) {
            if ($section['id'] === 'shopsbox-system-'.$surface) continue;
            if ($surface === 'catalog' && $page > 1 && ($section['visibility'] ?? 'first') === 'first') continue;
            if (($section['surface'] ?? 'home') === $surface && in_array('layout:'.$section['id'], $enabled, true)) $result[$section['id']] = $section;
        }
        $ordered = [];
        foreach ($enabled as $key) if (str_starts_with($key, 'layout:') && isset($result[substr($key, 7)])) $ordered[] = $result[substr($key, 7)];
        return $ordered;
    }

    public function blocks(StorefrontStoreView $store, array $sections): array
    {
        foreach ($sections as $section) foreach ($section['rows'] as $row) foreach ($row['columns'] as $column) foreach ($column['elements'] as $element) {
            if ($element['type'] === 'products') return $this->home->forStore($store)->productBlocksById;
        }
        return [];
    }
}
