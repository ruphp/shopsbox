<?php
declare(strict_types=1);
namespace App\Tenant\Application\Service;

use App\Catalog\Application\Contracts\ProductRepository;
use App\Tenant\Application\Dto\StoreLaunchProgress;
use App\Tenant\Application\Dto\StoreSettingsView;
use App\Tenant\Application\UseCase\ShowStoreSettingsUseCase;
use Doctrine\DBAL\Connection;
use App\Tenant\Application\Exception\InvalidTenantInput;
use App\Tenant\Application\Exception\StoreSettingsAccessDenied;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;

final readonly class StoreLaunchFlow
{
    public function __construct(private ShowStoreSettingsUseCase $settings, private ProductRepository $products, private Connection $db) {}

    public function progress(string $email): StoreLaunchProgress
    {
        return $this->forSettings($this->settings->execute($email));
    }

    public function ownerDetails(string $email): array
    {
        $settings = $this->settings->execute($email);
        $row = $this->db->fetchAssociative("SELECT display_name AS name,email,verified_phone AS phone FROM users WHERE email=? AND tenant_id=? AND status='active' AND phone_verified_at IS NOT NULL", [$email,$settings->tenantId]);
        if (!$row) throw new StoreSettingsAccessDenied('Подтвердите телефон владельца аккаунта.');
        return $row;
    }

    public function saveOwnerDetails(string $email, string $name, string $newEmail): string
    {
        $name = trim($name);$newEmail = strtolower(trim($newEmail));
        if ($name === '' || mb_strlen($name)>120) throw InvalidTenantInput::forField('owner_name','Укажите ФИО владельца, до 120 символов.');
        if (mb_strlen($newEmail)>180 || !filter_var($newEmail,FILTER_VALIDATE_EMAIL)) throw InvalidTenantInput::forField('email','Укажите корректный email.');
        $settings = $this->settings->execute($email);
        try {
            return $this->db->transactional(function () use ($settings,$email,$name,$newEmail): string {
                $store = $this->db->fetchAssociative('SELECT publication_status,theme_settings FROM stores WHERE id=? AND tenant_id=? FOR UPDATE',[$settings->storeId,$settings->tenantId]);
                $theme = json_decode($store['theme_settings'] ?? '{}',true,512,JSON_THROW_ON_ERROR);
                if (!$store || ($theme['launch_setup']['version'] ?? 0)!==3 || $store['publication_status']!=='draft') throw InvalidTenantInput::forField('setup','Первоначальные данные уже сохранены.');
                if ($this->db->executeStatement("UPDATE users SET display_name=?,email=?,updated_at=CURRENT_TIMESTAMP WHERE email=? AND tenant_id=? AND status='active' AND phone_verified_at IS NOT NULL",[$name,$newEmail,$email,$settings->tenantId])!==1) throw new StoreSettingsAccessDenied('Аккаунт владельца недоступен.');
                $this->db->executeStatement('UPDATE tenants SET billing_email=?,updated_at=CURRENT_TIMESTAMP WHERE id=? AND billing_email=?',[$newEmail,$settings->tenantId,$email]);
                $theme['launch_setup']['account_saved']=true;
                $theme['launch_setup']['account_review_required']=false;
                $this->db->executeStatement('UPDATE stores SET theme_settings=?,updated_at=CURRENT_TIMESTAMP WHERE id=? AND tenant_id=?',[json_encode($theme,JSON_THROW_ON_ERROR),$settings->storeId,$settings->tenantId]);
                return $newEmail;
            });
        } catch (UniqueConstraintViolationException) {throw InvalidTenantInput::forField('email','Этот email уже используется другим аккаунтом.');}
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
