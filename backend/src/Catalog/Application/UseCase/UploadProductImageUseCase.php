<?php

declare(strict_types=1);

namespace App\Catalog\Application\UseCase;

use App\Catalog\Application\Contracts\EntityFlusher;
use App\Catalog\Application\Contracts\ProductImageRepository;
use App\Catalog\Application\Contracts\ProductRepository;
use App\Catalog\Application\Contracts\UuidGenerator;
use App\Catalog\Application\Dto\ProductImageView;
use App\Catalog\Application\Dto\ProductView;
use App\Catalog\Application\Dto\UploadProductImageInput;
use App\Catalog\Application\Exception\InvalidProductImageInput;
use App\Catalog\Application\Exception\ProductNotFound;
use App\FileStorage\Application\Contracts\FileStorage;
use App\FileStorage\Application\Contracts\StoreMediaLibraryRepository;
use App\FileStorage\Application\UseCase\StoreFileUsagePolicy;
use RuntimeException;

final readonly class UploadProductImageUseCase
{
    private const MAX_SIZE = 5_242_880;

    private const MIME_EXTENSIONS = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
        'image/gif' => 'gif',
    ];

    public function __construct(
        private ProductRepository $productRepository,
        private ProductImageRepository $productImageRepository,
        private FileStorage $fileStorage,
        private EntityFlusher $entityFlusher,
        private UuidGenerator $uuidGenerator,
        private StoreFileUsagePolicy $fileUsagePolicy,
        private StoreMediaLibraryRepository $mediaLibraryRepository,
        private \App\FileStorage\Application\Contracts\MediaFolderRepository $mediaFolders,
    ) {
    }

    public function execute(UploadProductImageInput $input): ProductImageView
    {
        $this->validateInput($input);

        $product = $this->productRepository->findByStore($input->storeId, $input->productId);
        if (!$product instanceof ProductView) {
            throw ProductNotFound::byId($input->productId);
        }

        try {
            $this->fileUsagePolicy->assertCanAdd($input->storeId, $input->size);
        } catch (RuntimeException) {
            throw InvalidProductImageInput::forField('image', 'Исчерпан лимит медиатеки магазина.');
        }

        $fileId = $this->uuidGenerator->generate();
        $folder = $this->mediaFolders->forProduct($input->storeId, $product->tenantId, $product->id);
        $key = sprintf(
            'stores/%s/media/%s.%s',
            $input->storeId,
            $fileId,
            self::MIME_EXTENSIONS[$input->mimeType],
        );

        $storedFile = $this->fileStorage->write($key, $input->contents, $input->mimeType);
        $this->mediaLibraryRepository->persist($fileId, $input->storeId, $storedFile->key, $storedFile->publicUrl, $input->originalFilename, $input->mimeType, $input->size);
        $image = $this->productImageRepository->persist(
            $this->uuidGenerator->generate(),
            $input->productId,
            $fileId,
        );

        $this->entityFlusher->flush();
        $this->mediaFolders->move($input->storeId, $product->tenantId, $fileId, $folder['id'], 'image');

        return $image;
    }

    private function validateInput(UploadProductImageInput $input): void
    {
        if (!$this->isUuid($input->storeId)) {
            throw InvalidProductImageInput::forField('store_id', 'Некорректный идентификатор магазина.');
        }

        if (!$this->isUuid($input->productId)) {
            throw InvalidProductImageInput::forField('product_id', 'Некорректный идентификатор товара.');
        }

        if ($input->size <= 0 || $input->contents === '') {
            throw InvalidProductImageInput::forField('image', 'Выберите непустой файл изображения.');
        }

        if ($input->size > self::MAX_SIZE) {
            throw InvalidProductImageInput::forField('image', 'Файл изображения слишком большой.');
        }

        if (!array_key_exists($input->mimeType, self::MIME_EXTENSIONS)) {
            throw InvalidProductImageInput::forField('mime_type', 'Этот формат изображения не поддерживается.');
        }
    }

    private function isUuid(string $value): bool
    {
        return preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[1-7][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/i', $value) === 1;
    }
}
