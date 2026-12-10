<?php

declare(strict_types=1);

namespace App\Tenant\Infrastructure\Persistence\Doctrine\Repository;

use App\Tenant\Application\Contracts\OwnerRegistrationRepository;
use App\Tenant\Application\Dto\RegisterOwnerResult;
use App\Tenant\Infrastructure\Persistence\Doctrine\Entity\Role;
use App\Tenant\Infrastructure\Persistence\Doctrine\Entity\Store;
use App\Tenant\Infrastructure\Persistence\Doctrine\Entity\Tenant;
use App\Tenant\Infrastructure\Persistence\Doctrine\Entity\User;
use App\Tenant\Infrastructure\Persistence\Doctrine\Entity\UserRoleAssignment;
use Doctrine\ORM\EntityManagerInterface;
use LogicException;
use Symfony\Component\Uid\Uuid;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

final readonly class DoctrineOwnerRegistrationRepository implements OwnerRegistrationRepository
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private string $phoneVerificationProvider,
        private UserPasswordHasherInterface $passwordHasher,
        private \App\Tenant\Infrastructure\Persistence\Doctrine\StoreStarterContent $starterContent,
    ) {
    }

    public function emailExists(string $email): bool
    {
        return $this->entityManager->getRepository(User::class)->findOneBy(['email' => $email]) instanceof User;
    }

    public function phoneExists(string $phone): bool
    {
        return $this->entityManager->getRepository(User::class)->findOneBy(['verifiedPhone' => $phone]) instanceof User;
    }

    public function storeSlugExists(string $slug): bool
    {
        return $this->entityManager->getRepository(Store::class)->findOneBy(['slug' => $slug]) instanceof Store;
    }

    public function storeDomainExists(string $domain): bool
    {
        $subdomain = str_ends_with($domain, '.shopsbox.ru') ? substr($domain, 0, -strlen('.shopsbox.ru')) : null;

        return (int) $this->entityManager->createQueryBuilder()
            ->select('COUNT(store.id)')
            ->from(Store::class, 'store')
            ->where('store.domain = :domain OR store.publicSubdomain = :subdomain')
            ->setParameter('domain', $domain)
            ->setParameter('subdomain', $subdomain)
            ->getQuery()
            ->getSingleScalarResult() > 0;
    }

    public function register(
        string $tenantId,
        string $storeId,
        string $userId,
        string $ownerName,
        string $email,
        string $phone,
        string $storeName,
        string $storeSlug,
        string $storeDomain,
        string $timezone,
        string $password,
        array $initialSettings = [],
    ): RegisterOwnerResult {
        $tenant = new Tenant($tenantId, $storeName, 'active', $email);
        $store = new Store($storeId, $tenant, $storeName, $storeSlug, $storeDomain, 'draft', 'RUB', $timezone);
        $store->updateThemeSettings(\App\Tenant\Application\Service\StoreStylePresets::initialTheme($storeName));
        $store->updateSettings($storeName, $initialSettings['description'] ?? null, $email, $phone, 'RUB', $timezone);
        $store->updatePublicBusinessData($initialSettings['city'] ?? null, $initialSettings['address'] ?? null,
            $initialSettings['seller'] ?? null, $initialSettings['inn'] ?? null, null,
            $initialSettings['delivery'] ?? null, $initialSettings['payment'] ?? null);

        $user = new User($userId, $tenant, $email, $ownerName, 'active', false);
        $user->setPasswordHash($this->passwordHasher->hashPassword($user, $password));
        $user->confirmPhone($phone, null, null, $this->phoneVerificationProvider);

        $role = $this->entityManager->getRepository(Role::class)->findOneBy(['code' => 'store_owner']);
        if (!$role instanceof Role) {
            throw new LogicException('Role store_owner must exist before owner registration.');
        }

        $this->entityManager->persist($tenant);
        $this->entityManager->persist($store);
        $this->entityManager->persist($user);
        $this->entityManager->persist(new UserRoleAssignment(Uuid::v7()->toRfc4122(), $user, $role, $tenant, $store));
        $this->starterContent->initialize($store);
        if ($initialSettings['account_saved'] ?? false) {
            $theme = $store->themeSettings();
            $theme['launch_setup']['account_saved'] = true;
            $store->updateThemeSettings($theme);
        }
        if (!empty($initialSettings['description'])) {
            $theme = $store->themeSettings();
            $theme['launch_setup']['details_saved'] = true;
            $store->updateThemeSettings($theme);
        }

        return new RegisterOwnerResult($tenantId, $storeId, $userId, $email);
    }
}
