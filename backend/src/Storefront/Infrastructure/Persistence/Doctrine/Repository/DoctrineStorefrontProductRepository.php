<?php

declare(strict_types=1);

namespace App\Storefront\Infrastructure\Persistence\Doctrine\Repository;

use App\Catalog\Domain\ProductStatus;
use App\Catalog\Domain\ProductPublicationStatus;
use App\Catalog\Infrastructure\Persistence\Doctrine\Entity\Category;
use App\Catalog\Infrastructure\Persistence\Doctrine\Entity\Product;
use App\Catalog\Infrastructure\Persistence\Doctrine\Entity\ProductAttribute;
use App\Catalog\Infrastructure\Persistence\Doctrine\Entity\ProductImage;
use App\Catalog\Infrastructure\Persistence\Doctrine\Entity\ProductOptionGroup;
use App\Catalog\Infrastructure\Persistence\Doctrine\Entity\ProductOptionValue;
use App\Catalog\Infrastructure\Persistence\Doctrine\Entity\ProductVariant;
use App\Catalog\Infrastructure\Persistence\Doctrine\Entity\ProductVariantOptionValue;
use App\Storefront\Application\Contracts\StorefrontProductRepository;
use App\Storefront\Application\Dto\StorefrontCategoryView;
use App\Storefront\Application\Dto\StorefrontProductAttributeView;
use App\Storefront\Application\Dto\StorefrontProductOptionGroupView;
use App\Storefront\Application\Dto\StorefrontProductOptionValueView;
use App\Storefront\Application\Dto\StorefrontProductVariantView;
use App\Storefront\Application\Dto\StorefrontProductView;
use Doctrine\ORM\EntityManagerInterface;

final readonly class DoctrineStorefrontProductRepository implements StorefrontProductRepository
{
    public function __construct(private EntityManagerInterface $entityManager)
    {
    }

    public function listCategoriesByStore(string $storeId): array
    {
        $categories = $this->entityManager->createQueryBuilder()
            ->select('category')
            ->from(Category::class, 'category')
            ->where('IDENTITY(category.store) = :storeId')
            ->setParameter('storeId', $storeId)
            ->orderBy('category.name', 'ASC')
            ->getQuery()
            ->getResult();

        return array_map(fn (Category $category): StorefrontCategoryView => $this->mapCategory($category), $categories);
    }

    public function catalogPage(string $storeId, ?string $categorySlug, int $page, int $perPage): array
    {
        $query = $this->activeProductsQuery($storeId);
        if ($categorySlug !== null) $query->join('product.category', 'category')->andWhere('category.slug = :categorySlug')->setParameter('categorySlug', $categorySlug);
        $count = clone $query;
        $total = (int) $count->select('COUNT(product.id)')->getQuery()->getSingleScalarResult();
        $products = $query->orderBy('product.createdAt', 'DESC')->addOrderBy('product.id', 'DESC')
            ->setFirstResult(($page - 1) * $perPage)->setMaxResults($perPage)->getQuery()->getResult();
        return ['products' => array_map(fn (Product $product): StorefrontProductView => $this->map($product), $products), 'total' => $total];
    }

    public function listActiveByStore(string $storeId): array
    {
        $products = $this->entityManager->createQueryBuilder()
            ->select('product')
            ->from(Product::class, 'product')
            ->where('IDENTITY(product.store) = :storeId')
            ->andWhere('product.status = :status')
            ->andWhere('product.publicationStatus = :publicationStatus')
            ->setParameter('storeId', $storeId)
            ->setParameter('status', ProductStatus::ACTIVE)
            ->setParameter('publicationStatus', ProductPublicationStatus::PUBLISHED)
            ->orderBy('product.createdAt', 'DESC')
            ->getQuery()
            ->getResult();

        return array_map(fn (Product $product): StorefrontProductView => $this->map($product), $products);
    }

    public function listPopularByStore(string $storeId): array
    {
        $products = $this->activeProductsQuery($storeId)
            ->orderBy('product.viewCount', 'DESC')
            ->addOrderBy('product.createdAt', 'DESC')
            ->getQuery()
            ->getResult();

        return array_map(fn (Product $product): StorefrontProductView => $this->map($product), $products);
    }

    public function listActiveByStoreAndCategory(string $storeId, string $categorySlug): array
    {
        $products = $this->entityManager->createQueryBuilder()
            ->select('product')
            ->from(Product::class, 'product')
            ->join('product.category', 'category')
            ->where('IDENTITY(product.store) = :storeId')
            ->andWhere('category.slug = :categorySlug')
            ->andWhere('product.status = :status')
            ->andWhere('product.publicationStatus = :publicationStatus')
            ->setParameter('storeId', $storeId)
            ->setParameter('categorySlug', $categorySlug)
            ->setParameter('status', ProductStatus::ACTIVE)
            ->setParameter('publicationStatus', ProductPublicationStatus::PUBLISHED)
            ->orderBy('product.createdAt', 'DESC')
            ->getQuery()
            ->getResult();

        return array_map(fn (Product $product): StorefrontProductView => $this->map($product), $products);
    }

    public function findCategoryByStoreAndSlug(string $storeId, string $categorySlug): ?StorefrontCategoryView
    {
        $category = $this->entityManager->createQueryBuilder()
            ->select('category')
            ->from(Category::class, 'category')
            ->where('IDENTITY(category.store) = :storeId')
            ->andWhere('category.slug = :categorySlug')
            ->setParameter('storeId', $storeId)
            ->setParameter('categorySlug', $categorySlug)
            ->getQuery()
            ->getOneOrNullResult();

        return $category instanceof Category ? $this->mapCategory($category) : null;
    }

    public function findActiveByStoreAndSlug(string $storeId, string $productSlug): ?StorefrontProductView
    {
        $product = $this->entityManager->createQueryBuilder()
            ->select('product')
            ->from(Product::class, 'product')
            ->where('IDENTITY(product.store) = :storeId')
            ->andWhere('product.slug = :productSlug')
            ->andWhere('product.status = :status')
            ->andWhere('product.publicationStatus = :publicationStatus')
            ->setParameter('storeId', $storeId)
            ->setParameter('productSlug', $productSlug)
            ->setParameter('status', ProductStatus::ACTIVE)
            ->setParameter('publicationStatus', ProductPublicationStatus::PUBLISHED)
            ->getQuery()
            ->getOneOrNullResult();

        return $product instanceof Product ? $this->map($product) : null;
    }

    public function incrementViewCount(string $productId): void
    {
        $this->entityManager->createQueryBuilder()
            ->update(Product::class, 'product')
            ->set('product.viewCount', 'product.viewCount + 1')
            ->where('product.id = :productId')
            ->setParameter('productId', $productId)
            ->getQuery()
            ->execute();
    }

    public function findForModerationByStoreAndSlug(string $storeId, string $productSlug): ?StorefrontProductView
    {
        $product = $this->entityManager->createQueryBuilder()->select('product')->from(Product::class, 'product')
            ->where('IDENTITY(product.store) = :store')->andWhere('product.slug = :slug')
            ->setParameter('store', $storeId)->setParameter('slug', $productSlug)
            ->getQuery()
            ->getOneOrNullResult();
        return $product instanceof Product ? $this->map($product) : null;
    }

    private function activeProductsQuery(string $storeId): \Doctrine\ORM\QueryBuilder
    {
        return $this->entityManager->createQueryBuilder()
            ->select('product')
            ->from(Product::class, 'product')
            ->where('IDENTITY(product.store) = :storeId')
            ->andWhere('product.status = :status')
            ->andWhere('product.publicationStatus = :publicationStatus')
            ->setParameter('storeId', $storeId)
            ->setParameter('status', ProductStatus::ACTIVE)
            ->setParameter('publicationStatus', ProductPublicationStatus::PUBLISHED);
    }

    private function map(Product $product): StorefrontProductView
    {
        $imageUrls = $this->imageUrls($product);
        $variants = $this->variants($product);
        $cardImage = $imageUrls[0] ?? null;
        if ($cardImage === null) foreach ($variants as $variant) {
            if ($variant->imageUrls !== []) { $cardImage = $variant->imageUrls[0]; break; }
        }

        return new StorefrontProductView(
            $product->id(),
            $product->store()->id(),
            $product->name(),
            $product->slug(),
            $product->description(),
            $product->category() instanceof Category ? $this->mapCategory($product->category()) : null,
            $cardImage,
            $this->attributes($product),
            $this->optionGroups($product),
            $variants,
            $product->price(),
            $imageUrls,
            $product->usesVariants(),
        );
    }

    private function mapCategory(Category $category): StorefrontCategoryView
    {
        return new StorefrontCategoryView($category->id(), $category->name(), $category->slug());
    }

    /**
     * @return list<string>
     */
    private function imageUrls(Product $product): array
    {
        $images = $this->entityManager->createQueryBuilder()
            ->select('image')
            ->from(ProductImage::class, 'image')
            ->where('image.product = :product')
            ->andWhere('image.deletedAt IS NULL')
            ->setParameter('product', $product)
            ->orderBy('image.primaryImage', 'DESC')
            ->addOrderBy('image.position', 'ASC')
            ->getQuery()
            ->getResult();

        return array_map(
            static fn (ProductImage $image): string => $image->publicUrl(),
            $images,
        );
    }

    /**
     * @return list<StorefrontProductAttributeView>
     */
    private function attributes(Product $product): array
    {
        $attributes = $this->entityManager->createQueryBuilder()
            ->select('attribute')
            ->from(ProductAttribute::class, 'attribute')
            ->where('attribute.product = :product')
            ->setParameter('product', $product)
            ->orderBy('attribute.position', 'ASC')
            ->getQuery()
            ->getResult();

        $views = array_map(
            fn (ProductAttribute $attribute): StorefrontProductAttributeView => new StorefrontProductAttributeView($attribute->name(), $attribute->value()),
            $attributes,
        );
        $weight = \App\Catalog\Domain\ProductWeight::fromInput($product->weight(), $product->weightUnit());
        if ($weight->value !== null) array_unshift($views, new StorefrontProductAttributeView('Вес товара', $weight->label()));
        if ($product->sku() !== null) array_unshift($views, new StorefrontProductAttributeView('Артикул товара', $product->sku()));
        return $views;
    }

    /**
     * @return list<StorefrontProductOptionGroupView>
     */
    private function optionGroups(Product $product): array
    {
        $groups = $this->entityManager->createQueryBuilder()
            ->select('optionGroup')
            ->from(ProductOptionGroup::class, 'optionGroup')
            ->where('optionGroup.product = :product')
            ->setParameter('product', $product)
            ->orderBy('optionGroup.position', 'ASC')
            ->getQuery()
            ->getResult();

        return array_map(function (ProductOptionGroup $group): StorefrontProductOptionGroupView {
            $values = $this->entityManager->createQueryBuilder()
                ->select('optionValue')
                ->from(ProductOptionValue::class, 'optionValue')
                ->where('optionValue.optionGroup = :optionGroup')
                ->setParameter('optionGroup', $group)
                ->orderBy('optionValue.position', 'ASC')
                ->getQuery()
                ->getResult();

            return new StorefrontProductOptionGroupView(
                $group->name(),
                array_map(
                    fn (ProductOptionValue $value): StorefrontProductOptionValueView => new StorefrontProductOptionValueView($value->code(), $value->value()),
                    $values,
                ),
                $group->code(),
            );
        }, $groups);
    }

    /**
     * @return list<StorefrontProductVariantView>
     */
    private function variants(Product $product): array
    {
        $variants = $this->entityManager->createQueryBuilder()
            ->select('variant')
            ->from(ProductVariant::class, 'variant')
            ->where('variant.product = :product')
            ->andWhere('variant.active = true')
            ->setParameter('product', $product)
            ->orderBy('variant.name', 'ASC')->addOrderBy('variant.id', 'ASC')
            ->getQuery()
            ->getResult();

        return array_map(function (ProductVariant $variant): StorefrontProductVariantView {
            $links = $this->variantOptionLinks($variant);
            return new StorefrontProductVariantView(
            $variant->id(),
            $variant->name(),
            $variant->sku(),
            $variant->priceAdjustment(),
            array_map(static fn (ProductVariantOptionValue $link): string => $link->optionValue()->value(), $links),
            $this->variantImageUrls($variant),
            array_map(static fn (ProductVariantOptionValue $link): string => $link->optionValue()->code(), $links),
            array_map(static fn (ProductVariantOptionValue $link): array => ['name' => $link->optionValue()->optionGroup()->name(), 'value' => $link->optionValue()->value()], $links),
            $variant->price(),
            );
        }, $variants);
    }

    private function variantImageUrls(ProductVariant $variant): array
    {
        $ids = $variant->gallerySettings()['media_ids'] ?? [];
        if ($ids === []) return [];
        $files = $this->entityManager->getRepository(\App\FileStorage\Infrastructure\Persistence\Doctrine\Entity\MediaFile::class)->findBy(['id' => $ids, 'store' => $variant->product()->store(), 'deletedAt' => null]);
        $urls = [];
        foreach ($files as $file) if (str_starts_with($file->mimeType(), 'image/')) $urls[$file->id()] = $file->publicUrl();
        return array_values(array_filter(array_map(static fn (string $id): ?string => $urls[$id] ?? null, $ids)));
    }

    /**
     * @return list<ProductVariantOptionValue>
     */
    private function variantOptionLinks(ProductVariant $variant): array
    {
        $links = $this->entityManager->createQueryBuilder()
            ->select('link')
            ->from(ProductVariantOptionValue::class, 'link')
            ->join('link.optionValue', 'optionValue')
            ->join('optionValue.optionGroup', 'optionGroup')
            ->addSelect('optionValue', 'optionGroup')
            ->where('link.variant = :variant')
            ->setParameter('variant', $variant)
            ->orderBy('optionValue.position', 'ASC')
            ->getQuery()
            ->getResult();

        return $links;
    }
}
