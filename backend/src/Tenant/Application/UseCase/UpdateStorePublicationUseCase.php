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
        private ?\App\Tenant\Infrastructure\Persistence\Doctrine\StoreStarterContent $starterContent = null,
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
        $guided = ($current->themeSettings['launch_setup']['version'] ?? 0) === 3;
        if ($guided && $current->publicationStatus === 'published') return $current;
        if ($guided && (!\App\Tenant\Application\Dto\StoreLaunchProgress::fromSettings($current, 0)->detailsReady
            || !isset($current->themeSettings['launch_setup']['theme'], $current->themeSettings['launch_setup']['style']))) {
            throw InvalidTenantInput::forField('setup', 'Сначала заполните данные магазина и выберите тематику со стилем.');
        }
        if (!$guided && $this->products->countPublishedByStore($current->storeId) < 1) {
            throw InvalidTenantInput::forField('products', 'Сначала опубликуйте хотя бы один товар. Откройте его карточку и нажмите «Опубликовать». Черновики и товары в архиве не учитываются.');
        }

        $ownerName = trim($input->ownerName);
        $email = strtolower(trim($input->email));
        $phone = trim($input->phone);
        $subdomain = strtolower(trim($input->publicSubdomain));

        if ($guided) {
            $account = $this->connection->fetchAssociative("SELECT display_name,email,verified_phone FROM users WHERE email=? AND tenant_id=? AND status='active' AND phone_verified_at IS NOT NULL",[$input->ownerEmail,$current->tenantId]);
            if (!$account) throw new StoreSettingsAccessDenied('Аккаунт владельца недоступен.');
            $ownerName = $account['display_name'];$email = $account['email'];$phone = $account['verified_phone'];
            if (trim($input->storeName)==='' || mb_strlen(trim($input->storeName))>160) throw InvalidTenantInput::forField('store_name','Укажите название магазина, до 160 символов.');
            if (mb_strlen($input->publicDescription ?? '')>1000) throw InvalidTenantInput::forField('public_description','Описание должно быть не длиннее 1000 символов.');
        }

        if ($ownerName === '' || mb_strlen($ownerName) > 120) {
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

        if ($guided && $input->publishDemoProducts && $current->publicationStatus === 'draft') {
            if ($this->starterContent === null) throw new \LogicException('Demo publication service unavailable.');
            $this->starterContent->setDemoVisible($current->storeId, $current->tenantId, true);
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

        if ($guided) {
            $updated = $this->storeRepository->updateSettingsForOwnerEmail($input->ownerEmail,trim($input->storeName),trim($input->publicDescription ?? '') ?: null,
                $input->useOwnerContacts ? $email : null,$input->useOwnerContacts ? $phone : null,
                $updated->contactCity,$updated->contactAddress,$updated->sellerLegalName,$updated->sellerInn,$updated->sellerLegalText,$updated->deliveryText,$updated->paymentText,
                $updated->defaultCurrency,$updated->timezone,$updated->themeSettings);
            if (!$updated) throw new StoreSettingsAccessDenied('Магазин недоступен.');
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
