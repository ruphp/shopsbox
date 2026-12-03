<?php

declare(strict_types=1);

namespace App\Tenant\Application\Service;

use App\Tenant\Application\Dto\StoreSettingsView;
use App\Tenant\Application\Exception\InvalidTenantInput;
use App\FileStorage\Application\Contracts\StoreMediaLibraryRepository;

final readonly class SectionLibraryNormalizer
{
    public function __construct(private StoreMediaLibraryRepository $media) {}
    public static function name(string $value): string
    {
        $value = trim($value);
        if ($value === '' || mb_strlen($value) > 80 || str_contains($value, "\0")) throw new \InvalidArgumentException('Укажите название секции, от 1 до 80 символов.');
        return $value;
    }
    public function normalize(StoreSettingsView $store, array $section): array
    {
        unset($section['surface'], $section['placement'], $section['visibility'], $section['enabled']);
        $images = [];
        foreach ($this->media->listByStore($store->storeId) as $image) if ($image->mediaType === 'image') $images[$image->id] = $image;
        $blocks = []; $themes = [$store->themeSettings];
        if (is_array($store->themeSettings['appearance_draft'] ?? null)) $themes[] = $store->themeSettings['appearance_draft'];
        foreach ($themes as $theme) {
            $items = $theme['product_blocks'] ?? [];
            if ($items === []) $blocks[] = 'featured';
            foreach ($items as $block) $blocks[] = $block['id'];
        }
        try { return (new LayoutDocumentNormalizer())->normalize(['version' => 1, 'sections' => [$section]], $images, array_values(array_unique($blocks)))['sections'][0]; }
        catch (InvalidTenantInput $error) { throw new \InvalidArgumentException($error->getMessage()); }
    }
}
