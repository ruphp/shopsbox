<?php
declare(strict_types=1);
namespace App\Tenant\Infrastructure\Persistence\Doctrine;

use App\Moderation\Application\Contracts\ModerationNotificationRepository;
use App\Tenant\Infrastructure\Persistence\Doctrine\Entity\Store;
use Doctrine\ORM\EntityManagerInterface;

final readonly class StoreIndexing
{
    public function __construct(private EntityManagerInterface $em, private ModerationNotificationRepository $notifications) {}

    public function request(string $storeId, string $tenantId): void
    {
        $this->em->getConnection()->transactional(function () use ($storeId, $tenantId): void {
            $store = $this->em->find(Store::class, $storeId);
            if (!$store instanceof Store || $store->tenant()->id() !== $tenantId) throw new \InvalidArgumentException('Магазин недоступен.');
            $this->em->refresh($store, \Doctrine\DBAL\LockMode::PESSIMISTIC_WRITE);
            if ($store->status() !== 'active' || $store->publicationStatus() !== 'published') throw new \InvalidArgumentException('Сначала опубликуйте магазин.');
            $theme = $store->themeSettings();
            if (($theme['launch_setup']['version'] ?? 0) !== 3) throw new \InvalidArgumentException('Этот сценарий доступен новому магазину.');
            if (in_array($theme['indexing']['status'] ?? '', ['pending','approved'], true)) return;
            $theme['indexing'] = ['status'=>'pending','requested_at'=>gmdate(DATE_ATOM)];
            $store->updateThemeSettings($theme);
            $this->notifications->createIfMissing('store', $storeId, 'store_indexing');
            $this->em->flush();
        });
    }
}
