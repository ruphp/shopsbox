<?php

declare(strict_types=1);

namespace App\Tests\Sales\Application\UseCase;

use App\Sales\Application\Contracts\CredentialCipher;
use App\Sales\Application\Contracts\ShippingConnectionRepository;
use App\Sales\Application\Contracts\ShippingGateway;
use App\Sales\Application\Dto\StoredShippingConnection;
use App\Sales\Application\Exception\ShippingUnavailable;
use App\Sales\Application\UseCase\ManageApiShipUseCase;
use App\Sales\Domain\ShippingMode;
use App\Sales\Domain\ShippingRateRequest;
use App\Sales\Application\Dto\ShippingCredentials;
use App\Tenant\Application\Exception\StoreSettingsAccessDenied;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class ManageApiShipUseCaseTest extends TestCase
{
    public function testVerifiedCredentialsAreEncryptedBeforeScopedPersistence(): void
    {
        $repository = $this->createMock(ShippingConnectionRepository::class);
        $repository->expects(self::once())->method('findForOwner')->with('owner', 'store-a', ShippingMode::Live)->willReturn(null);
        $repository->expects(self::once())->method('saveVerified')->with('owner', 'store-a', ShippingMode::Live, 'encrypted', [['id' => '1', 'provider' => 'cdek']], '');
        $gateway = $this->createMock(ShippingGateway::class);
        $gateway->expects(self::once())->method('connections')->willReturn([['id' => '1', 'provider' => 'cdek']]);
        $cipher = $this->createMock(CredentialCipher::class);
        $cipher->expects(self::once())->method('configured')->willReturn(true);
        $cipher->expects(self::once())->method('encrypt')->with('test-live-secret', 'shopsbox:shipping:apiship:store-a:live')->willReturn('encrypted');

        (new ManageApiShipUseCase($repository, $gateway, $cipher))->connect('owner', 'store-a', ShippingMode::Live, 'test-live-secret', '');
    }

    public function testUnverifiedReplacementDoesNotOverwriteWorkingCredential(): void
    {
        $repository = $this->createMock(ShippingConnectionRepository::class);
        $repository->expects(self::once())->method('findForOwner')->willReturn($this->stored());
        $repository->expects(self::never())->method('saveVerified');
        $repository->expects(self::never())->method('markFailed');
        $gateway = $this->createStub(ShippingGateway::class);
        $gateway->method('connections')->willThrowException(new ShippingUnavailable('unauthorized', 'Access rejected.'));

        $this->expectException(ShippingUnavailable::class);
        (new ManageApiShipUseCase($repository, $gateway, $this->cipher()))->connect('owner', 'store-a', ShippingMode::Live, 'new-invalid-secret', 'revision-a');
    }

    public function testFailedRecheckMarksOnlyExpectedStoredRevision(): void
    {
        $repository = $this->createMock(ShippingConnectionRepository::class);
        $repository->expects(self::once())->method('findForOwner')->willReturn($this->stored());
        $repository->expects(self::once())->method('markFailed')->with('owner', 'store-a', ShippingMode::Live, 'revision-a', 'unauthorized');
        $gateway = $this->createStub(ShippingGateway::class);
        $gateway->method('connections')->willThrowException(new ShippingUnavailable('unauthorized', 'Access rejected.'));

        $this->expectException(ShippingUnavailable::class);
        (new ManageApiShipUseCase($repository, $gateway, $this->cipher()))->connect('owner', 'store-a', ShippingMode::Live, '', 'revision-a');
    }

    public function testTestModeRejectsAnySuppliedLiveKeyBeforeNetwork(): void
    {
        $repository = $this->createStub(ShippingConnectionRepository::class);
        $repository->method('findForOwner')->willReturn(null);
        $gateway = $this->createMock(ShippingGateway::class);
        $gateway->expects(self::never())->method('demoCredentials');
        $gateway->expects(self::never())->method('connections');

        $this->expectException(InvalidArgumentException::class);
        (new ManageApiShipUseCase($repository, $gateway, $this->cipher()))->connect('owner', 'store-a', ShippingMode::Test, 'live-secret-must-not-leak', '');
    }

    public function testPublicDemoModeUsesOnlyGatewayIssuedDemoCredential(): void
    {
        $repository = $this->createMock(ShippingConnectionRepository::class);
        $repository->expects(self::once())->method('findForOwner')->with('owner', 'store-a', ShippingMode::Test)->willReturn(null);
        $repository->expects(self::once())->method('saveVerified')->with('owner', 'store-a', ShippingMode::Test, 'encrypted', [], '');
        $gateway = $this->createMock(ShippingGateway::class);
        $credential = new ShippingCredentials(ShippingMode::Test, 'public-demo-token');
        $gateway->expects(self::once())->method('demoCredentials')->willReturn($credential);
        $gateway->expects(self::once())->method('connections')->with($credential)->willReturn([]);

        (new ManageApiShipUseCase($repository, $gateway, $this->cipher()))->connect('owner', 'store-a', ShippingMode::Test, '', '');
    }

    public function testMissingEncryptionKeyBlocksConnectBeforeNetwork(): void
    {
        $repository = $this->createStub(ShippingConnectionRepository::class);
        $repository->method('findForOwner')->willReturn(null);
        $cipher = $this->createStub(CredentialCipher::class);
        $cipher->method('configured')->willReturn(false);
        $gateway = $this->createMock(ShippingGateway::class);
        $gateway->expects(self::never())->method('demoCredentials');
        $this->expectException(ShippingUnavailable::class);

        (new ManageApiShipUseCase($repository, $gateway, $cipher))->connect('owner', 'store-a', ShippingMode::Test, '', '');
    }

    public function testStaleFormDoesNotSendOldCredential(): void
    {
        $repository = $this->createStub(ShippingConnectionRepository::class);
        $repository->method('findForOwner')->willReturn($this->stored());
        $gateway = $this->createMock(ShippingGateway::class);
        $gateway->expects(self::never())->method('connections');
        $this->expectException(ShippingUnavailable::class);

        (new ManageApiShipUseCase($repository, $gateway, $this->cipher()))->connect('owner', 'store-a', ShippingMode::Live, 'stale-secret', 'old-revision');
    }

    public function testForeignStoreCannotTriggerNetworkRequest(): void
    {
        $repository = $this->createStub(ShippingConnectionRepository::class);
        $repository->method('findForOwner')->willThrowException(new StoreSettingsAccessDenied('Denied'));
        $gateway = $this->createMock(ShippingGateway::class);
        $gateway->expects(self::never())->method('connections');
        $this->expectException(StoreSettingsAccessDenied::class);

        (new ManageApiShipUseCase($repository, $gateway, $this->cipher()))->connect('owner', 'foreign-store', ShippingMode::Live, 'test-live-secret', '');
    }

    public function testStatusViewDoesNotContainEncryptedOrDecryptedSecrets(): void
    {
        $repository = $this->createStub(ShippingConnectionRepository::class);
        $repository->method('findForOwner')->willReturn($this->stored());
        $view = (new ManageApiShipUseCase($repository, $this->createStub(ShippingGateway::class), $this->cipher()))->show('owner', 'store-a', ShippingMode::Live);

        self::assertStringNotContainsString('encrypted-value', json_encode($view));
        self::assertStringNotContainsString('test-live-secret', json_encode($view));
        self::assertStringNotContainsString('test-live-secret', print_r(new ShippingCredentials(ShippingMode::Live, 'test-live-secret'), true));
    }

    public function testDemoCalculatorCannotSendPersonalAddresses(): void
    {
        $gateway = $this->createMock(ShippingGateway::class);
        $gateway->expects(self::never())->method('calculate');
        $this->expectException(InvalidArgumentException::class);

        (new ManageApiShipUseCase($this->createStub(ShippingConnectionRepository::class), $gateway, $this->cipher()))
            ->calculate('owner', 'store-a', ShippingMode::Test, new ShippingRateRequest('Private address 1', 'Private address 2', 1000, 20, 15, 10, 0));
    }

    public function testTamperedDisconnectRevisionNeverReachesDelete(): void
    {
        $repository = $this->createMock(ShippingConnectionRepository::class);
        $repository->expects(self::once())->method('findForOwner')->willReturn($this->stored());
        $repository->expects(self::never())->method('disconnect');
        $this->expectException(ShippingUnavailable::class);

        (new ManageApiShipUseCase($repository, $this->createStub(ShippingGateway::class), $this->cipher()))->disconnect('owner', 'store-a', ShippingMode::Live, 'invalid-revision');
    }

    private function stored(): StoredShippingConnection
    {
        return new StoredShippingConnection(ShippingMode::Live, 'revision-a', 'encrypted-value', [], 'verified', null, null);
    }

    private function cipher(): CredentialCipher
    {
        $cipher = $this->createStub(CredentialCipher::class);
        $cipher->method('configured')->willReturn(true);
        $cipher->method('encrypt')->willReturn('encrypted');
        $cipher->method('decrypt')->willReturn('test-live-secret');

        return $cipher;
    }
}
