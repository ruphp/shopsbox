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

    public function listActiveByStoreAndIds(string $storeId, array $ids): array
    {
        if ($ids === []) return [];
        $products = $this->activeProductsQuery($storeId)
            ->andWhere('product.id IN (:ids)')->setParameter('ids', array_slice($ids, 0, 50))
            ->getQuery()->getResult();
        $byId = [];
        foreach ($products as $product) $byId[$product->id()] = $this->map($product);
        $result = [];
        foreach (array_unique($ids) as $id) if (isset($byId[$id])) $result[] = $byId[$id];
        return $result;
    }

    public function catalogPage(string $storeId, ?string $categorySlug, int $page, int $perPage, bool $ownerPreview = false,?\App\Storefront\Application\Dto\CatalogCriteria $criteria=null): array
    {
        if($criteria!==null && !$criteria->isDefault()) return $this->filteredCatalogPage($storeId,$categorySlug,$page,$perPage,$ownerPreview,$criteria);
        $query = $this->activeProductsQuery($storeId, $ownerPreview);
        if ($categorySlug !== null) $query->join('product.category', 'category')->andWhere('category.slug = :categorySlug')->setParameter('categorySlug', $categorySlug);
        $count = clone $query;
        $total = (int) $count->select('COUNT(product.id)')->getQuery()->getSingleScalarResult();
        $products = $query->orderBy('product.createdAt', 'DESC')->addOrderBy('product.id', 'DESC')
            ->setFirstResult(($page - 1) * $perPage)->setMaxResults($perPage)->getQuery()->getResult();
        return ['products' => array_map(fn (Product $product): StorefrontProductView => $this->map($product), $products), 'total' => $total];
    }

    private function filteredCatalogPage(string $storeId,?string $categorySlug,int $page,int $perPage,bool $ownerPreview,\App\Storefront\Application\Dto\CatalogCriteria $criteria): array
    {
        if($page<1 || $page>100000 || !in_array($perPage,[12,24,36],true))throw new \InvalidArgumentException('Invalid catalog page bounds.');
        $params=['store'=>$storeId,'active'=>ProductStatus::ACTIVE->value,'published'=>ProductPublicationStatus::PUBLISHED->value];$types=[];
        $visibility='p.status=:active AND p.publication_status=:published';
        if($ownerPreview){$theme=$this->entityManager->find(\App\Tenant\Infrastructure\Persistence\Doctrine\Entity\Store::class,$storeId)?->themeSettings() ?? [];$ids=array_values(array_diff($theme['starter_product_ids'] ?? [],$theme['starter_hidden_ids'] ?? []));if($ids!==[]){$params['starters']=array_slice($ids,0,50);$types['starters']=\Doctrine\DBAL\ArrayParameterType::STRING;$params['draft']=ProductStatus::DRAFT->value;$params['draft_publication']=ProductPublicationStatus::DRAFT->value;$visibility='('.$visibility.') OR (p.id IN (:starters) AND p.status=:draft AND p.publication_status=:draft_publication)';}}
        $where=['p.store_id=:store','('.$visibility.')'];$offerWhere=['o.price IS NOT NULL'];
        if($categorySlug!==null){$where[]='c.slug=:category';$params['category']=$categorySlug;}
        if($criteria->search!==''){
            $params['term']='%'.strtr($criteria->search,['!'=>'!!','%'=>'!%','_'=>'!_']).'%';
            $base="(p.name ILIKE :term ESCAPE '!' OR p.sku ILIKE :term ESCAPE '!')";
            $offerWhere[]="($base OR o.sku ILIKE :term ESCAPE '!' OR o.name ILIKE :term ESCAPE '!')";
            $where[]='('.$base.' OR offers.minimum_price IS NOT NULL)';
        }
        if($criteria->minimum!==null){$offerWhere[]='o.price>=:minimum';$params['minimum']=$criteria->minimumInput();}
        if($criteria->maximum!==null){$offerWhere[]='o.price<=:maximum';$params['maximum']=$criteria->maximumInput();}
        if($criteria->available)$offerWhere[]='NOT EXISTS (SELECT 1 FROM stock_items si WHERE si.store_id=p.store_id AND si.product_id=p.id AND si.variant_key=o.variant_key AND si.tracked=TRUE AND COALESCE((SELECT SUM(sb.on_hand-sb.reserved) FROM stock_balances sb WHERE sb.item_id=si.id AND sb.store_id=p.store_id),0)<=0)';
        if($criteria->minimum!==null || $criteria->maximum!==null || $criteria->available)$where[]='offers.minimum_price IS NOT NULL';
        // All offer conditions apply to the same active variant, before product pagination.
        $from=" FROM products p LEFT JOIN categories c ON c.id=p.category_id AND c.store_id=p.store_id LEFT JOIN LATERAL (
            SELECT MIN(o.price) AS minimum_price,jsonb_agg(o.variant_key) AS variant_keys FROM (
                SELECT p.price AS price,''::text AS variant_key,p.sku AS sku,''::text AS name WHERE p.pricing_mode='simple'
                UNION ALL SELECT CASE WHEN p.pricing_mode='shared' THEN COALESCE(v.price,p.price) ELSE v.price END,CAST(v.id AS text),v.sku,v.name
                FROM product_variants v WHERE p.pricing_mode<>'simple' AND v.product_id=p.id AND v.store_id=p.store_id AND v.tenant_id=p.tenant_id AND v.active=TRUE
            ) o WHERE ".implode(' AND ',$offerWhere).') offers ON TRUE WHERE '.implode(' AND ',$where);
        $db=$this->entityManager->getConnection();$total=(int)$db->fetchOne('SELECT COUNT(*)'.$from,$params,$types);
        $order=match($criteria->sort){'price_asc'=>'offers.minimum_price ASC NULLS LAST,p.id ASC','price_desc'=>'offers.minimum_price DESC NULLS LAST,p.id ASC','name'=>'LOWER(p.name) ASC,p.id ASC',default=>'p.created_at DESC,p.id DESC'};
        $rows=$db->fetchAllAssociative('SELECT p.id,offers.variant_keys'.$from.' ORDER BY '.$order.' LIMIT :limit OFFSET :offset',$params+['limit'=>$perPage,'offset'=>($page-1)*$perPage],$types+['limit'=>\Doctrine\DBAL\ParameterType::INTEGER,'offset'=>\Doctrine\DBAL\ParameterType::INTEGER]);
        if($rows===[])return ['products'=>[],'total'=>$total];
        $products=$this->activeProductsQuery($storeId,$ownerPreview)->andWhere('product.id IN (:ids)')->setParameter('ids',array_column($rows,'id'))->getQuery()->getResult();$byId=[];foreach($products as $product)$byId[$product->id()]=$product;
        $views=[];foreach($rows as $row)if(isset($byId[$row['id']])){$ids=$row['variant_keys']===null ? [] : json_decode($row['variant_keys'],true,8,JSON_THROW_ON_ERROR);$views[]=$this->map($byId[$row['id']],array_values(array_filter($ids,static fn(string $id):bool=>$id!=='')));}
        return ['products'=>$views,'total'=>$total];
    }

    public function listActiveByStore(string $storeId, bool $ownerPreview = false): array
    {
        $products = $this->activeProductsQuery($storeId, $ownerPreview)
            ->orderBy('product.createdAt', 'DESC')
            ->getQuery()
            ->getResult();

        return array_map(fn (Product $product): StorefrontProductView => $this->map($product), $products);
    }

    public function listPopularByStore(string $storeId, bool $ownerPreview = false): array
    {
        $products = $this->activeProductsQuery($storeId, $ownerPreview)
            ->orderBy('product.viewCount', 'DESC')
            ->addOrderBy('product.createdAt', 'DESC')
            ->getQuery()
            ->getResult();

        return array_map(fn (Product $product): StorefrontProductView => $this->map($product), $products);
    }

    public function listActiveByStoreAndCategory(string $storeId, string $categorySlug, bool $ownerPreview = false): array
    {
        $products = $this->activeProductsQuery($storeId, $ownerPreview)
            ->join('product.category', 'category')
            ->andWhere('category.slug = :categorySlug')
            ->setParameter('categorySlug', $categorySlug)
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

    public function findActiveByStoreAndSlug(string $storeId, string $productSlug, bool $ownerPreview = false): ?StorefrontProductView
    {
        $product = $this->activeProductsQuery($storeId, $ownerPreview)
            ->andWhere('product.slug = :productSlug')
            ->setParameter('productSlug', $productSlug)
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

    private function activeProductsQuery(string $storeId, bool $ownerPreview = false): \Doctrine\ORM\QueryBuilder
    {
        $query = $this->entityManager->createQueryBuilder()
            ->select('product')
            ->from(Product::class, 'product')
            ->where('IDENTITY(product.store) = :storeId')
            ->setParameter('storeId', $storeId)
            ->setParameter('status', ProductStatus::ACTIVE)
            ->setParameter('publicationStatus', ProductPublicationStatus::PUBLISHED);
        $visibility = 'product.status = :status AND product.publicationStatus = :publicationStatus';
        if ($ownerPreview) {
            $store = $this->entityManager->find(\App\Tenant\Infrastructure\Persistence\Doctrine\Entity\Store::class, $storeId);
            $theme = $store?->themeSettings() ?? [];
            $ids = array_values(array_diff($theme['starter_product_ids'] ?? [], $theme['starter_hidden_ids'] ?? []));
            if (is_array($ids) && $ids !== []) {
                $query->setParameter('starterIds', array_slice($ids, 0, 50))->setParameter('draft', ProductStatus::DRAFT)->setParameter('draftPublication', ProductPublicationStatus::DRAFT);
                $visibility = '('.$visibility.') OR (product.id IN (:starterIds) AND product.status = :draft AND product.publicationStatus = :draftPublication)';
            }
        }
        return $query->andWhere('('.$visibility.')');
    }

    private function map(Product $product,?array $variantIds=null): StorefrontProductView
    {
        $imageUrls = $this->imageUrls($product);
        $variants = $this->variants($product,$variantIds);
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
            $product->merchandising(),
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
    private function variants(Product $product,?array $ids=null): array
    {
        if($ids===[])return [];
        $query = $this->entityManager->createQueryBuilder()
            ->select('variant')
            ->from(ProductVariant::class, 'variant')
            ->where('variant.product = :product')
            ->andWhere('variant.active = true')
            ->setParameter('product', $product);
        if($ids!==null)$query->andWhere('variant.id IN (:matchedIds)')->setParameter('matchedIds',$ids);
        $variants=$query->orderBy('variant.name', 'ASC')->addOrderBy('variant.id', 'ASC')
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
