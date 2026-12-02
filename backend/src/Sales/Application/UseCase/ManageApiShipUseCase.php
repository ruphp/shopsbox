<?php

declare(strict_types=1);

namespace App\Sales\Application\UseCase;

use App\Sales\Application\Contracts\CredentialCipher;
use App\Sales\Application\Contracts\ShippingConnectionRepository;
use App\Sales\Application\Contracts\ShippingGateway;
use App\Sales\Application\Dto\ShippingCredentials;
use App\Sales\Application\Exception\ShippingUnavailable;
use App\Sales\Domain\ShippingMode;
use App\Sales\Domain\ShippingRateRequest;
use InvalidArgumentException;
use SensitiveParameter;

final readonly class ManageApiShipUseCase
{
    public function __construct(
        private ShippingConnectionRepository $connections,
        private ShippingGateway $gateway,
        private CredentialCipher $cipher,
    ) {
    }

    public function show(string $email, string $storeId, ShippingMode $mode): array
    {
        $connection = $this->connections->findForOwner($email, $storeId, $mode);

        return ['storageReady' => $this->cipher->configured(), 'connection' => $connection?->view()];
    }

    public function connect(string $email, string $storeId, ShippingMode $mode, #[SensitiveParameter] string $token, string $expectedRevision): void
    {
        $stored = $this->connections->findForOwner($email, $storeId, $mode);
        if (($stored?->revision ?? '') !== $expectedRevision) {
            throw new ShippingUnavailable('connection_changed', 'Подключение уже изменено. Обновите страницу.');
        }
        if (!$this->cipher->configured()) {
            throw new ShippingUnavailable('key_missing', 'Защищенное хранилище не настроено. Обратитесь в поддержку ShopsBox.');
        }
        if ($mode === ShippingMode::Test && $token !== '') {
            throw new InvalidArgumentException('Тестовый контур использует только общедоступный демо-аккаунт. Не указывайте здесь боевой ключ.');
        }
        $usingStored = $mode === ShippingMode::Live && trim($token) === '';
        $credentials = $mode === ShippingMode::Test
            ? $this->gateway->demoCredentials()
            : new ShippingCredentials($mode, $usingStored
                ? ($stored === null ? '' : $this->cipher->decrypt($stored->encryptedToken(), $this->context($storeId, $mode)))
                : trim($token));
        try {
            $providers = $this->gateway->connections($credentials);
        } catch (ShippingUnavailable $exception) {
            if ($usingStored && $stored !== null) {
                $this->connections->markFailed($email, $storeId, $mode, $stored->revision, $exception->reason);
            }
            throw $exception;
        }
        $encrypted = $this->cipher->encrypt($credentials->token(), $this->context($storeId, $mode));
        $this->connections->saveVerified($email, $storeId, $mode, $encrypted, $providers, $expectedRevision);
    }

    public function calculate(string $email, string $storeId, ShippingMode $mode, ShippingRateRequest $request): array
    {
        if ($mode === ShippingMode::Test && ($request->fromAddress !== ShippingRateRequest::DEMO_FROM || $request->toAddress !== ShippingRateRequest::DEMO_TO)) {
            throw new InvalidArgumentException('В общем тестовом аккаунте разрешены только демонстрационные адреса. Реальные данные используйте в собственном боевом кабинете.');
        }
        return $this->gateway->calculate($this->credentials($email, $storeId, $mode), $request);
    }

    public function points(string $email, string $storeId, ShippingMode $mode, string $city, string $provider): array
    {
        $connection = $this->connections->findForOwner($email, $storeId, $mode);
        if ($connection === null || !in_array($provider, array_column($connection->providers, 'provider'), true)) {
            throw new InvalidArgumentException('Выберите службу из проверенного подключения ApiShip.');
        }

        return $this->gateway->points($this->credentials($email, $storeId, $mode), trim($city), $provider);
    }

    public function disconnect(string $email, string $storeId, ShippingMode $mode, string $revision): void
    {
        $stored = $this->connections->findForOwner($email, $storeId, $mode);
        if ($stored === null || $stored->revision !== $revision) {
            throw new ShippingUnavailable('connection_changed', 'Подключение уже изменено. Обновите страницу.');
        }
        $this->connections->disconnect($email, $storeId, $mode, $revision);
    }

    private function credentials(string $email, string $storeId, ShippingMode $mode): ShippingCredentials
    {
        $stored = $this->connections->findForOwner($email, $storeId, $mode);
        if ($stored === null || $stored->status !== 'verified') {
            throw new ShippingUnavailable('not_connected', 'Сначала проверьте подключение ApiShip.');
        }
        $this->connections->claimRequest($email, $storeId, $mode, $stored->revision);

        return new ShippingCredentials($mode, $this->cipher->decrypt($stored->encryptedToken(), $this->context($storeId, $mode)));
    }

    private function context(string $storeId, ShippingMode $mode): string
    {
        return 'shopsbox:shipping:apiship:' . $storeId . ':' . $mode->value;
    }
}
