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

    public function testGuidedPublicationUsesPersistedAccountAndExplicitPublicContactChoice(): void
    {
        foreach ([false,true] as $copyContacts) {
            $current = new StoreSettingsView('tenant','store','Shop','shop','shop.test','draft','RUB','UTC',null,null,null,themeSettings:['launch_setup'=>['version'=>3,'theme'=>'flowers','style'=>'botanical','products'=>false]]);
            $published = new StoreSettingsView(...array_replace(get_object_vars($current),['publicationStatus'=>'published']));
            $repository = $this->createMock(StoreRepository::class);
            $repository->method('findSettingsByOwnerEmail')->willReturn($current);
            $repository->expects(self::once())->method('updatePublicationForOwnerEmail')->with('owner@example.test','Real owner','owner@example.test','+79999999999','test-shop',true)->willReturn($published);
            $repository->expects(self::once())->method('updateSettingsForOwnerEmail')->willReturnCallback(static function (...$args) use ($copyContacts,$published): StoreSettingsView {
                self::assertSame('New shop',$args[1]);
                self::assertSame($copyContacts ? 'owner@example.test' : null,$args[3]);
                self::assertSame($copyContacts ? '+79999999999' : null,$args[4]);
                return $published;
            });
            $connection = $this->connection();
            $connection->method('fetchAssociative')->willReturn(['display_name'=>'Real owner','email'=>'owner@example.test','verified_phone'=>'+79999999999']);
            $products = $this->createMock(ProductRepository::class);$products->expects(self::never())->method('countPublishedByStore');
            $input = new UpdateStorePublicationInput('owner@example.test','Forged owner','forged@example.test','forged','test-shop',true,publishDemoProducts:true,storeName:'New shop',useOwnerContacts:$copyContacts);
            (new UpdateStorePublicationUseCase($repository,$this->createStub(ModerationNotificationRepository::class),$this->createStub(EntityFlusher::class),$connection,$products))->execute($input);
        }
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
