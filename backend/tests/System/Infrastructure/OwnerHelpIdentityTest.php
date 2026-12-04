<?php

declare(strict_types=1);

namespace App\Tests\System\Infrastructure;

use App\System\Infrastructure\OwnerHelpIdentity;
use App\Tenant\Application\Dto\StoreSettingsView;
use App\Tests\System\Application\Service\OwnerHelpProgressTest;
use Doctrine\DBAL\Connection;
use PHPUnit\Framework\TestCase;

final class OwnerHelpIdentityTest extends TestCase
{
    public static function settings(): StoreSettingsView
    {
        return new StoreSettingsView('33333333-3333-4333-8333-333333333333', OwnerHelpProgressTest::STORE, 'Store', 'store', '', 'active', 'RUB', 'Asia/Yekaterinburg', null, null, null);
    }

    public function testIdentityComesFromCurrentActiveOwnerRoleAndStoreTenant(): void
    {
        $connection = $this->createMock(Connection::class);
        $connection->expects(self::once())->method('fetchOne')->with(self::callback(static fn (string $sql): bool => str_contains($sql, "u.status = 'active'") && str_contains($sql, "r.code = 'store_owner'") && str_contains($sql, 's.tenant_id = :tenant') && str_contains($sql, 's.id = :store')), ['email' => 'owner@example.test', 'store' => OwnerHelpProgressTest::STORE, 'tenant' => self::settings()->tenantId])->willReturn(OwnerHelpProgressTest::USER);
        self::assertSame(OwnerHelpProgressTest::identity(), (new OwnerHelpIdentity($connection))->resolve(' OWNER@example.test ', self::settings()));
    }

    public function testMissingRoleOrInvalidIdentifierNeverCreatesCallerIdentity(): void
    {
        foreach ([false, 'not-a-uuid'] as $id) {
            $connection = $this->createStub(Connection::class); $connection->method('fetchOne')->willReturn($id);
            self::assertNull((new OwnerHelpIdentity($connection))->resolve('member@example.test', self::settings()));
        }
    }
}
