<?php

declare(strict_types=1);

namespace App\Tenant\Infrastructure\Persistence\Doctrine\Repository;

use App\Tenant\Application\Contracts\StoreRepository;
use App\Tenant\Application\Dto\StoreSettingsView;
use App\Tenant\Infrastructure\Persistence\Doctrine\Entity\Store;
use App\Tenant\Infrastructure\Persistence\Doctrine\Entity\Tenant;
use App\Tenant\Infrastructure\Persistence\Doctrine\Entity\User;
use App\Tenant\Infrastructure\Persistence\Doctrine\Entity\UserRoleAssignment;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\DBAL\LockMode;
use LogicException;

final class DoctrineStoreRepository implements StoreRepository
{
    public function __construct(private readonly EntityManagerInterface $entityManager, private readonly ?\App\Tenant\Infrastructure\Persistence\Doctrine\StoreStarterContent $starterContent = null)
    {
    }

    public function existsByDomain(string $domain): bool
    {
        return $this->entityManager->createQueryBuilder()
            ->select('COUNT(store.id)')
            ->from(Store::class, 'store')
            ->where('store.domain = :domain')
            ->setParameter('domain', $domain)
            ->getQuery()
            ->getSingleScalarResult() > 0;
    }

    public function findSettingsByOwnerEmail(string $email): ?StoreSettingsView
    {
        $store = $this->findStoreByOwnerEmail($email);

        return $store instanceof Store ? $this->toSettingsView($store) : null;
    }

    public function updateSettingsForOwnerEmail(
        string $email,
        string $name,
        ?string $publicDescription,
        ?string $contactEmail,
        ?string $contactPhone,
        ?string $contactCity,
        ?string $contactAddress,
        ?string $sellerLegalName,
        ?string $sellerInn,
        ?string $sellerLegalText,
        ?string $deliveryText,
        ?string $paymentText,
        string $defaultCurrency,
        string $timezone,
        array $themeSettings,
    ): ?StoreSettingsView {
        $store = $this->findStoreByOwnerEmail($email);
        if (!$store instanceof Store) {
            return null;
        }

        $store->updateSettings($name, $publicDescription, $contactEmail, $contactPhone, $defaultCurrency, $timezone);
        $store->updatePublicBusinessData(
            $contactCity,
            $contactAddress,
            $sellerLegalName,
            $sellerInn,
            $sellerLegalText,
            $deliveryText,
            $paymentText,
        );
        $store->updateThemeSettings($themeSettings);

        return $this->toSettingsView($store);
    }

    public function existsByPublicSubdomain(string $publicSubdomain, string $exceptStoreId): bool
    {
        return $this->entityManager->createQueryBuilder()
            ->select('COUNT(store.id)')
            ->from(Store::class, 'store')
            ->where('(store.publicSubdomain = :publicSubdomain OR store.domain = :domain)')
            ->andWhere('store.id != :exceptStoreId')
            ->setParameter('publicSubdomain', $publicSubdomain)
            ->setParameter('domain', $publicSubdomain . '.shopsbox.ru')
            ->setParameter('exceptStoreId', $exceptStoreId)
            ->getQuery()
            ->getSingleScalarResult() > 0;
    }

    public function updatePublicationForOwnerEmail(
        string $email,
        string $ownerName,
        string $publicationEmail,
        string $phone,
        string $publicSubdomain,
        bool $termsAccepted,
    ): ?StoreSettingsView {
        $store = $this->findStoreByOwnerEmail($email);
        if (!$store instanceof Store) {
            return null;
        }

        // Refresh under a row lock so simultaneous submissions cannot replace a pending request.
        $this->entityManager->refresh($store, LockMode::PESSIMISTIC_WRITE);
        if ($store->publicationStatus()==='published' && ($store->themeSettings()['launch_setup']['version'] ?? 0)===3) throw \App\Tenant\Application\Exception\InvalidTenantInput::forField('publication_status','Магазин уже опубликован.');
        $store->updatePublicationRequest($ownerName, $publicationEmail, $phone, $publicSubdomain, $termsAccepted);

        return $this->toSettingsView($store);
    }

    public function persist(
        string $id,
        string $tenantId,
        string $name,
        string $slug,
        string $domain,
        string $status,
        string $defaultCurrency,
        string $timezone,
    ): void
    {
        $tenant = $this->entityManager->getReference(Tenant::class, $tenantId);
        if (!$tenant instanceof Tenant) {
            throw new LogicException('Tenant reference must be a Tenant entity.');
        }

        $store = new Store(
            $id,
            $tenant,
            $name,
            $slug,
            $domain,
            $status,
            $defaultCurrency,
            $timezone,
        );

        $store->updateThemeSettings(\App\Tenant\Application\Service\StoreStylePresets::initialTheme($name));
        $this->entityManager->persist($store);
        $starter = $this->starterContent ?? new \App\Tenant\Infrastructure\Persistence\Doctrine\StoreStarterContent(
            $this->entityManager,
            new \App\FileStorage\Infrastructure\Persistence\Doctrine\Repository\DoctrineMediaFolderRepository($this->entityManager->getConnection()),
        );
        $starter->initialize($store);
    }

    private function findStoreByOwnerEmail(string $email): ?Store
    {
        return $this->entityManager->createQueryBuilder()
            ->select('store')
            ->from(Store::class, 'store')
            ->innerJoin(UserRoleAssignment::class, 'assignment', 'WITH', 'assignment.store = store')
            ->innerJoin(User::class, 'user', 'WITH', 'assignment.user = user')
            ->innerJoin('assignment.role', 'role')
            ->where('user.email = :email')
            ->andWhere('user.status = :activeStatus')
            ->andWhere('assignment.tenant = store.tenant AND user.tenant = store.tenant')
            ->andWhere('role.code = :ownerRole AND role.scope = :storeScope')
            ->setParameter('email', $email)
            ->setParameter('activeStatus', 'active')
            ->setParameter('ownerRole', 'store_owner')
            ->setParameter('storeScope', 'store')
            ->orderBy('store.createdAt', 'ASC')
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();
    }

    private function toSettingsView(Store $store): StoreSettingsView
    {
        return new StoreSettingsView(
            $store->tenant()->id(),
            $store->id(),
            $store->name(),
            $store->slug(),
            $store->domain(),
            $store->status(),
            $store->defaultCurrency(),
            $store->timezone(),
            $store->publicDescription(),
            $store->contactEmail(),
            $store->contactPhone(),
            $store->contactCity(),
            $store->contactAddress(),
            $store->sellerLegalName(),
            $store->sellerInn(),
            $store->sellerLegalText(),
            $store->deliveryText(),
            $store->paymentText(),
            $store->themeSettings(),
            $store->publicationOwnerName(),
            $store->publicationEmail(),
            $store->publicationPhone(),
            $store->publicSubdomain(),
            $store->publicationStatus(),
            $store->publicationTermsAcceptedAt()?->format('Y-m-d H:i'),
            $store->publicationReviewReason(),
            $store->plan(),
            $store->trialStartedAt()?->format('Y-m-d H:i'),
            $store->planExpiresAt()?->format('Y-m-d H:i'),
            $store->trialActive(),
        );
    }
}
