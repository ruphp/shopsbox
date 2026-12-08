<?php

declare(strict_types=1);

namespace App\Catalog\Infrastructure\Persistence\Doctrine\Repository;

use App\Catalog\Application\Contracts\ProductStructureRepository;
use App\Catalog\Application\Dto\ProductStructureView;
use App\Catalog\Infrastructure\Persistence\Doctrine\Entity\Product;
use App\Catalog\Infrastructure\Persistence\Doctrine\Entity\ProductAttribute;
use App\Catalog\Infrastructure\Persistence\Doctrine\Entity\ProductOptionGroup;
use App\Catalog\Infrastructure\Persistence\Doctrine\Entity\ProductOptionValue;
use App\Catalog\Infrastructure\Persistence\Doctrine\Entity\ProductVariant;
use App\Catalog\Infrastructure\Persistence\Doctrine\Entity\ProductVariantOptionValue;
use App\Tenant\Infrastructure\Persistence\Doctrine\Entity\Store;
use App\Tenant\Infrastructure\Persistence\Doctrine\Entity\Tenant;
use Doctrine\ORM\EntityManagerInterface;
use InvalidArgumentException;
use Symfony\Component\Uid\Uuid;

final readonly class DoctrineProductStructureRepository implements ProductStructureRepository
{
    public function __construct(private EntityManagerInterface $entityManager)
    {
    }

    public function view(string $storeId, string $productId, int $variantPage = 1, int $variantPerPage = 0): ProductStructureView
    {
        $attributes = $this->entityManager->createQueryBuilder()
            ->select('attribute')
            ->from(ProductAttribute::class, 'attribute')
            ->join('attribute.product', 'product')
            ->where('product.id = :productId')
            ->andWhere('IDENTITY(product.store) = :storeId')
            ->setParameter('productId', $productId)
            ->setParameter('storeId', $storeId)
            ->orderBy('attribute.position', 'ASC')
            ->getQuery()->getResult();

        $groups = $this->groups($storeId, $productId);
        $variantQuery = $this->entityManager->createQueryBuilder()
            ->select('variant')
            ->from(ProductVariant::class, 'variant')
            ->join('variant.product', 'product')
            ->where('product.id = :productId')
            ->andWhere('IDENTITY(product.store) = :storeId')
            ->setParameter('productId', $productId)
            ->setParameter('storeId', $storeId)
            ->orderBy('variant.name', 'ASC')->addOrderBy('variant.id', 'ASC');
        $variantTotal = 0;
        if ($variantPerPage > 0) {
            $variantPerPage = min(20, $variantPerPage);
            $variantTotal = (int)(clone $variantQuery)->resetDQLPart('orderBy')->select('COUNT(variant.id)')->getQuery()->getSingleScalarResult();
            $variantPage = max(1, min($variantPage, max(1, (int)ceil($variantTotal / $variantPerPage))));
            $variantQuery->setFirstResult(($variantPage-1)*$variantPerPage)->setMaxResults($variantPerPage);
        }
        $variants = $variantQuery->getQuery()->getResult();
        if ($variantPerPage === 0) $variantTotal = count($variants);

        return new ProductStructureView(
            array_map(static fn (ProductAttribute $attribute): array => [
                'id' => $attribute->id(),
                'name' => $attribute->name(),
                'value' => $attribute->value(),
                'position' => $attribute->position(),
            ], $attributes),
            array_map(fn (ProductOptionGroup $group): array => [
                'id' => $group->id(),
                'name' => $group->name(),
                'values' => array_map(static fn (ProductOptionValue $value): array => [
                    'id' => $value->id(),
                    'value' => $value->value(),
                ], $this->values($group)),
            ], $groups),
            array_map(fn (ProductVariant $variant): array => [
                'id' => $variant->id(),
                'name' => $variant->name(),
                'sku' => $variant->sku(),
                'priceAdjustment' => $variant->priceAdjustment(),
                'price' => $variant->price(),
                'ownPrice' => $variant->ownPrice(),
                'useCommonPrice' => $variant->ownPrice() === null,
                'active' => $variant->active(),
                'optionValueIds' => $this->variantValueIds($variant),
                'gallerySettings' => $variant->gallerySettings(),
            ], $variants),
            $variantTotal,
            $variantPage,
            $variantPerPage,
        );
    }

    public function createAttribute(string $tenantId, string $storeId, string $productId, string $name, string $value): void
    {
        $product = $this->product($storeId, $productId);
        $id = $this->id();
        $this->entityManager->persist(new ProductAttribute(
            $id,
            $this->entityManager->getReference(Tenant::class, $tenantId),
            $this->entityManager->getReference(Store::class, $storeId),
            $product,
            'attribute-'.$this->shortCode($id),
            $name,
            $value,
            $this->nextPosition(ProductAttribute::class, 'product', $product),
        ));
    }

    public function generateVariantCombinations(string $storeId, string $productId, ?string $price): int
    {
        return $this->flushTransaction(function () use ($storeId, $productId, $price): int {
            $product = $this->product($storeId, $productId);
            $db = $this->entityManager->getConnection();
            if ((int)$db->fetchOne('SELECT CASE WHEN pg_try_advisory_xact_lock(731906,hashtext(?)) THEN 1 ELSE 0 END',[$storeId]) !== 1) throw new InvalidArgumentException('Генерация магазина уже выполняется. Дождитесь результата.');
            $this->entityManager->refresh($product, \Doctrine\DBAL\LockMode::PESSIMISTIC_WRITE);
            if (!$product->usesVariants()) throw new InvalidArgumentException('Сначала сохраните тип «Товар с вариантами».');
            $db->executeStatement('INSERT INTO store_variant_generation_state(store_id) VALUES (?) ON CONFLICT (store_id) DO NOTHING',[$storeId]);
            if ($db->fetchOne("SELECT 1 FROM store_variant_generation_state WHERE store_id=? AND last_run_at>CURRENT_TIMESTAMP-INTERVAL '5 seconds'",[$storeId])) throw new InvalidArgumentException('Подождите 5 секунд перед следующим запуском генерации.');
            $db->executeStatement('UPDATE store_variant_generation_state SET last_run_at=CURRENT_TIMESTAMP WHERE store_id=?',[$storeId]);
            $limit = $this->generationBudget($storeId, $productId);
            // Protect property definitions while building a small batch from current values.
            $db->fetchFirstColumn('SELECT id FROM product_option_groups WHERE product_id=? ORDER BY id FOR UPDATE', [$productId]);
            $db->fetchFirstColumn('SELECT v.id FROM product_option_values v JOIN product_option_groups g ON g.id=v.option_group_id WHERE g.product_id=? ORDER BY v.id FOR UPDATE OF v', [$productId]);
            $groups = array_map(fn(ProductOptionGroup $group):array => ['name'=>$group->name(),'values'=>array_map(static fn(ProductOptionValue $value):array=>['id'=>$value->id(),'value'=>$value->value()],$this->values($group))],$this->groups($storeId,$productId));
            $existing = array_map(static fn(array $row):array=>['optionValueIds'=>json_decode($row['value_ids'],true,512,JSON_THROW_ON_ERROR)],$db->fetchAllAssociative("SELECT COALESCE(json_agg(l.option_value_id::text ORDER BY l.option_value_id) FILTER(WHERE l.option_value_id IS NOT NULL),'[]'::json)::text AS value_ids FROM product_variants v LEFT JOIN product_variant_option_values l ON l.variant_id=v.id WHERE v.store_id=? AND v.product_id=? GROUP BY v.id",[$storeId,$productId]));
            $batch = (new \App\Catalog\Application\Service\VariantCombinationGenerator())->batch($groups,$existing,$limit);
            if ($batch['missing'] === []) return 0;
            if ($price === null && $product->pricingMode() !== \App\Catalog\Domain\ProductPricingMode::SHARED) throw new InvalidArgumentException('Укажите начальную цену новых вариантов или сохраните общую цену товара.');
            $articles = $this->entityManager->getRepository(Product::class);
            foreach ($batch['missing'] as $combination) {
                $variant = new ProductVariant($this->id(), $product->tenant(), $product->store(), $product, $combination['name'], $articles->nextSku($storeId), null, false);
                if ($price === null) $variant->useCommonPrice(); else $variant->setPrice($price);
                $this->entityManager->persist($variant);
                foreach ($combination['optionValueIds'] as $valueId) {
                    $value=$this->entityManager->getReference(ProductOptionValue::class,$valueId);
                    $this->entityManager->persist(new ProductVariantOptionValue($this->id(),$variant,$value));
                }
            }
            return count($batch['missing']);
        });
    }

    private function generationBudget(string $storeId, string $productId): int
    {
        $db=$this->entityManager->getConnection();
        $store=$db->fetchAssociative('SELECT plan,plan_expires_at FROM stores WHERE id=?',[$storeId]);
        $plan=$store['plan'];
        if($store['plan_expires_at']!==null && strtotime($store['plan_expires_at'].' UTC')<=time())$plan='free';
        if($plan==='business')return 20;
        $cap=$plan==='start'?100:20;
        $productCount=(int)$db->fetchOne('SELECT COUNT(*) FROM (SELECT 1 FROM product_variants WHERE store_id=? AND product_id=? LIMIT '.$cap.') bounded',[$storeId,$productId]);
        $limit=min(20,$cap-$productCount);
        if($plan!=='start') {
            $storeCount=(int)$db->fetchOne('SELECT COUNT(*) FROM (SELECT 1 FROM product_variants WHERE store_id=? LIMIT 100) bounded',[$storeId]);
            $limit=min($limit,100-$storeCount);
        }
        if($limit<=0)throw new InvalidArgumentException($plan==='start'?'Автогенерация на тарифе «Старт» доступна до 100 вариантов у товара. Остальные можно добавить вручную.':'Автогенерация на Free доступна до 20 вариантов у товара и 100 у магазина. Остальные можно добавить вручную.');
        return $limit;
    }

    public function updateAttribute(string $storeId, string $productId, string $attributeId, string $name, string $value): bool
    {
        $attribute = $this->attribute($storeId, $productId, $attributeId);
        if (!$attribute instanceof ProductAttribute) {
            return false;
        }
        $attribute->update($name, $value);

        return true;
    }

    public function deleteAttribute(string $storeId, string $productId, string $attributeId): bool
    {
        return $this->remove($this->attribute($storeId, $productId, $attributeId));
    }

    public function createOptionGroup(string $tenantId, string $storeId, string $productId, string $name): void
    {
        $product = $this->product($storeId, $productId);
        $id = $this->id();
        $this->entityManager->persist(new ProductOptionGroup(
            $id,
            $this->entityManager->getReference(Tenant::class, $tenantId),
            $this->entityManager->getReference(Store::class, $storeId),
            $product,
            'option-'.$this->shortCode($id),
            $name,
            $this->nextPosition(ProductOptionGroup::class, 'product', $product),
        ));
    }

    public function updateOptionGroup(string $storeId, string $productId, string $groupId, string $name): bool
    {
        $group = $this->group($storeId, $productId, $groupId);
        if (!$group instanceof ProductOptionGroup) {
            return false;
        }
        $group->rename($name);

        return true;
    }

    public function deleteOptionGroup(string $storeId, string $productId, string $groupId): bool
    {
        return $this->remove($this->group($storeId, $productId, $groupId));
    }

    public function createOptionValue(string $tenantId, string $storeId, string $productId, string $groupId, string $value): bool
    {
        $group = $this->group($storeId, $productId, $groupId);
        if (!$group instanceof ProductOptionGroup) {
            return false;
        }
        $id = $this->id();
        $this->entityManager->persist(new ProductOptionValue(
            $id,
            $this->entityManager->getReference(Tenant::class, $tenantId),
            $this->entityManager->getReference(Store::class, $storeId),
            $group,
            'value-'.$this->shortCode($id),
            $value,
            $this->nextPosition(ProductOptionValue::class, 'optionGroup', $group),
        ));

        return true;
    }

    public function updateOptionValue(string $storeId, string $productId, string $valueId, string $value): bool
    {
        $optionValue = $this->value($storeId, $productId, $valueId);
        if (!$optionValue instanceof ProductOptionValue) {
            return false;
        }
        $optionValue->rename($value);

        return true;
    }

    public function deleteOptionValue(string $storeId, string $productId, string $valueId): bool
    {
        return $this->remove($this->value($storeId, $productId, $valueId));
    }

    public function createVariant(string $tenantId, string $storeId, string $productId, string $name, string $sku, ?string $priceAdjustment, bool $active, array $optionValueIds, ?array $gallerySettings = null, ?string $price = null, bool $useCommonPrice = false): void
    {
        $this->flushTransaction(function () use ($tenantId, $storeId, $productId, $name, $sku, $priceAdjustment, $active, $optionValueIds, $gallerySettings, $price, $useCommonPrice): void {
        $product = $this->product($storeId, $productId);
        $this->entityManager->refresh($product, \Doctrine\DBAL\LockMode::PESSIMISTIC_WRITE);
        if (!$product->usesVariants() && $this->entityManager->getConnection()->fetchOne("SELECT 1 FROM stock_items i JOIN stock_balances b ON b.item_id=i.id WHERE i.store_id=? AND i.product_id=? AND i.variant_key='' AND (b.on_hand<>0 OR b.reserved<>0) LIMIT 1", [$storeId,$productId])) throw new InvalidArgumentException('Сначала закройте остаток и резервы обычного товара в товарном учёте.');
        $this->assertSkuAvailable($product, $sku);
        $variant = new ProductVariant(
            $this->id(),
            $this->entityManager->getReference(Tenant::class, $tenantId),
            $this->entityManager->getReference(Store::class, $storeId),
            $product,
            $name,
            $sku,
            $priceAdjustment,
            $active,
        );
        $this->entityManager->persist($variant);
        if ($useCommonPrice) $variant->useCommonPrice();
        elseif ($price !== null) $variant->setPrice($price);
        if ($gallerySettings !== null) $variant->updateGallery($gallerySettings);
        $this->replaceVariantValues($storeId, $productId, $variant, $optionValueIds);
        });
    }

    public function updateVariant(string $storeId, string $productId, string $variantId, string $name, string $sku, ?string $priceAdjustment, bool $active, array $optionValueIds, ?array $gallerySettings = null, ?string $price = null, bool $useCommonPrice = false): bool
    {
        return $this->flushTransaction(function () use ($storeId,$productId,$variantId,$name,$sku,$priceAdjustment,$active,$optionValueIds,$gallerySettings,$price,$useCommonPrice): bool {
        $product = $this->product($storeId, $productId);
        $this->entityManager->refresh($product, \Doctrine\DBAL\LockMode::PESSIMISTIC_WRITE);
        $variant = $this->variant($storeId, $productId, $variantId);
        if (!$variant instanceof ProductVariant) {
            return false;
        }
        $this->assertSkuAvailable($variant->product(), $sku, $variantId);
        $variant->update($name, $sku, $priceAdjustment, $active);
        if ($useCommonPrice) $variant->useCommonPrice();
        elseif ($price !== null) $variant->setPrice($price);
        if ($gallerySettings !== null) $variant->updateGallery($gallerySettings);
        $this->replaceVariantValues($storeId, $productId, $variant, $optionValueIds);

        return true;
        });
    }

    public function setVariantActive(string $storeId, string $productId, string $variantId, bool $active): bool
    {
        return $this->flushTransaction(function () use ($storeId, $productId, $variantId, $active): bool {
            $product = $this->product($storeId, $productId);
            $this->entityManager->refresh($product, \Doctrine\DBAL\LockMode::PESSIMISTIC_WRITE);
            $variant = $this->variant($storeId, $productId, $variantId);
            if (!$variant instanceof ProductVariant) return false;
            $variant->setActive($active);
            return true;
        });
    }

    public function deleteVariant(string $storeId, string $productId, string $variantId): bool
    {
        return $this->flushTransaction(function () use ($storeId,$productId,$variantId): bool {
        $product = $this->product($storeId,$productId);
        $this->entityManager->refresh($product,\Doctrine\DBAL\LockMode::PESSIMISTIC_WRITE);
        $used = $this->entityManager->getConnection()->fetchOne('SELECT 1 FROM stock_items i WHERE i.store_id=? AND i.product_id=? AND i.variant_key=? AND (EXISTS(SELECT 1 FROM stock_movements m WHERE m.item_id=i.id) OR EXISTS(SELECT 1 FROM stock_balances b WHERE b.item_id=i.id AND (b.on_hand>0 OR b.reserved>0)))', [$storeId,$productId,$variantId]);
        if ($used) throw new \DomainException('У варианта есть складская история. Отключите его вместо удаления, чтобы сохранить учёт.');
        return $this->remove($this->variant($storeId, $productId, $variantId));
        });
    }

    public function updateVariants(string $storeId, string $productId, array $variants): void
    {
        if ($variants === [] || count($variants) > 20) throw new InvalidArgumentException('За один раз можно сохранить от 1 до 20 вариантов.');
        $this->flushTransaction(function () use ($storeId, $productId, $variants): void {
            $product = $this->product($storeId, $productId);
            $this->entityManager->refresh($product, \Doctrine\DBAL\LockMode::PESSIMISTIC_WRITE);
            foreach ($variants as $id => $values) {
                try {
                    if ($this->variant($storeId, $productId, $id) === null) throw new InvalidArgumentException('Вариант не найден у этого товара.');
                    if ($values['sku'] === '') $values['sku'] = $this->entityManager->getRepository(Product::class)->nextSku($storeId);
                    if (!$this->updateVariant($storeId, $productId, $id, ...$values)) throw new InvalidArgumentException('Вариант не найден.');
                } catch (InvalidArgumentException $exception) {
                    throw \App\Catalog\Application\Exception\InvalidProductInput::forField($id, $exception->getMessage());
                }
            }
        });
    }

    public function updateVariantGallery(string $storeId, string $productId, string $variantId, array $settings): bool
    {
        $variant = $this->variant($storeId, $productId, $variantId);
        if (!$variant instanceof ProductVariant) return false;
        $variant->updateGallery($settings);
        return true;
    }

    public function prependVariantImage(string $storeId, string $productId, string $variantId, string $mediaId): ?array
    {
        return $this->flushTransaction(function () use ($storeId, $productId, $variantId, $mediaId): ?array {
            $product = $this->product($storeId, $productId);
            $this->entityManager->refresh($product, \Doctrine\DBAL\LockMode::PESSIMISTIC_WRITE);
            $variant = $this->variant($storeId, $productId, $variantId);
            if (!$variant instanceof ProductVariant) return null;
            $this->entityManager->refresh($variant, \Doctrine\DBAL\LockMode::PESSIMISTIC_WRITE);
            $file = $this->entityManager->getRepository(\App\FileStorage\Infrastructure\Persistence\Doctrine\Entity\MediaFile::class)->findOneBy(['id' => $mediaId, 'store' => $product->store(), 'deletedAt' => null]);
            if ($file === null || !str_starts_with($file->mimeType(), 'image/')) throw new InvalidArgumentException('Выберите фотографию своего магазина.');
            $ids = array_values(array_unique([$mediaId, ...($variant->gallerySettings()['media_ids'] ?? [])]));
            if (count($ids) > 12) throw new InvalidArgumentException('У варианта может быть не больше 12 фотографий.');
            $gallery = ['media_ids' => $ids];
            $variant->updateGallery($gallery);
            return $gallery;
        });
    }

    private function product(string $storeId, string $productId): Product
    {
        $product = $this->entityManager->createQueryBuilder()->select('product')->from(Product::class, 'product')
            ->where('product.id = :productId')->andWhere('IDENTITY(product.store) = :storeId')
            ->setParameter('productId', $productId)->setParameter('storeId', $storeId)
            ->getQuery()->getOneOrNullResult();
        if (!$product instanceof Product) {
            throw new InvalidArgumentException('Товар не найден.');
        }

        return $product;
    }

    /** @return list<ProductOptionGroup> */
    private function groups(string $storeId, string $productId): array
    {
        return $this->entityManager->createQueryBuilder()->select('item')->from(ProductOptionGroup::class, 'item')
            ->join('item.product', 'product')->where('product.id = :productId')->andWhere('IDENTITY(product.store) = :storeId')
            ->setParameter('productId', $productId)->setParameter('storeId', $storeId)->orderBy('item.position', 'ASC')
            ->getQuery()->getResult();
    }

    /** @return list<ProductOptionValue> */
    private function values(ProductOptionGroup $group): array
    {
        return $this->entityManager->getRepository(ProductOptionValue::class)->findBy(['optionGroup' => $group], ['position' => 'ASC']);
    }

    /** @return list<string> */
    private function variantValueIds(ProductVariant $variant): array
    {
        $links = $this->entityManager->getRepository(ProductVariantOptionValue::class)->findBy(['variant' => $variant]);

        return array_map(static fn (ProductVariantOptionValue $link): string => $link->optionValue()->id(), $links);
    }

    private function attribute(string $storeId, string $productId, string $id): ?ProductAttribute
    {
        return $this->owned(ProductAttribute::class, 'product', $storeId, $productId, $id);
    }

    private function group(string $storeId, string $productId, string $id): ?ProductOptionGroup
    {
        return $this->owned(ProductOptionGroup::class, 'product', $storeId, $productId, $id);
    }

    private function value(string $storeId, string $productId, string $id): ?ProductOptionValue
    {
        $value = $this->entityManager->createQueryBuilder()->select('item')->from(ProductOptionValue::class, 'item')
            ->join('item.optionGroup', 'optionGroup')->join('optionGroup.product', 'product')
            ->where('item.id = :id')->andWhere('product.id = :productId')->andWhere('IDENTITY(product.store) = :storeId')
            ->setParameter('id', $id)->setParameter('productId', $productId)->setParameter('storeId', $storeId)
            ->getQuery()->getOneOrNullResult();

        return $value instanceof ProductOptionValue ? $value : null;
    }

    private function variant(string $storeId, string $productId, string $id): ?ProductVariant
    {
        return $this->owned(ProductVariant::class, 'product', $storeId, $productId, $id);
    }

    /** @template T of object @param class-string<T> $class @return T|null */
    private function owned(string $class, string $relation, string $storeId, string $productId, string $id): ?object
    {
        $item = $this->entityManager->createQueryBuilder()->select('item')->from($class, 'item')
            ->join('item.'.$relation, 'product')->where('item.id = :id')->andWhere('product.id = :productId')
            ->andWhere('IDENTITY(product.store) = :storeId')->setParameter('id', $id)
            ->setParameter('productId', $productId)->setParameter('storeId', $storeId)->getQuery()->getOneOrNullResult();

        return is_object($item) ? $item : null;
    }

    private function remove(?object $entity): bool
    {
        if ($entity === null) {
            return false;
        }
        $this->entityManager->remove($entity);

        return true;
    }

    private function nextPosition(string $class, string $relation, object $owner): int
    {
        return ((int) $this->entityManager->createQueryBuilder()->select('COUNT(item.id)')->from($class, 'item')
            ->where('item.'.$relation.' = :owner')->setParameter('owner', $owner)->getQuery()->getSingleScalarResult() + 1) * 10;
    }

    private function assertSkuAvailable(Product $product, string $sku, ?string $exceptId = null): void
    {
        $query = $this->entityManager->createQueryBuilder()->select('COUNT(variant.id)')->from(ProductVariant::class, 'variant')
            ->where('variant.product = :product')->andWhere('variant.sku = :sku')->setParameter('product', $product)->setParameter('sku', $sku);
        if ($exceptId !== null) {
            $query->andWhere('variant.id != :exceptId')->setParameter('exceptId', $exceptId);
        }
        if ((int) $query->getQuery()->getSingleScalarResult() > 0) {
            throw new InvalidArgumentException('Такой артикул уже используется у одного из вариантов этого товара.');
        }
    }

    /** @param list<string> $valueIds */
    private function replaceVariantValues(string $storeId, string $productId, ProductVariant $variant, array $valueIds): void
    {
        $values = [];
        $selectedGroups = [];
        foreach (array_unique($valueIds) as $valueId) {
            $value = $this->value($storeId, $productId, $valueId);
            if (!$value instanceof ProductOptionValue) {
                continue;
            }
            $groupId = $value->optionGroup()->id();
            if (isset($selectedGroups[$groupId])) {
                throw new InvalidArgumentException('Для каждого свойства варианта выберите только одно значение.');
            }
            $selectedGroups[$groupId] = true;
            $values[] = $value;
        }

        foreach ($this->groups($storeId, $productId) as $group) {
            if (!isset($selectedGroups[$group->id()]) && $this->values($group) !== []) {
                throw new InvalidArgumentException('Выберите значение свойства «'.$group->name().'».');
            }
        }

        $this->entityManager->createQueryBuilder()
            ->delete(ProductVariantOptionValue::class, 'link')
            ->where('link.variant = :variant')
            ->setParameter('variant', $variant)
            ->getQuery()
            ->execute();
        foreach ($values as $value) {
            $this->entityManager->persist(new ProductVariantOptionValue($this->id(), $variant, $value));
        }
    }

    private function id(): string
    {
        return Uuid::v7()->toRfc4122();
    }

    private function flushTransaction(callable $operation): mixed
    {
        try {
            return $this->entityManager->getConnection()->transactional(function () use ($operation): mixed {
                $result = $operation();
                $this->entityManager->flush();
                return $result;
            });
        } catch (\Throwable $exception) {
            $this->entityManager->clear();
            throw $exception;
        }
    }

    private function shortCode(string $id): string
    {
        return substr(str_replace('-', '', $id), -12);
    }
}
