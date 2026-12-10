<?php

declare(strict_types=1);

namespace App\FileStorage\Infrastructure\Persistence\Doctrine\Repository;

use App\Catalog\Infrastructure\Persistence\Doctrine\Entity\ProductImage;
use App\FileStorage\Application\Contracts\StoreMediaLibraryRepository;
use App\FileStorage\Application\Dto\StoreMediaFileView;
use App\FileStorage\Infrastructure\Persistence\Doctrine\Entity\MediaFile;
use App\Tenant\Infrastructure\Persistence\Doctrine\Entity\Store;
use Doctrine\ORM\EntityManagerInterface;

final readonly class DoctrineStoreMediaLibraryRepository implements StoreMediaLibraryRepository
{
    public function __construct(private EntityManagerInterface $entityManager) {}

    public function listByStore(string $storeId, ?string $mediaType = null): array
    {
        $files = $this->entityManager->createQueryBuilder()->select('file')->from(MediaFile::class, 'file')
            ->where('IDENTITY(file.store) = :storeId')->andWhere('file.deletedAt IS NULL')
            ->setParameter('storeId', $storeId)->orderBy('file.createdAt', 'DESC')->getQuery()->getResult();
        $views = array_map(fn (MediaFile $file): StoreMediaFileView => $this->map($file), $files);

        return $mediaType === null || $mediaType === '' ? $views : array_values(array_filter(
            $views,
            static fn (StoreMediaFileView $file): bool => $file->mediaType === $mediaType,
        ));
    }

    public function totalSizeByStore(string $storeId): int
    {
        return (int) $this->entityManager->createQueryBuilder()->select('COALESCE(SUM(file.size), 0)')
            ->from(MediaFile::class, 'file')->where('IDENTITY(file.store) = :storeId')->andWhere('file.deletedAt IS NULL')
            ->andWhere('file.key NOT LIKE :sharedKit')->setParameter('sharedKit', 'system-kit/%')
            ->setParameter('storeId', $storeId)->getQuery()->getSingleScalarResult();
    }

    public function countByStore(string $storeId): int
    {
        return (int) $this->entityManager->createQueryBuilder()->select('COUNT(file.id)')
            ->from(MediaFile::class, 'file')->where('IDENTITY(file.store) = :storeId')->andWhere('file.deletedAt IS NULL')
            ->andWhere('file.key NOT LIKE :sharedKit')->setParameter('sharedKit', 'system-kit/%')
            ->setParameter('storeId', $storeId)->getQuery()->getSingleScalarResult();
    }

    public function persist(string $id, string $storeId, string $key, string $publicUrl, string $originalName, string $mimeType, int $size): StoreMediaFileView
    {
        $file = new MediaFile($id, $this->entityManager->getReference(Store::class, $storeId), $key, $publicUrl, $originalName, $mimeType, $size);
        $this->entityManager->persist($file);
        return $this->map($file);
    }

    public function findByStore(string $storeId, string $fileId): ?StoreMediaFileView
    {
        $file = $this->findEntity($storeId, $fileId);
        return $file instanceof MediaFile ? $this->map($file) : null;
    }

    public function deleteIfUnused(string $storeId, string $fileId): ?string
    {
        $file = $this->findEntity($storeId, $fileId);
        if (!$file instanceof MediaFile || str_starts_with($file->key(), 'system-kit/') || $this->usageLabels($file) !== []) {
            return null;
        }
        $file->delete();
        return $file->key();
    }

    private function findEntity(string $storeId, string $fileId): ?MediaFile
    {
        $file = $this->entityManager->createQueryBuilder()->select('file')->from(MediaFile::class, 'file')
            ->where('file.id = :fileId')->andWhere('IDENTITY(file.store) = :storeId')->andWhere('file.deletedAt IS NULL')
            ->setParameter('fileId', $fileId)->setParameter('storeId', $storeId)->getQuery()->getOneOrNullResult();
        return $file instanceof MediaFile ? $file : null;
    }

    private function map(MediaFile $file): StoreMediaFileView
    {
        [$usage, $tree] = $this->usageDetails($file);
        return new StoreMediaFileView(
            $file->id(), $file->key(), $file->publicUrl(), $file->mimeType(),
            str_starts_with($file->mimeType(), 'image/') ? 'image' : (str_starts_with($file->mimeType(), 'video/') ? 'video' : 'document'),
            $file->size(), $usage === [] ? 'Не используется' : implode(', ', $usage), $file->createdAt()->format('Y-m-d H:i'),
            $file->originalName(), count($usage), $usage, $file->folderId(), $tree,
        );
    }

    /** @return list<string> */
    private function usageLabels(MediaFile $file): array
    {
        return $this->usageDetails($file)[0];
    }

    private function usageDetails(MediaFile $file): array
    {
        $products = $this->entityManager->createQueryBuilder()->select('DISTINCT product.id, product.name')
            ->from(ProductImage::class, 'image')->join('image.product', 'product')
            ->where('IDENTITY(image.mediaFile) = :fileId')->andWhere('image.deletedAt IS NULL')
            ->andWhere('IDENTITY(product.store) = :store')
            ->setParameter('store', $file->store()->id())
            ->setParameter('fileId', $file->id())->getQuery()->getArrayResult();
        $usage = [];
        $tree = [];
        foreach ($products as $product) {
            $usage[] = 'Товар: '.$product['name'];
            $tree[$product['id']] = ['label' => 'Товар: '.$product['name'], 'href' => '/owner/products/'.$product['id'], 'children' => []];
        }
        $variants = $this->entityManager->getConnection()->fetchAllAssociative(
            'SELECT v.id, v.name, p.id AS product_id, p.name AS product_name FROM product_variants v JOIN products p ON p.id=v.product_id AND p.store_id=v.store_id AND p.tenant_id=v.tenant_id WHERE p.store_id=:store AND v.gallery_settings @> CAST(:gallery AS jsonb) ORDER BY p.name, v.name',
            ['store' => $file->store()->id(), 'gallery' => json_encode(['media_ids' => [$file->id()]], JSON_THROW_ON_ERROR)],
        );
        foreach ($variants as $variant) {
            $usage[] = 'Товар: '.$variant['product_name'].' / Вариант: '.$variant['name'];
            $tree[$variant['product_id']] ??= ['label' => 'Товар: '.$variant['product_name'], 'href' => '/owner/products/'.$variant['product_id'], 'children' => []];
            $tree[$variant['product_id']]['children'][] = ['label' => 'Вариант: '.$variant['name'], 'href' => '/owner/products/'.$variant['product_id'].'#variants'];
        }
        $productUsageCount = count($usage);
        $references = [
            'image' => ['rows' => [['columns' => [['elements' => [['image_id' => $file->id()]]]]]]],
            'mobileImage' => ['rows' => [['columns' => [['elements' => [['mobile_image_id' => $file->id()]]]]]]],
            'itemImage' => ['rows' => [['columns' => [['elements' => [['items' => [['image_id' => $file->id()]]]]]]]]],
            'background' => ['background_image_id' => $file->id()],
            'mobileBackground' => ['mobile_background_image_id' => $file->id()],
            'columnBackground' => ['rows' => [['columns' => [['background_image_id' => $file->id()]]]]],
        ];
        $pageMatches = $libraryMatches = [];
        $pageParameters = $libraryParameters = ['store' => $file->store()->id()];
        foreach ($references as $name => $reference) {
            $pageMatches[] = '(draft_layout @> CAST(:'.$name.' AS jsonb) OR published_layout @> CAST(:'.$name.' AS jsonb))';
            $libraryMatches[] = 'section @> CAST(:'.$name.' AS jsonb)';
            $pageParameters[$name] = json_encode(['sections' => [$reference]], JSON_THROW_ON_ERROR);
            $libraryParameters[$name] = json_encode($reference, JSON_THROW_ON_ERROR);
        }
        $pageNames = $this->entityManager->getConnection()->fetchFirstColumn(
            'SELECT draft_title FROM store_merchant_pages WHERE store_id=:store AND ('.implode(' OR ', $pageMatches).')', $pageParameters,
        );
        foreach ($pageNames as $name) $usage[] = 'Страница: '.$name;
        $libraryNames = $this->entityManager->getConnection()->fetchFirstColumn('SELECT name FROM store_section_library WHERE store_id=:store AND ('.implode(' OR ', $libraryMatches).')', $libraryParameters);
        foreach ($libraryNames as $name) $usage[] = 'Библиотека секций: '.$name;
        $theme = $file->store()->themeSettings();
        $usage = [...$usage, ...$this->themeUsageLabels($file->id(), $theme)];
        $draft = $theme['appearance_draft'] ?? null;
        if (is_array($draft)) {
            $usage = [...$usage, ...$this->themeUsageLabels($file->id(), $draft, 'Черновик: ')];
        }

        foreach (array_unique(array_slice($usage, $productUsageCount)) as $label) {
            $tree[] = ['label' => $label, 'href' => null, 'children' => []];
        }
        return [array_values(array_unique($usage)), array_values($tree)];
    }

    /**
     * @param array<string, mixed> $theme
     *
     * @return list<string>
     */
    private function themeUsageLabels(string $fileId, array $theme, string $prefix = ''): array
    {
        $usage = [];
        if (($theme['logo_image_id'] ?? null) === $fileId) { $usage[] = $prefix.'Логотип'; }
        if (($theme['storefront_tools']['placeholder_image_id'] ?? null) === $fileId) { $usage[] = $prefix.'Заглушка фотографии'; }
        if (($theme['hero_image_id'] ?? null) === $fileId) { $usage[] = $prefix.'Баннер'; }
        foreach ((array) ($theme['hero_slides'] ?? []) as $index => $slide) {
            if (is_array($slide) && ($slide['image_id'] ?? null) === $fileId) {
                $usage[] = $prefix.'Баннер: слайд '.($index + 1);
            }
            if (is_array($slide) && ($slide['mobile_image_id'] ?? null) === $fileId) {
                $usage[] = $prefix.'Мобильный баннер: слайд '.($index + 1);
            }
        }
        foreach ((array) ($theme['category_images'] ?? []) as $categorySlug => $categoryImage) {
            if (is_array($categoryImage) && ($categoryImage['image_id'] ?? null) === $fileId) {
                $usage[] = $prefix.'Категория: '.(string) $categorySlug;
            }
        }
        if (($theme['content_image_id'] ?? null) === $fileId) { $usage[] = $prefix.'Текстовый блок'; }
        foreach ((array) ($theme['layout_document']['sections'] ?? []) as $section) {
            if (($section['background_image_id'] ?? '') === $fileId) $usage[] = $prefix.'Фон секции: '.(string) ($section['label'] ?? 'Секция');
            if (($section['mobile_background_image_id'] ?? '') === $fileId) $usage[] = $prefix.'Мобильный фон секции: '.(string) ($section['label'] ?? 'Секция');
            foreach ((array) ($section['rows'] ?? []) as $row) {
                foreach ((array) ($row['columns'] ?? []) as $column) {
                    if (($column['background_image_id'] ?? '') === $fileId) $usage[] = $prefix.'Фон колонки: '.(string) ($section['label'] ?? 'Секция');
                    foreach ((array) ($column['elements'] ?? []) as $element) {
                        if (!is_array($element)) continue;
                        if (is_array($element) && ($element['image_id'] ?? '') === $fileId) {
                            $usage[] = $prefix.'Свободная секция: '.(string) ($section['label'] ?? 'Секция');
                        }
                        if (($element['mobile_image_id'] ?? '') === $fileId) $usage[] = $prefix.'Мобильное изображение: '.(string) ($section['label'] ?? 'Секция');
                        foreach ((array) ($element['items'] ?? []) as $item) {
                            if (is_array($item) && ($item['image_id'] ?? '') === $fileId) {
                                $usage[] = $prefix.'Галерея или сетка: '.(string) ($section['label'] ?? 'Секция');
                                break;
                            }
                        }
                    }
                }
            }
        }
        foreach ((array) ($theme['benefits'] ?? []) as $index => $benefit) {
            if (is_array($benefit) && ($benefit['image_id'] ?? null) === $fileId) {
                $usage[] = $prefix.'Преимущество '.($index + 1);
            }
        }
        foreach ((array) ($theme['reviews'] ?? []) as $index => $review) {
            if (is_array($review) && ($review['avatar_image_id'] ?? null) === $fileId) {
                $usage[] = $prefix.'Отзыв '.($index + 1);
            }
        }

        return $usage;
    }
}
