<?php
declare(strict_types=1);
namespace App\Tenant\Application\Service;

use App\Catalog\Application\Contracts\ProductRepository;
use App\Tenant\Application\Dto\StoreLaunchProgress;
use App\Tenant\Application\Dto\StoreSettingsView;
use App\Tenant\Application\UseCase\ShowStoreSettingsUseCase;
use Doctrine\DBAL\Connection;

final readonly class StoreLaunchFlow
{
    public function __construct(private ShowStoreSettingsUseCase $settings, private ProductRepository $products, private Connection $db) {}

    public function progress(string $email): StoreLaunchProgress
    {
        return $this->forSettings($this->settings->execute($email));
    }

    public function forSettings(StoreSettingsView $settings): StoreLaunchProgress
    {
        return StoreLaunchProgress::fromSettings($settings, $this->products->countByStore($settings->storeId), $this->products->countPublishedByStore($settings->storeId),
            (bool) $this->db->fetchOne('SELECT completed_at FROM store_launch_state WHERE store_id=?', [$settings->storeId]));
    }

    public function recordCompleted(string $email): StoreLaunchProgress
    {
        $settings = $this->settings->execute($email);
        $progress = $this->forSettings($settings);
        if (!$progress->launchCompleted && $progress->completedCount() === $progress->totalSteps()) {
            $this->db->executeStatement('INSERT INTO store_launch_state(store_id) VALUES (?) ON CONFLICT (store_id) DO NOTHING', [$settings->storeId]);
            return $this->forSettings($settings);
        }
        return $progress;
    }

    public function afterStep(string $email, StoreLaunchProgress $before, string $step): ?string
    {
        return $before->returnAfter($this->recordCompleted($email), $step);
    }

    public function introPending(StoreSettingsView $settings, StoreLaunchProgress $progress): bool
    {
        if (!$progress->initialComplete() || !($settings->publicationStatus === 'pending_review' || ($progress->guidedStart && $settings->publicationStatus === 'published'))) return false;
        $state = $this->db->fetchAssociative('SELECT overview_claimed_at FROM store_launch_state WHERE store_id=?', [$settings->storeId]);
        return $state && $state['overview_claimed_at'] === null;
    }

    public function launchGuidePending(StoreSettingsView $settings, StoreLaunchProgress $progress): bool
    {
        return $progress->guidedStart && !$progress->initialComplete() && !$progress->publicationReady
            && !isset($settings->themeSettings['launch_setup']['guide_offered_at']);
    }

    public function claimLaunchGuide(string $email): bool
    {
        $settings = $this->settings->execute($email);
        if (!$this->launchGuidePending($settings, $this->forSettings($settings))) return false;
        return $this->db->executeStatement(
            "UPDATE stores SET theme_settings=jsonb_set(theme_settings::jsonb,'{launch_setup,guide_offered_at}',to_jsonb(CAST(? AS text))) WHERE id=? AND tenant_id=? AND theme_settings->'launch_setup'->>'version'='3' AND theme_settings->'launch_setup'->>'guide_offered_at' IS NULL AND publication_status <> 'published'",
            [gmdate(DATE_ATOM), $settings->storeId, $settings->tenantId],
        ) === 1;
    }

    public function claimIntro(string $email): bool
    {
        return $this->db->transactional(function () use ($email): bool {
            $settings = $this->settings->execute($email);
            $progress = $this->forSettings($settings);
            if (!($settings->publicationStatus === 'pending_review' || ($progress->guidedStart && $settings->publicationStatus === 'published')) || !$progress->launchCompleted) return false;
            return $this->db->executeStatement('UPDATE store_launch_state SET overview_claimed_at=CURRENT_TIMESTAMP WHERE store_id=? AND overview_claimed_at IS NULL', [$settings->storeId]) === 1;
        });
    }
}
