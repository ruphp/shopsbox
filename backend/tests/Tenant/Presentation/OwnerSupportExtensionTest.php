<?php

declare(strict_types=1);

namespace App\Tests\Tenant\Presentation;

use App\Tenant\Application\Contracts\StoreRepository;
use App\Tenant\Application\Dto\StoreSettingsView;
use App\Tenant\Presentation\Twig\OwnerSupportExtension;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;


final class OwnerSupportExtensionTest extends TestCase
{
    public function testMissingGuestAndPublicRequestsNeverQueryIdentity(): void
    {
        $requests = new RequestStack();
        $stores = $this->createMock(StoreRepository::class);
        $stores->expects(self::never())->method('findSettingsByOwnerEmail');
        $db = $this->createMock(Connection::class);
        $db->expects(self::never())->method('fetchAssociative');
        $extension = new OwnerSupportExtension($requests, $stores, $db);
        self::assertNull($extension->profile());
        foreach ([['/owner', null], ['/owner', 'not-an-email'], ['/', 'a@example.test'], ['/auth/login', 'a@example.test'], ['/s/shop', 'a@example.test'], ['/owner-evil', 'a@example.test']] as [$path, $email]) {
            $requests->push($this->request($path, $email));
            self::assertNull($extension->profile());
            $requests->pop();
        }
    }

    public function testOnlyPersistedActiveOwnerEmailIsReturnedWithoutFormOrQueryData(): void
    {
        $requests = new RequestStack();
        $request = $this->request('/owner/products/new?email=query@example.test', 'a@example.test');
        $request->request->set('email', 'form@example.test');
        $request->request->set('phone', '+70000000001');
        $request->attributes->set('settings', $this->settings('b', 'tenant-b'));
        $requests->push($request);
        $extension = new OwnerSupportExtension($requests, $this->repository(), $this->database());
        $profile = $extension->profile();
        self::assertSame(['id', 'email', 'name', 'phone', 'context'], array_keys($profile));
        self::assertSame('a', $profile['id']);
        self::assertSame('a@example.test', $profile['email']);
        self::assertSame('Account a', $profile['name']);
        self::assertSame('+79991234567', $profile['phone']);
        self::assertSame(hash('sha256', 'shopsbox-support:v1:a:tenant-a:a'), $profile['context']);
        self::assertSame('owner_support_profile', $extension->getFunctions()[0]->getName());
    }

    public function testForeignStoreInactiveAccountAndWrongRoleExposeNothing(): void
    {
        $requests = new RequestStack();
        $stores = $this->createStub(StoreRepository::class);
        $stores->method('findSettingsByOwnerEmail')->willReturn($this->settings('b', 'tenant-b'));
        $extension = new OwnerSupportExtension($requests, $stores, $this->database());
        foreach (['a@example.test', 'inactive@example.test', 'moderator@example.test', 'missing@example.test'] as $email) {
            $requests->push($this->request('/owner', $email));
            self::assertNull($extension->profile());
            $requests->pop();
        }
    }

    public function testAccountSwitchDoesNotReusePreviousEmail(): void
    {
        $requests = new RequestStack();
        $extension = new OwnerSupportExtension($requests, $this->repository(), $this->database());
        $contexts = [];
        foreach (['a@example.test', 'b@example.test', 'a@example.test'] as $email) {
            $requests->push($this->request('/owner/store/publication', $email));
            $profile = $extension->profile();
            self::assertSame($email, $profile['email']);
            $contexts[] = $profile['context'];
            $requests->pop();
        }
        self::assertNotSame($contexts[0], $contexts[1]);
        self::assertSame($contexts[0], $contexts[2]);
    }

    public function testSameOwnerDifferentAuthorizedStoreHasSeparateOpaqueContext(): void
    {
        $requests = new RequestStack();
        $requests->push($this->request('/owner', 'a@example.test'));
        $stores = $this->createStub(StoreRepository::class);
        $stores->method('findSettingsByOwnerEmail')->willReturn($this->settings('a', 'tenant-a'), $this->settings('a2', 'tenant-a'));
        $db = $this->database();
        $db->insert('stores', ['id' => 'a2', 'tenant_id' => 'tenant-a']);
        $db->insert('user_roles', ['user_id' => 'a', 'tenant_id' => 'tenant-a', 'role_id' => 'owner', 'store_id' => 'a2']);
        $extension = new OwnerSupportExtension($requests, $stores, $db);
        $first = $extension->profile();
        $second = $extension->profile();
        self::assertSame($first['email'], $second['email']);
        self::assertNotSame($first['context'], $second['context']);
        self::assertMatchesRegularExpression('/^[a-f0-9]{64}$/', $second['context']);
    }

    public function testMissingOrUnverifiedPhoneIsNotReplacedByStoreOrSubmittedContact(): void
    {
        $requests = new RequestStack();
        $request = $this->request('/owner?phone=+70000000002', 'b@example.test');
        $request->request->set('phone', '+70000000003');
        $requests->push($request);
        $db = $this->database();
        $extension = new OwnerSupportExtension($requests, $this->repository(), $db);
        self::assertNull($extension->profile()['phone']);
        $db->executeStatement("UPDATE users SET verified_phone='+79990000000',phone_verified_at=NULL WHERE id='b'");
        self::assertNull($extension->profile()['phone']);
        $db->executeStatement("UPDATE users SET verified_phone=NULL,phone_verified_at='2026-12-07 10:00:00' WHERE id='b'");
        self::assertNull($extension->profile()['phone']);
    }

    public function testResponseWithPrivateProfileCannotBeSharedOrStored(): void
    {
        $requests = new RequestStack();
        $request = $this->request('/owner', 'a@example.test');
        $requests->push($request);
        $extension = new OwnerSupportExtension($requests, $this->repository(), $this->database());
        self::assertNotNull($extension->profile());
        $response = new \Symfony\Component\HttpFoundation\Response('private');
        $response->setPublic();
        $response->setVary('Accept-Encoding');
        $event = new \Symfony\Component\HttpKernel\Event\ResponseEvent($this->createStub(\Symfony\Component\HttpKernel\HttpKernelInterface::class), $request, \Symfony\Component\HttpKernel\HttpKernelInterface::MAIN_REQUEST, $response);
        $extension->protectProfileResponse($event);
        self::assertTrue($response->headers->hasCacheControlDirective('private'));
        self::assertTrue($response->headers->hasCacheControlDirective('no-store'));
        self::assertContains('Cookie', $response->getVary());
        self::assertContains('Accept-Encoding', $response->getVary());
    }

    private function request(string $url, ?string $email): Request
    {
        $request = Request::create($url);
        $request->setSession(new Session(new MockArraySessionStorage()));
        if ($email !== null) $request->getSession()->set('shopsbox_auth_email', $email);
        return $request;
    }

    private function repository(): StoreRepository
    {
        $stores = $this->createStub(StoreRepository::class);
        $stores->method('findSettingsByOwnerEmail')->willReturnCallback(fn (string $email) => $email === 'a@example.test' ? $this->settings('a', 'tenant-a') : ($email === 'b@example.test' ? $this->settings('b', 'tenant-b') : null));
        return $stores;
    }

    private function settings(string $store, string $tenant): StoreSettingsView
    {
        return new StoreSettingsView($tenant, $store, 'Shop', 'shop', 'shop.test', 'draft', 'RUB', 'UTC', null, 'public-contact@example.test', '+70000000000');
    }

    private function database(): Connection
    {
        $db = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        $db->executeStatement('CREATE TABLE users(id TEXT,tenant_id TEXT,email TEXT,display_name TEXT,status TEXT,verified_phone TEXT,phone_verified_at TEXT)');
        $db->executeStatement('CREATE TABLE stores(id TEXT,tenant_id TEXT)');
        $db->executeStatement('CREATE TABLE roles(id TEXT,code TEXT,scope TEXT)');
        $db->executeStatement('CREATE TABLE user_roles(user_id TEXT,tenant_id TEXT,role_id TEXT,store_id TEXT)');
        $db->executeStatement("INSERT INTO stores VALUES ('a','tenant-a'),('b','tenant-b')");
        $db->executeStatement("INSERT INTO roles VALUES ('owner','store_owner','store'),('moderator','moderator','platform')");
        foreach ([['a','tenant-a','active','owner','a'],['b','tenant-b','active','owner','b'],['inactive','tenant-b','inactive','owner','b'],['moderator','tenant-b','active','moderator','b']] as [$id,$tenant,$status,$role,$store]) {
            $db->insert('users', ['id' => $id, 'tenant_id' => $tenant, 'email' => $id.'@example.test', 'display_name' => 'Account '.$id, 'status' => $status]);
            $db->insert('user_roles', ['user_id' => $id, 'tenant_id' => $tenant, 'role_id' => $role, 'store_id' => $store]);
        }
        $db->executeStatement("UPDATE users SET verified_phone='+79991234567',phone_verified_at='2026-12-07 10:00:00' WHERE id='a'");
        return $db;
    }
}
