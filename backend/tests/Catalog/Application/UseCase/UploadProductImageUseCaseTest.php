<?php

declare(strict_types=1);

namespace App\Tests\Catalog\Application\UseCase;

use App\Catalog\Application\Contracts\EntityFlusher;
use App\Catalog\Application\Contracts\ProductImageRepository;
use App\Catalog\Application\Contracts\ProductRepository;
use App\Catalog\Application\Contracts\UuidGenerator;
use App\Catalog\Application\Dto\ProductImageView;
use App\Catalog\Application\Dto\ProductView;
use App\Catalog\Application\Dto\UploadProductImageInput;
use App\Catalog\Application\Exception\InvalidProductImageInput;
use App\Catalog\Application\UseCase\UploadProductImageUseCase;
use App\Catalog\Domain\ProductStatus;
use App\FileStorage\Application\Contracts\FileStorage;
use App\FileStorage\Application\Contracts\StoreMediaLibraryRepository;
use App\FileStorage\Application\Dto\StoredFile;
use App\FileStorage\Application\UseCase\StoreFileUsagePolicy;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class UploadProductImageUseCaseTest extends TestCase
{
    public function testItStoresFileAndPersistsMetadata(): void
    {
        $productRepository = new FakeUploadImageProductRepository($this->product());
        $imageRepository = new FakeProductImageRepository();
        $fileStorage = new FakeFileStorage();
        $flusher = new SpyUploadImageEntityFlusher();
        $mediaRepository = new EmptyStoreMediaLibraryRepository();
        $folders = $this->createMock(\App\FileStorage\Application\Contracts\MediaFolderRepository::class);
        $folders->expects(self::once())->method('forProduct')->with('22222222-2222-4222-8222-222222222222', '11111111-1111-4111-8111-111111111111', '33333333-3333-4333-8333-333333333333')->willReturn(['id' => 'folder']);
        $folders->expects(self::once())->method('move')->with('22222222-2222-4222-8222-222222222222', '11111111-1111-4111-8111-111111111111', '77777777-7777-4777-8777-777777777777', 'folder', 'image');
        $useCase = new UploadProductImageUseCase(
            $productRepository,
            $imageRepository,
            $fileStorage,
            $flusher,
            new StubUploadImageUuidGenerator('77777777-7777-4777-8777-777777777777'),
            new StoreFileUsagePolicy($mediaRepository),
            $mediaRepository,
            $folders,
        );

        $result = $useCase->execute($this->validInput());

        self::assertSame('77777777-7777-4777-8777-777777777777', $result->id);
        self::assertSame('33333333-3333-4333-8333-333333333333', $result->productId);
        self::assertSame('stores/22222222-2222-4222-8222-222222222222/media/77777777-7777-4777-8777-777777777777.png', $result->key);
        self::assertSame('http://files.local/stores/22222222-2222-4222-8222-222222222222/media/77777777-7777-4777-8777-777777777777.png', $result->publicUrl);
        self::assertSame('image/png', $fileStorage->written[0]['contentType']);
        self::assertSame('image-binary', $fileStorage->written[0]['contents']);
        self::assertCount(1, $imageRepository->saved);
        self::assertTrue($flusher->flushed);
    }

    public function testItRejectsUnsupportedMimeType(): void
    {
        $mediaRepository = new EmptyStoreMediaLibraryRepository();
        $folders = $this->createMock(\App\FileStorage\Application\Contracts\MediaFolderRepository::class);
        $folders->expects(self::never())->method('forProduct');
        $useCase = new UploadProductImageUseCase(
            new FakeUploadImageProductRepository($this->product()),
            new FakeProductImageRepository(),
            new FakeFileStorage(),
            new SpyUploadImageEntityFlusher(),
            new StubUploadImageUuidGenerator('77777777-7777-4777-8777-777777777777'),
            new StoreFileUsagePolicy($mediaRepository),
            $mediaRepository,
            $folders,
        );

        $this->expectException(InvalidProductImageInput::class);

        $useCase->execute(new UploadProductImageInput(
            '22222222-2222-4222-8222-222222222222',
            '33333333-3333-4333-8333-333333333333',
            'demo.txt',
            'text/plain',
            12,
            'text',
        ));
    }

    private function validInput(): UploadProductImageInput
    {
        return new UploadProductImageInput(
            '22222222-2222-4222-8222-222222222222',
            '33333333-3333-4333-8333-333333333333',
            'demo.png',
            'image/png',
            12,
            'image-binary',
        );
    }

    private function product(): ProductView
    {
        return new ProductView(
            '33333333-3333-4333-8333-333333333333',
            '11111111-1111-4111-8111-111111111111',
            '22222222-2222-4222-8222-222222222222',
            null,
            'Demo product',
            'demo-product',
            null,
            'active',
            '2026-04-19T12:00:00+00:00',
            '2026-04-19T12:00:00+00:00',
        );
    }
}

final class FakeUploadImageProductRepository implements ProductRepository
{
    public function countPublishedByStore(string $storeId): int { return count(array_filter($this->listByStore($storeId), static fn (ProductView $product): bool => $product->status === 'active' && $product->publicationStatus === 'published')); }
    public function nextSku(string $storeId): string { return '100001'; }
    public function existsByStoreAndSku(string $storeId, string $sku, ?string $exceptProductId = null): bool { return false; }
    public function countByStore(string $storeId): int
    {
        return count($this->listByStore($storeId));
    }

    public function __construct(private readonly ProductView $product)
    {
    }

    public function listByStore(string $storeId): array
    {
        return [$this->product];
    }

    public function findByStore(string $storeId, string $productId): ?ProductView
    {
        if ($this->product->storeId === $storeId && $this->product->id === $productId) {
            return $this->product;
        }

        return null;
    }

    public function existsByStoreAndSlug(string $storeId, string $slug, ?string $exceptProductId = null): bool
    {
        return false;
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
        ?\App\Catalog\Domain\ProductWeight $weight = null,
        ?string $sku = null,
        \App\Catalog\Domain\ProductPricingMode $pricingMode = \App\Catalog\Domain\ProductPricingMode::SIMPLE,
    ): ProductView {
        throw new RuntimeException('Not used in this test.');
    }

    public function update(
        string $storeId,
        string $productId,
        ?string $categoryId,
        string $name,
        string $slug,
        ?string $description,
        string $price,
        ?\App\Catalog\Domain\ProductWeight $weight = null,
        ?string $sku = null,
        ?\App\Catalog\Domain\ProductPricingMode $pricingMode = null,
    ): ?ProductView {
        throw new RuntimeException('Not used in this test.');
    }

    public function changeStatus(string $storeId, string $productId, ProductStatus $status): ?ProductView
    {
        throw new RuntimeException('Not used in this test.');
    }
}

final class FakeProductImageRepository implements ProductImageRepository
{
    /**
     * @var list<array{id: string, productId: string, mediaFileId: string}>
     */
    public array $saved = [];

    public function persist(
        string $id,
        string $productId,
        string $mediaFileId,
    ): ProductImageView {
        $this->saved[] = [
            'id' => $id,
            'productId' => $productId,
            'mediaFileId' => $mediaFileId,
        ];

        return new ProductImageView(
            $id,
            $productId,
            'stores/22222222-2222-4222-8222-222222222222/media/'.$mediaFileId.'.png',
            'http://files.local/stores/22222222-2222-4222-8222-222222222222/media/'.$mediaFileId.'.png',
            'image/png',
            12,
            '2026-04-19T12:00:00+00:00',
        );
    }

    public function listByStoreAndProduct(string $storeId, string $productId): array
    {
        throw new RuntimeException('Not used in this test.');
    }

    public function setPrimary(string $storeId, string $productId, string $imageId): ?ProductImageView
    {
        throw new RuntimeException('Not used in this test.');
    }

    public function changePosition(string $storeId, string $productId, string $imageId, int $position): ?ProductImageView
    {
        throw new RuntimeException('Not used in this test.');
    }

    public function delete(string $storeId, string $productId, string $imageId): bool
    {
        throw new RuntimeException('Not used in this test.');
    }
}

final class FakeFileStorage implements FileStorage
{
    /**
     * @var list<array{key: string, contents: string, contentType: string|null}>
     */
    public array $written = [];

    public function write(string $key, string $contents, ?string $contentType = null): StoredFile
    {
        $this->written[] = [
            'key' => $key,
            'contents' => $contents,
            'contentType' => $contentType,
        ];

        return new StoredFile($key, 'http://files.local/'.$key);
    }

    public function read(string $key): string
    {
        throw new RuntimeException('Not used in this test.');
    }

    public function delete(string $key): void
    {
        throw new RuntimeException('Not used in this test.');
    }
}

final class EmptyStoreMediaLibraryRepository implements StoreMediaLibraryRepository
{
    private array $files = [];
    public function listByStore(string $storeId, ?string $mediaType = null): array
    {
        return [];
    }

    public function totalSizeByStore(string $storeId): int
    {
        return 0;
    }

    public function countByStore(string $storeId): int
    {
        return 0;
    }

    public function persist(string $id, string $storeId, string $key, string $publicUrl, string $originalName, string $mimeType, int $size): \App\FileStorage\Application\Dto\StoreMediaFileView
    {
        return $this->files[$id] = new \App\FileStorage\Application\Dto\StoreMediaFileView($id, $key, $publicUrl, $mimeType, 'image', $size, 'Не используется', '2026-04-19 12:00', $originalName, 0);
    }

    public function findByStore(string $storeId, string $fileId): ?\App\FileStorage\Application\Dto\StoreMediaFileView
    {
        return $this->files[$fileId] ?? null;
    }

    public function deleteIfUnused(string $storeId, string $fileId): ?string
    {
        return null;
    }
}

final class SpyUploadImageEntityFlusher implements EntityFlusher
{
    public bool $flushed = false;

    public function flush(): void
    {
        $this->flushed = true;
    }
}

final class StubUploadImageUuidGenerator implements UuidGenerator
{
    public function __construct(private readonly string $uuid)
    {
    }

    public function generate(): string
    {
        return $this->uuid;
    }
}
