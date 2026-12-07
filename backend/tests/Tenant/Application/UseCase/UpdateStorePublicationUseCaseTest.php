<?php

declare(strict_types=1);

namespace App\Tests\Tenant\Application\UseCase;

use App\Moderation\Application\Contracts\ModerationNotificationRepository;
use App\Tenant\Application\Contracts\EntityFlusher;
use App\Tenant\Application\Contracts\StoreRepository;
use App\Tenant\Application\Dto\StoreSettingsView;
use App\Tenant\Application\Dto\UpdateStorePublicationInput;
use App\Tenant\Application\Exception\InvalidTenantInput;
use App\Tenant\Application\UseCase\UpdateStorePublicationUseCase;
use Doctrine\DBAL\Connection;
use App\Catalog\Application\Contracts\ProductRepository;
use PHPUnit\Framework\TestCase;

final class UpdateStorePublicationUseCaseTest extends TestCase
{
    public function testPendingRequestCannotBeEditedOrNotifiedAgain(): void
    {
        $repository = $this->createMock(StoreRepository::class);
        $repository->method('findSettingsByOwnerEmail')->willReturn($this->settings('pending_review'));
        $repository->expects(self::never())->method('updatePublicationForOwnerEmail');
        $notifications = $this->createMock(ModerationNotificationRepository::class);
        $notifications->expects(self::never())->method('createIfMissing');
        $flusher = $this->createMock(EntityFlusher::class);
        $flusher->expects(self::never())->method('flush');
        $this->expectException(InvalidTenantInput::class);
        $this->expectExceptionMessage('Заявка уже отправлена на проверку.');
        $products = $this->createMock(ProductRepository::class);
        $products->expects(self::never())->method('countPublishedByStore');
        (new UpdateStorePublicationUseCase($repository, $notifications, $flusher, $this->connection(), $products))->execute($this->input());
    }

    public function testRejectedRequestCanBeCorrectedAndSubmitted(): void
    {
        $repository = $this->createMock(StoreRepository::class);
        $repository->method('findSettingsByOwnerEmail')->willReturn($this->settings('rejected'));
        $repository->expects(self::once())->method('updatePublicationForOwnerEmail')->willReturn($this->settings('pending_review'));
        $notifications = $this->createMock(ModerationNotificationRepository::class);
        $notifications->expects(self::once())->method('createIfMissing')->with('store', 'store', 'store_publication');
        $flusher = $this->createMock(EntityFlusher::class);
        $flusher->expects(self::once())->method('flush');
        $products = $this->createMock(ProductRepository::class);
        $products->expects(self::once())->method('countPublishedByStore')->with('store')->willReturn(1);
        $result = (new UpdateStorePublicationUseCase($repository, $notifications, $flusher, $this->connection(), $products))->execute($this->input());
        self::assertSame('pending_review', $result->publicationStatus);
    }

    public function testDraftProductsCannotBypassPublicationRequirement(): void
    {
        $repository = $this->createMock(StoreRepository::class);
        $repository->method('findSettingsByOwnerEmail')->willReturn($this->settings('draft'));
        $repository->expects(self::never())->method('updatePublicationForOwnerEmail');
        $products = $this->createMock(ProductRepository::class);
        $products->expects(self::once())->method('countPublishedByStore')->with('store')->willReturn(0);
        $notifications = $this->createMock(ModerationNotificationRepository::class);
        $notifications->expects(self::never())->method('createIfMissing');
        $flusher = $this->createMock(EntityFlusher::class);
        $flusher->expects(self::never())->method('flush');
        $this->expectException(InvalidTenantInput::class);
        $this->expectExceptionMessage('Сначала опубликуйте хотя бы один товар.');
        (new UpdateStorePublicationUseCase($repository, $notifications, $flusher, $this->connection(), $products))->execute($this->input());
    }

    private function connection(): Connection
    {
        $connection = $this->createMock(Connection::class);
        $connection->expects(self::once())->method('transactional')->willReturnCallback(static fn (callable $work): mixed => $work());
        return $connection;
    }

    private function settings(string $status): StoreSettingsView
    {
        return new StoreSettingsView('tenant', 'store', 'Shop', 'shop', 'shop.test', 'draft', 'RUB', 'UTC', null, null, null, publicationStatus: $status);
    }

    private function input(): UpdateStorePublicationInput
    {
        return new UpdateStorePublicationInput('owner@example.test', 'Owner', 'owner@example.test', '+70000000000', 'test-shop', true);
    }
}
