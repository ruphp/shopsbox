<?php

declare(strict_types=1);

namespace App\Tenant\Application\UseCase;

use App\Moderation\Application\Contracts\ModerationNotificationRepository;
use App\Tenant\Application\Contracts\EntityFlusher;
use App\Tenant\Application\Contracts\StoreRepository;
use App\Tenant\Application\Dto\StoreSettingsView;
use App\Tenant\Application\Dto\UpdateStorePublicationInput;
use App\Tenant\Application\Exception\InvalidTenantInput;
use App\Tenant\Application\Exception\StoreSettingsAccessDenied;
use Doctrine\DBAL\Connection;
use App\Catalog\Application\Contracts\ProductRepository;

final readonly class UpdateStorePublicationUseCase
{
    private const RESERVED_SUBDOMAINS = [
        'www', 'api', 'admin', 'app', 'static', 'assets', 'cdn', 'mail', 'smtp', 'ftp',
        'support', 'help', 'billing', 'status', 'demo', 'shopsbox',
    ];

    public function __construct(
        private StoreRepository $storeRepository,
        private ModerationNotificationRepository $moderationNotifications,
        private EntityFlusher $entityFlusher,
        private Connection $connection,
        private ProductRepository $products,
    ) {
    }

    public function execute(UpdateStorePublicationInput $input): StoreSettingsView
    {
        return $this->connection->transactional(fn (): StoreSettingsView => $this->submit($input));
    }

    private function submit(UpdateStorePublicationInput $input): StoreSettingsView
    {
        $current = $this->storeRepository->findSettingsByOwnerEmail(strtolower(trim($input->ownerEmail)));
        if (!$current instanceof StoreSettingsView) {
            throw new StoreSettingsAccessDenied('Настройки магазина недоступны для этой учётной записи.');
        }
        if ($current->publicationStatus === 'pending_review') {
            throw InvalidTenantInput::forField('publication_status', 'Заявка уже отправлена на проверку. Изменить её можно после решения модератора.');
        }
        if ($this->products->countPublishedByStore($current->storeId) < 1) {
            throw InvalidTenantInput::forField('products', 'Сначала опубликуйте хотя бы один товар. Откройте его карточку и нажмите «Опубликовать». Черновики и товары в архиве не учитываются.');
        }

        $ownerName = trim($input->ownerName);
        $email = strtolower(trim($input->email));
        $phone = trim($input->phone);
        $subdomain = strtolower(trim($input->publicSubdomain));

        if ($ownerName === '' || strlen($ownerName) > 120) {
            throw InvalidTenantInput::forField('owner_name', 'Укажите имя владельца, от 1 до 120 символов.');
        }

        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw InvalidTenantInput::forField('publication_email', 'Укажите корректный email для связи по публикации.');
        }

        if ($phone === '' || strlen($phone) > 40) {
            throw InvalidTenantInput::forField('publication_phone', 'Укажите контактный телефон для публикации.');
        }

        if (!$this->validSubdomain($subdomain)) {
            throw InvalidTenantInput::forField('public_subdomain', 'Поддомен должен содержать от 3 до 40 латинских букв, цифр или дефисов.');
        }

        if (in_array($subdomain, self::RESERVED_SUBDOMAINS, true)) {
            throw InvalidTenantInput::forField('public_subdomain', 'Этот поддомен зарезервирован. Выберите другой.');
        }

        if ($this->storeRepository->existsByPublicSubdomain($subdomain, $current->storeId)) {
            throw InvalidTenantInput::forField('public_subdomain', 'Этот поддомен уже занят. Выберите другой.');
        }

        if (!$input->termsAccepted) {
            throw InvalidTenantInput::forField('terms', 'Подтвердите согласие с условиями публикации.');
        }

        $updated = $this->storeRepository->updatePublicationForOwnerEmail(
            strtolower(trim($input->ownerEmail)),
            $ownerName,
            $email,
            $phone,
            $subdomain,
            true,
        );

        if (!$updated instanceof StoreSettingsView) {
            throw new StoreSettingsAccessDenied('Настройки магазина недоступны для этой учётной записи.');
        }

        $this->moderationNotifications->createIfMissing(
            'store',
            $updated->storeId,
            'store_publication',
        );
        $this->entityFlusher->flush();

        return $updated;
    }

    private function validSubdomain(string $value): bool
    {
        return preg_match('/^[a-z0-9](?:[a-z0-9-]{1,38}[a-z0-9])$/', $value) === 1;
    }
}
