<?php

declare(strict_types=1);

namespace App\Tests\Tenant\Infrastructure\Persistence;

use App\Tenant\Infrastructure\Persistence\Doctrine\Entity\Role;
use App\Tenant\Infrastructure\Persistence\Doctrine\Entity\Store;
use App\Tenant\Infrastructure\Persistence\Doctrine\Repository\DoctrineOwnerRegistrationRepository;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\EntityRepository;
use PHPUnit\Framework\TestCase;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Uid\Uuid;

final class DoctrineOwnerFreeRegistrationTest extends TestCase
{
    public function testRegistrationCreatesFreeWithoutStartingTrial(): void
    {
        $em = $this->createMock(EntityManagerInterface::class);
        $roles = $this->createMock(EntityRepository::class);
        $roles->expects(self::once())->method('findOneBy')->with(['code' => 'store_owner'])
            ->willReturn(new Role(Uuid::v7()->toRfc4122(), 'store_owner', 'Owner', 'store', []));
        $em->method('getRepository')->with(Role::class)->willReturn($roles);
        $store = null;
        $em->expects(self::exactly(4))->method('persist')->willReturnCallback(static function (object $entity) use (&$store): void {
            if ($entity instanceof Store) $store = $entity;
        });
        $hasher = $this->createMock(UserPasswordHasherInterface::class);
        $hasher->expects(self::once())->method('hashPassword')->willReturn('test-hash');
        $em->method('wrapInTransaction')->willReturn([]);
        $starter = new \App\Tenant\Infrastructure\Persistence\Doctrine\StoreStarterContent($em, new \App\FileStorage\Infrastructure\Persistence\Doctrine\Repository\DoctrineMediaFolderRepository($this->createStub(\Doctrine\DBAL\Connection::class)));
        (new DoctrineOwnerRegistrationRepository($em, 'dev_flash', $hasher, $starter))->register(
            Uuid::v7()->toRfc4122(), Uuid::v7()->toRfc4122(), Uuid::v7()->toRfc4122(),
            'QA Owner', 'free@example.test', '+79990000000', 'QA Store', 'qa-free', 'qa-free.shopsbox.ru', 'Asia/Yekaterinburg', 'qa-password',
        );
        self::assertInstanceOf(Store::class, $store);
        self::assertSame('free', $store->plan());
        self::assertNull($store->planExpiresAt());
        self::assertNull($store->trialStartedAt());
        self::assertFalse($store->trialActive());
        self::assertSame(['version'=>3], $store->themeSettings()['launch_setup']);
        self::assertArrayNotHasKey('starter_product_ids', $store->themeSettings());
    }
}
