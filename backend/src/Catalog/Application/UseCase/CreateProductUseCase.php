<?php

declare(strict_types=1);

namespace App\Catalog\Application\UseCase;

use App\Catalog\Application\Contracts\CategoryRepository;
use App\Catalog\Application\Contracts\EntityFlusher;
use App\Catalog\Application\Contracts\ProductRepository;
use App\Catalog\Application\Contracts\UuidGenerator;
use App\Catalog\Application\Dto\CreateProductInput;
use App\Catalog\Application\Dto\ProductView;
use App\Catalog\Application\Exception\InvalidProductInput;
use App\Catalog\Domain\ProductStatus;
use App\Catalog\Domain\ProductWeight;
use App\Catalog\Domain\ProductSku;

final readonly class CreateProductUseCase
{
    public function __construct(
        private ProductRepository $productRepository,
        private CategoryRepository $categoryRepository,
        private EntityFlusher $entityFlusher,
        private UuidGenerator $uuidGenerator,
    ) {
    }

    public function execute(CreateProductInput $input): ProductView
    {
        $status = ProductStatus::tryFrom($input->status);
        if (!$status instanceof ProductStatus) {
            throw InvalidProductInput::forField('status', 'Выберите допустимый статус товара.');
        }

        $this->validateTenantId($input->tenantId);
        $this->validateStoreId($input->storeId);
        $this->validateName($input->name);
        $slug = trim($input->slug) === '' ? '' : $input->slug;
        if ($slug !== '') $this->validateSlug($slug);
        $this->validateCategory($input->storeId, $input->categoryId);
        $pricingMode = \App\Catalog\Domain\ProductPricingMode::tryFrom($input->pricingMode);
        if ($pricingMode === null) throw InvalidProductInput::forField('pricing_mode', 'Выберите способ продажи и настройки цен товара.');
        $price = $this->normalizePrice($pricingMode === \App\Catalog\Domain\ProductPricingMode::INDIVIDUAL ? '0.00' : $input->price);
        try {
            $weight = ProductWeight::fromInput($input->weight, $input->weightUnit);
        } catch (\InvalidArgumentException $exception) {
            throw InvalidProductInput::forField('weight', $exception->getMessage());
        }
        try { $sku = ProductSku::fromInput($input->sku) ?? $this->productRepository->nextSku($input->storeId); }
        catch (\InvalidArgumentException $exception) { throw InvalidProductInput::forField('sku', $exception->getMessage()); }
        if ($this->productRepository->existsByStoreAndSku($input->storeId, $sku)) throw InvalidProductInput::forField('sku', 'Такой артикул товара уже используется в магазине.');

        if ($slug !== '' && $this->productRepository->existsByStoreAndSlug($input->storeId, $slug)) {
            throw InvalidProductInput::forField('slug', 'Товар с таким адресом уже есть в магазине.');
        }

        try { $product = $this->productRepository->persist(
            $this->uuidGenerator->generate(),
            $input->tenantId,
            $input->storeId,
            $input->categoryId,
            $input->name,
            $slug,
            $this->normalizeDescription($input->description),
            $status,
            $price,
            $weight,
            $sku,
            $pricingMode,
        ); } catch (\InvalidArgumentException $exception) {
            throw InvalidProductInput::forField('slug', $exception->getMessage());
        }
        $this->entityFlusher->flush();

        return $product;
    }

    private function validateTenantId(string $tenantId): void
    {
        if (!$this->isUuid($tenantId)) {
            throw InvalidProductInput::forField('tenant_id', 'Некорректный идентификатор владельца магазина.');
        }
    }

    private function validateStoreId(string $storeId): void
    {
        if (!$this->isUuid($storeId)) {
            throw InvalidProductInput::forField('store_id', 'Некорректный идентификатор магазина.');
        }
    }

    private function validateName(string $name): void
    {
        if (trim($name) === '' || strlen($name) > 180) {
            throw InvalidProductInput::forField('name', 'Название товара должно содержать от 1 до 180 символов.');
        }
    }

    private function validateSlug(string $slug): void
    {
        if (!preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $slug) || strlen($slug) > 140) {
            throw InvalidProductInput::forField('slug', 'Адрес товара может содержать строчные латинские буквы, цифры и дефисы.');
        }
    }

    private function validateCategory(string $storeId, ?string $categoryId): void
    {
        if ($categoryId === null || $categoryId === '') {
            return;
        }

        if (!$this->isUuid($categoryId)) {
            throw InvalidProductInput::forField('category_id', 'Выберите корректную категорию товара.');
        }

        if (!$this->categoryRepository->existsByStore($storeId, $categoryId)) {
            throw InvalidProductInput::forField('category_id', 'Выберите категорию своего магазина.');
        }
    }

    private function normalizeDescription(?string $description): ?string
    {
        $description = trim((string) $description);

        return $description === '' ? null : $description;
    }

    private function normalizePrice(string $price): string
    {
        $price = str_replace(',', '.', trim($price));
        if (!preg_match('/^\d{1,10}(?:\.\d{1,2})?$/', $price)) {
            throw InvalidProductInput::forField('price', 'Цена должна быть не меньше нуля и содержать не больше двух знаков после запятой.');
        }

        return number_format((float) $price, 2, '.', '');
    }

    private function isUuid(string $value): bool
    {
        return preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[1-7][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/i', $value) === 1;
    }
}
