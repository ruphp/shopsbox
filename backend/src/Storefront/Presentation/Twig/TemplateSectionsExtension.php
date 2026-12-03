<?php

declare(strict_types=1);

namespace App\Storefront\Presentation\Twig;

use App\Storefront\Application\Dto\StorefrontStoreView;
use App\Storefront\Application\UseCase\ShowStorefrontHomeUseCase;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

final class TemplateSectionsExtension extends AbstractExtension
{
    public function __construct(private readonly ShowStorefrontHomeUseCase $home) {}
    public function getFunctions(): array { return [new TwigFunction('template_sections', $this->sections(...)), new TwigFunction('template_product_blocks', $this->blocks(...))]; }

    public function sections(StorefrontStoreView $store, string $surface, int $page = 1): array
    {
        $enabled = $store->themeSettings['sections'] ?? [];
        $result = [];
        foreach ($store->themeSettings['layout_document']['sections'] ?? [] as $section) {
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
