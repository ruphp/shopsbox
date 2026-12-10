<?php
declare(strict_types=1);
namespace App\Tests\Tenant\Application\Service;

use App\Catalog\Application\Contracts\ProductRepository;
use App\Tenant\Application\Contracts\StoreRepository;
use App\Tenant\Application\Dto\StoreSettingsView;
use App\Tenant\Application\Exception\StoreSettingsAccessDenied;
use App\Tenant\Application\Service\StoreLaunchFlow;
use App\Tenant\Application\UseCase\ShowStoreSettingsUseCase;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use PHPUnit\Framework\TestCase;

final class StoreLaunchFlowTest extends TestCase
{
    private Connection $db;
    private StoreLaunchFlow $flow;
    private int $published = 0;
    private string $publicationStatus = 'pending_review';

    protected function setUp(): void
    {
        $this->db = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        $this->db->executeStatement('CREATE TABLE store_launch_state (store_id TEXT PRIMARY KEY, completed_at TEXT DEFAULT CURRENT_TIMESTAMP NOT NULL, overview_claimed_at TEXT NULL)');
        $stores = $this->createStub(StoreRepository::class);
        $stores->method('findSettingsByOwnerEmail')->willReturnCallback(fn (string $email) => match ($email) {
            'a@example.test' => $this->settings('a'),
            'b@example.test' => $this->settings('b'),
            default => null,
        });
        $products = $this->createStub(ProductRepository::class);
        $products->method('countByStore')->willReturn(1);
        $products->method('countPublishedByStore')->willReturnCallback(fn () => $this->published);
        $this->flow = new StoreLaunchFlow(new ShowStoreSettingsUseCase($stores), $products, $this->db);
    }

    public function testReadingAndPartialCompletionNeverWriteHistoryOrClaimIntro(): void
    {
        self::assertFalse($this->flow->progress('a@example.test')->initialComplete());
        self::assertFalse($this->flow->recordCompleted('a@example.test')->launchCompleted);
        self::assertFalse($this->flow->claimIntro('a@example.test'));
        self::assertSame(0, (int) $this->db->fetchOne('SELECT COUNT(*) FROM store_launch_state'));
    }

    public function testFirstCompletionIsDurableIdempotentAndStoreScoped(): void
    {
        $this->published = 1;
        self::assertTrue($this->flow->progress('a@example.test')->initialComplete());
        self::assertSame(0, (int) $this->db->fetchOne('SELECT COUNT(*) FROM store_launch_state'), 'GET-like reads never write');
        self::assertTrue($this->flow->recordCompleted('a@example.test')->launchCompleted);
        $at = $this->db->fetchOne('SELECT completed_at FROM store_launch_state WHERE store_id=?', ['a']);
        $this->flow->recordCompleted('a@example.test');
        self::assertSame($at, $this->db->fetchOne('SELECT completed_at FROM store_launch_state WHERE store_id=?', ['a']));
        $this->published = 0;
        self::assertTrue($this->flow->progress('a@example.test')->initialComplete());
        self::assertFalse($this->flow->progress('a@example.test')->catalogReady());
        self::assertFalse($this->flow->progress('b@example.test')->initialComplete());
        self::assertSame(1, (int) $this->db->fetchOne('SELECT COUNT(*) FROM store_launch_state'));
    }

    public function testIntroClaimIsOncePerStoreAndDoesNotConsumeAnotherStore(): void
    {
        $this->published = 1;
        self::assertFalse($this->flow->introPending($this->settings('a'), $this->flow->progress('a@example.test')));
        $this->flow->recordCompleted('a@example.test');
        $this->flow->recordCompleted('b@example.test');
        self::assertTrue($this->flow->introPending($this->settings('a'), $this->flow->progress('a@example.test')));
        self::assertTrue($this->flow->claimIntro('a@example.test'));
        self::assertFalse($this->flow->claimIntro('a@example.test'));
        self::assertFalse($this->flow->introPending($this->settings('a'), $this->flow->progress('a@example.test')));
        self::assertTrue($this->flow->claimIntro('b@example.test'));
        self::assertSame(2, (int) $this->db->fetchOne('SELECT COUNT(*) FROM store_launch_state WHERE overview_claimed_at IS NOT NULL'));
    }

    public function testUnknownOwnerCannotClaimAnotherStore(): void
    {
        $this->expectException(StoreSettingsAccessDenied::class);
        $this->flow->claimIntro('missing@example.test');
    }

    public function testPublishedAndRejectedStoresNeverReceivePendingReviewIntro(): void
    {
        $this->published = 1;
        $this->flow->recordCompleted('a@example.test');
        foreach (['published', 'rejected', 'draft'] as $status) {
            $this->publicationStatus = $status;
            self::assertFalse($this->flow->introPending($this->settings('a'), $this->flow->progress('a@example.test')));
            self::assertFalse($this->flow->claimIntro('a@example.test'));
        }
        self::assertNull($this->db->fetchOne('SELECT overview_claimed_at FROM store_launch_state WHERE store_id=?', ['a']));
    }

    private function settings(string $store): StoreSettingsView
    {
        return new StoreSettingsView('tenant-'.$store, $store, 'Shop', 'shop', 'shop.test', 'draft', 'RUB', 'UTC', 'Description', 'owner@example.test', '+70000000000', themeSettings: ['configured' => true], publicationStatus: $this->publicationStatus);
    }

    public function testLaunchGuideClaimUsesAtomicStoreScopedUpdateWithoutCompletionWrite(): void
    {
        $settings = new StoreSettingsView('tenant-a','a','Shop','shop','shop.test','draft','RUB','UTC',null,null,null,themeSettings:['launch_setup'=>['version'=>3]]);
        $stores = $this->createStub(StoreRepository::class);
        $stores->method('findSettingsByOwnerEmail')->willReturn($settings);
        $products = $this->createStub(ProductRepository::class);
        $db = $this->createMock(Connection::class);
        $db->method('fetchOne')->willReturn(false);
        $affected = [1,0];
        $db->expects(self::exactly(2))->method('executeStatement')->willReturnCallback(static function (string $sql, array $params) use (&$affected): int {
            self::assertStringStartsWith('UPDATE stores SET theme_settings=jsonb_set', $sql);
            self::assertStringContainsString("guide_offered_at' IS NULL", $sql);
            self::assertStringContainsString('WHERE id=? AND tenant_id=?', $sql);
            self::assertStringNotContainsString('store_launch_state', $sql);
            self::assertSame(['a','tenant-a'], array_slice($params,1));
            return array_shift($affected);
        });
        $flow = new StoreLaunchFlow(new ShowStoreSettingsUseCase($stores),$products,$db);
        self::assertTrue($flow->claimLaunchGuide('a@example.test'));
        self::assertFalse($flow->claimLaunchGuide('a@example.test'));
        self::assertFalse($flow->launchGuidePending($this->settings('a'),$flow->forSettings($this->settings('a'))));
    }
}
