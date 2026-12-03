<?php

declare(strict_types=1);

namespace App\Tenant\Application\Service;

use App\FileStorage\Application\Contracts\StoreMediaLibraryRepository;
use App\Tenant\Application\Contracts\StoreRepository;
use App\Tenant\Application\Exception\InvalidTenantInput;
use App\Tenant\Application\Exception\StoreSettingsAccessDenied;

final readonly class MerchantPageLayout
{
    public const EMPTY = ['version' => 1, 'sections' => []];
    public function __construct(private StoreMediaLibraryRepository $media, private StoreRepository $stores) {}

    public static function decode(string $json): array
    {
        if (strlen($json) > 131072) throw new \InvalidArgumentException('Макет страницы слишком большой.');
        try { $document = json_decode($json, true, 16, JSON_THROW_ON_ERROR); }
        catch (\JsonException) { throw new \InvalidArgumentException('Некорректный макет страницы.'); }
        if (!is_array($document)) throw new \InvalidArgumentException('Некорректный макет страницы.');
        return $document;
    }

    public function normalize(string $email, string $storeId, array $document): array
    {
        $store = $this->stores->findSettingsByOwnerEmail(strtolower(trim($email)));
        if ($store === null || $store->storeId !== $storeId) throw new StoreSettingsAccessDenied('Страницы магазина недоступны.');
        $images = [];
        foreach ($this->media->listByStore($storeId) as $file) if ($file->mediaType === 'image') $images[$file->id] = $file;
        $blocks = array_column($store->themeSettings['product_blocks'] ?? [['id' => 'featured']], 'id');
        if ($blocks === []) $blocks = ['featured'];
        try { return (new LayoutDocumentNormalizer())->normalize($document, $images, $blocks, true); }
        catch (InvalidTenantInput $error) { throw new \InvalidArgumentException($error->getMessage()); }
    }
}
