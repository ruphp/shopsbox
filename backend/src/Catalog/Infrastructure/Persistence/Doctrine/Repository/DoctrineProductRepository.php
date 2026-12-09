<?php

declare(strict_types=1);

namespace App\Catalog\Infrastructure\Persistence\Doctrine\Repository;

use App\Catalog\Application\Contracts\ProductRepository;
use App\Catalog\Application\Dto\ProductView;
use App\Catalog\Domain\ProductStatus;
use App\Catalog\Domain\ProductWeight;
use App\Catalog\Domain\ProductPricingMode;
use App\Catalog\Infrastructure\Persistence\Doctrine\Entity\ProductVariant;
use Doctrine\DBAL\LockMode;
use App\Catalog\Infrastructure\Persistence\Doctrine\Entity\Category;
use App\Catalog\Infrastructure\Persistence\Doctrine\Entity\Product;
use App\Tenant\Infrastructure\Persistence\Doctrine\Entity\Store;
use App\Tenant\Infrastructure\Persistence\Doctrine\Entity\Tenant;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\Persistence\ManagerRegistry;
use LogicException;

/**
 * @extends ServiceEntityRepository<Product>
 */
final class DoctrineProductRepository extends ServiceEntityRepository implements ProductRepository
{
    private EntityManagerInterface $entityManager;

    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Product::class);

        $this->entityManager = $this->getEntityManager();
    }

    public function listByStore(string $storeId): array
    {
        $products = $this->createQueryBuilder('product')
            ->where('IDENTITY(product.store) = :storeId')
            ->setParameter('storeId', $storeId)
            ->orderBy('product.createdAt', 'DESC')
            ->getQuery()
            ->getResult();

        return array_map(fn (Product $product): ProductView => $this->map($product), $products);
    }

    public function findByStore(string $storeId, string $productId): ?ProductView
    {
        $product = $this->findEntityByStore($storeId, $productId);

        return $product instanceof Product ? $this->map($product) : null;
    }

    public function countByStore(string $storeId): int
    {
        return (int) $this->createQueryBuilder('product')
            ->select('COUNT(product.id)')
            ->where('IDENTITY(product.store) = :storeId')
            ->setParameter('storeId', $storeId)
            ->getQuery()
            ->getSingleScalarResult();
    }

    public function countPublishedByStore(string $storeId): int
    {
        return (int) $this->createQueryBuilder('product')->select('COUNT(product.id)')
            ->where('IDENTITY(product.store) = :storeId')
            ->andWhere('product.status = :status')->andWhere('product.publicationStatus = :publication')
            ->andWhere("product.pricingMode = :simple OR EXISTS (SELECT available.id FROM ".ProductVariant::class." available WHERE available.product = product AND available.active = true)")
            ->setParameter('storeId', $storeId)->setParameter('status', ProductStatus::ACTIVE)
            ->setParameter('simple', ProductPricingMode::SIMPLE)
            ->setParameter('publication', \App\Catalog\Domain\ProductPublicationStatus::PUBLISHED)
            ->getQuery()->getSingleScalarResult();
    }

    public function existsByStoreAndSlug(string $storeId, string $slug, ?string $exceptProductId = null): bool
    {
        $queryBuilder = $this->createQueryBuilder('product')
            ->select('COUNT(product.id)')
            ->where('IDENTITY(product.store) = :storeId')
            ->andWhere('product.slug = :slug')
            ->setParameter('storeId', $storeId)
            ->setParameter('slug', $slug);

        if ($exceptProductId !== null) {
            $queryBuilder
                ->andWhere('product.id != :exceptProductId')
                ->setParameter('exceptProductId', $exceptProductId);
        }

        return $queryBuilder->getQuery()->getSingleScalarResult() > 0;
    }

    public function persist(
        string $id,
        string $tenantId,
        string $storeId,
        ?string $categoryId,
        string $name,
        string $slug,
        ?string $description,
        ProductStatus $status,
        string $price,
        ?ProductWeight $weight = null,
        ?string $sku = null,
        ProductPricingMode $pricingMode = ProductPricingMode::SIMPLE,
    ): ProductView {
        try { return $this->entityManager->getConnection()->transactional(function () use ($id,$tenantId,$storeId,$categoryId,$name,$slug,$description,$status,$price,$weight,$sku,$pricingMode): ProductView {
        $db = $this->entityManager->getConnection();
        $plan = $db->fetchAssociative('SELECT plan,plan_expires_at FROM stores WHERE id=? AND tenant_id=? FOR UPDATE', [$storeId, $tenantId]);
        if (!$plan) throw new LogicException('Catalog store must belong to its tenant.');
        $expires = $plan['plan_expires_at'] === null ? null : new \DateTimeImmutable($plan['plan_expires_at'], new \DateTimeZone('UTC'));
        $limit = \App\Catalog\Domain\ProductCountLimit::forPlan($plan['plan'], $expires);
        if ($limit !== null && $this->countByStore($storeId) >= $limit) {
            throw \App\Catalog\Application\Exception\InvalidProductInput::forField('catalog_limit', 'На тарифе Free можно создать до '.$limit.' товаров. Измените существующий товар или выберите платный тариф.');
        }
        $slug = $this->resolveSlug($storeId, $id, $name, $slug);
        $tenant = $this->entityManager->getReference(Tenant::class, $tenantId);
        $store = $this->entityManager->getReference(Store::class, $storeId);
        $category = $categoryId !== null ? $this->entityManager->getReference(Category::class, $categoryId) : null;

        if (!$tenant instanceof Tenant || !$store instanceof Store || ($categoryId !== null && !$category instanceof Category)) {
            throw new LogicException('Catalog references must resolve to Doctrine entities.');
        }

        $product = new Product($id, $tenant, $store, $category, $name, $slug, $description, $status, $price, $pricingMode);
        if ($weight !== null) $product->changeWeight($weight);
        if ($sku !== null) $product->changeSku($sku);
        $this->entityManager->persist($product);
        $this->entityManager->flush();
        return $this->map($product);
        }); } catch (\Throwable $exception) { $this->entityManager->clear(); throw $exception; }
    }

    public function update(
        string $storeId,
        string $productId,
        ?string $categoryId,
        string $name,
        string $slug,
        ?string $description,
        string $price,
        ?ProductWeight $weight = null,
        ?string $sku = null,
        ?ProductPricingMode $pricingMode = null,
    ): ?ProductView {
        try { return $this->entityManager->getConnection()->transactional(function () use ($storeId, $productId, $categoryId, $name, $slug, $description, $price, $weight, $sku, $pricingMode): ?ProductView {
        $product = $this->findEntityByStore($storeId, $productId);
        if (!$product instanceof Product) {
            return null;
        }
        $this->entityManager->refresh($product, LockMode::PESSIMISTIC_WRITE);
        $slug = $this->resolveSlug($storeId, $productId, $name, $slug);
        $nextMode = $pricingMode ?? $product->pricingMode();
        $variants = $this->entityManager->getRepository(ProductVariant::class)->findBy(['product' => $product], ['id' => 'ASC']);
        if ($nextMode === ProductPricingMode::SIMPLE && $variants !== []) {
            throw new \InvalidArgumentException('У товара есть варианты. Отключение вариантов не превращает его в обычный товар.');
        }
        if (!$product->usesVariants() && $nextMode->usesVariants()) {
            $stock = $this->entityManager->getConnection()->fetchOne("SELECT 1 FROM stock_items i JOIN stock_balances b ON b.item_id=i.id WHERE i.store_id=? AND i.product_id=? AND i.variant_key='' AND (b.on_hand<>0 OR b.reserved<>0) LIMIT 1", [$storeId, $productId]);
            if ($stock) throw new \InvalidArgumentException('Перед переходом к вариантам закройте остаток и резервы обычного товара в товарном учёте. Остатки вариантов задаются отдельно.');
        }
        if ($nextMode === ProductPricingMode::INDIVIDUAL) {
            foreach ($variants as $variant) if ($variant->ownPrice() === null) $variant->setPrice($variant->price());
        }

        $category = $categoryId !== null ? $this->entityManager->getReference(Category::class, $categoryId) : null;
        if ($categoryId !== null && !$category instanceof Category) {
            throw new LogicException('Category reference must resolve to a Doctrine entity.');
        }

        $product->updateDetails($category, $name, $slug, $description, $price);
        $product->changePricingMode($nextMode);
        if ($weight !== null) $product->changeWeight($weight);
        if ($sku !== null) $product->changeSku($sku);

        $this->entityManager->flush();
        return $this->map($product);
        }); } catch (\Throwable $exception) { $this->entityManager->clear(); throw $exception; }
    }

    public function changeStatus(string $storeId, string $productId, ProductStatus $status): ?ProductView
    {
        $product = $this->findEntityByStore($storeId, $productId);
        if (!$product instanceof Product) {
            return null;
        }

        $product->changeStatus($status);

        return $this->map($product);
    }

    private function findEntityByStore(string $storeId, string $productId): ?Product
    {
        return $this->createQueryBuilder('product')
            ->where('product.id = :productId')
            ->andWhere('IDENTITY(product.store) = :storeId')
            ->setParameter('productId', $productId)
            ->setParameter('storeId', $storeId)
            ->getQuery()
            ->getOneOrNullResult();
    }

    public function existsByStoreAndSku(string $storeId, string $sku, ?string $exceptProductId = null): bool
    {
        $query=$this->createQueryBuilder('product')->select('COUNT(product.id)')->where('IDENTITY(product.store)=:store')->andWhere('product.sku=:sku')->setParameter('store',$storeId)->setParameter('sku',$sku);
        if($exceptProductId!==null) $query->andWhere('product.id!=:except')->setParameter('except',$exceptProductId);
        return (int)$query->getQuery()->getSingleScalarResult()>0;
    }

    public function nextSku(string $storeId): string
    {
        $db=$this->entityManager->getConnection();
        return $db->transactional(function () use($db,$storeId): string {
            $db->executeStatement("SET LOCAL lock_timeout='5s'");
            $db->executeStatement('INSERT INTO product_article_counters(store_id,last_value) VALUES (?,100000) ON CONFLICT (store_id) DO NOTHING',[$storeId]);
            $last=(int)$db->fetchOne('SELECT last_value FROM product_article_counters WHERE store_id=? FOR UPDATE',[$storeId]);
            $next=$last+1;
            $taken=$db->fetchOne('SELECT 1 FROM products WHERE store_id=? AND sku=? UNION ALL SELECT 1 FROM product_variants WHERE store_id=? AND sku=? LIMIT 1',[$storeId,(string)$next,$storeId,(string)$next]);
            if($taken) {
                // Skip occupied numeric runs without renumbering existing articles.
                $next=(int)$db->fetchOne(<<<'SQL'
                    WITH occupied AS (
                        SELECT CASE WHEN sku ~ '^[0-9]{1,18}$' THEN CAST(sku AS BIGINT) END AS n FROM products WHERE store_id=:store
                        UNION
                        SELECT CASE WHEN sku ~ '^[0-9]{1,18}$' THEN CAST(sku AS BIGINT) END AS n FROM product_variants WHERE store_id=:store
                    ), ordered AS (
                        SELECT n,LEAD(n) OVER (ORDER BY n) AS following FROM occupied WHERE n>=:candidate
                    )
                    SELECT MIN(n+1) FROM ordered WHERE following IS NULL OR following>n+1
                    SQL,['store'=>$storeId,'candidate'=>$next]);
            }
            if($next<100001 || $next>999999999999999999) throw new \InvalidArgumentException('Не удалось выделить номер. Введите свой артикул.');
            $db->executeStatement('UPDATE product_article_counters SET last_value=? WHERE store_id=?',[$next,$storeId]);
            return (string)$next;
        });
    }

    private function resolveSlug(string $storeId, string $productId, string $name, string $slug): string
    {
        $db = $this->entityManager->getConnection();
        $db->executeQuery('SELECT pg_advisory_xact_lock(731905, hashtext(?))', [$storeId]);
        if ($slug !== '') {
            if ($this->existsByStoreAndSlug($storeId, $slug, $productId)) throw new \InvalidArgumentException('Товар с таким адресом уже есть в магазине.');
            return $slug;
        }
        $base = \App\Catalog\Application\Service\ProductSlug::fromName($name);
        $used = array_fill_keys($db->fetchFirstColumn('SELECT slug FROM products WHERE store_id=? AND slug LIKE ? AND id<>?',[$storeId,$base.'%',$productId]), true);
        $candidate = $base;
        for ($suffix = 2; $suffix <= 10001; $suffix++) {
            if (!isset($used[$candidate])) return $candidate;
            $candidate = $base.'-'.$suffix;
        }
        $candidate = $base.'-'.substr(str_replace('-', '', $productId), -12);
        if (isset($used[$candidate])) throw new \InvalidArgumentException('Не удалось подобрать свободную ссылку. Укажите окончание ссылки вручную.');
        return $candidate;
    }

    private function map(Product $product): ProductView
    {
        return new ProductView(
            $product->id(),
            $product->tenant()->id(),
            $product->store()->id(),
            $product->category()?->id(),
            $product->name(),
            $product->slug(),
            $product->description(),
            $product->status()->value,
            $product->createdAt()->format(DATE_ATOM),
            $product->updatedAt()->format(DATE_ATOM),
            $product->price(),
            $product->weight(),
            $product->weightUnit(),
            $product->sku(),
            $product->publicationStatus()->value,
            $product->pricingMode()->value,
            $product->merchandising(),
        );
    }
}
