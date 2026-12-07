<?php

declare(strict_types=1);

namespace App\Catalog\Application\UseCase;

use App\Catalog\Application\Contracts\CategoryRepository;
use App\Catalog\Application\Contracts\EntityFlusher;
use App\Catalog\Application\Contracts\ProductRepository;
use App\Catalog\Application\Dto\ProductView;
use App\Catalog\Application\Dto\UpdateProductInput;
use App\Catalog\Application\Exception\InvalidProductInput;
use App\Catalog\Application\Exception\ProductNotFound;
use App\Catalog\Domain\ProductWeight;
use App\Catalog\Domain\ProductSku;

final readonly class UpdateProductUseCase
{
    public function __construct(
        private ProductRepository $productRepository,
        private CategoryRepository $categoryRepository,
        private EntityFlusher $entityFlusher,
    ) {
    }

    public function execute(UpdateProductInput $input): ProductView
    {
        if (!$this->isUuid($input->storeId)) {
            throw InvalidProductInput::forField('store_id', 'Некорректный идентификатор магазина.');
        }

        if (!$this->isUuid($input->productId)) {
            throw InvalidProductInput::forField('product_id', 'Некорректный идентификатор товара.');
        }

        if (trim($input->name) === '' || strlen($input->name) > 180) {
            throw InvalidProductInput::forField('name', 'Название товара должно содержать от 1 до 180 символов.');
        }

        $slug = trim($input->slug) === '' ? '' : $input->slug;
        if ($slug !== '' && (!preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $slug) || strlen($slug) > 140)) {
            throw InvalidProductInput::forField('slug', 'Адрес товара может содержать строчные латинские буквы, цифры и дефисы.');
        }

        if ($input->categoryId !== null && $input->categoryId !== '') {
            if (!$this->isUuid($input->categoryId)) {
                throw InvalidProductInput::forField('category_id', 'Выберите корректную категорию товара.');
            }

            if (!$this->categoryRepository->existsByStore($input->storeId, $input->categoryId)) {
                throw InvalidProductInput::forField('category_id', 'Выберите категорию своего магазина.');
            }
        }

        if ($slug !== '' && $this->productRepository->existsByStoreAndSlug($input->storeId, $slug, $input->productId)) {
            throw InvalidProductInput::forField('slug', 'Товар с таким адресом уже есть в магазине.');
        }

        $pricingMode = $input->pricingMode === null ? null : \App\Catalog\Domain\ProductPricingMode::tryFrom($input->pricingMode);
        if ($input->pricingMode !== null && $pricingMode === null) throw InvalidProductInput::forField('pricing_mode', 'Выберите способ продажи и настройки цен товара.');
        $price = $this->normalizePrice($input->price);
        try {
            $weight = $input->weight === null ? null : ProductWeight::fromInput($input->weight, $input->weightUnit);
        } catch (\InvalidArgumentException $exception) {
            throw InvalidProductInput::forField('weight', $exception->getMessage());
        }
        try {
            $sku = $input->sku === null ? null : (ProductSku::fromInput($input->sku) ?? $this->productRepository->nextSku($input->storeId));
        } catch (\InvalidArgumentException $exception) {
            throw InvalidProductInput::forField('sku', $exception->getMessage());
        }
        if ($sku !== null && $this->productRepository->existsByStoreAndSku($input->storeId, $sku, $input->productId)) throw InvalidProductInput::forField('sku', 'Такой артикул товара уже используется в магазине.');

        try { $product = $this->productRepository->update(
            $input->storeId,
            $input->productId,
            $input->categoryId === '' ? null : $input->categoryId,
            $input->name,
            $slug,
            $this->normalizeDescription($input->description),
            $price,
            $weight,
            $sku,
            $pricingMode,
        ); } catch (\InvalidArgumentException $exception) {
            throw InvalidProductInput::forField('pricing_mode', $exception->getMessage());
        }
        if (!$product instanceof ProductView) {
            throw ProductNotFound::byId($input->productId);
        }

        $this->entityFlusher->flush();

        return $product;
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
