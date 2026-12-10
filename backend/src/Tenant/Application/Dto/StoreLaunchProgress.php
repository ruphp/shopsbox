<?php

declare(strict_types=1);

namespace App\Tenant\Application\Dto;

final readonly class StoreLaunchProgress
{
    private function __construct(
        public bool $detailsReady,
        public int $productCount,
        public int $publishedProductCount,
        public bool $appearanceReady,
        public bool $publicationReady,
        public bool $publicationSubmitted,
        public string $contextKey,
        public bool $launchCompleted,
        public bool $thematicStart,
        public bool $guidedStart = false,
    ) {
    }

    public static function fromSettings(StoreSettingsView $settings, int $productCount, int $publishedProductCount = 0, bool $launchCompleted = false): self
    {
        $theme = $settings->themeSettings;
        $guided = ($theme['launch_setup']['version'] ?? 0) === 3;

        return new self(
            $guided ? (bool) ($theme['launch_setup']['account_saved'] ?? (($theme['launch_setup']['details_saved'] ?? false) && $settings->publicDescription && $settings->contactEmail && $settings->contactPhone)) : (bool) ($settings->publicDescription && $settings->contactEmail && $settings->contactPhone),
            max(0, $productCount),
            max(0, min($productCount, $publishedProductCount)),
            (bool) (($guided && isset($theme['launch_setup']['theme'], $theme['launch_setup']['style'])) || (!($theme['starter_preset'] ?? false) && (($theme['configured'] ?? false)
                || self::themeValue($theme, 'template', 'classic') !== 'classic'
                || self::themeValue($theme, 'primary_color', '#0077b6') !== '#0077b6'
                || ($theme['hero_title'] ?? '')
                || ($theme['hero_text'] ?? '')
                || ($theme['logo_image_id'] ?? '')
                || ($theme['hero_image_id'] ?? '')
                || self::themeValue($theme, 'sections', ['hero', 'featured']) !== ['hero', 'featured']))),
            $settings->publicationStatus === 'published',
            in_array($settings->publicationStatus, ['pending_review', 'published'], true),
            hash('sha256', 'shopsbox-launch:v1:'.$settings->tenantId.':'.$settings->storeId),
            $launchCompleted,
            in_array($theme['launch_setup']['version'] ?? 0, [2, 3], true),
            $guided,
        );
    }

    public function catalogReady(): bool
    {
        return $this->publishedProductCount > 0;
    }

    public function completedCount(): int
    {
        return (int) $this->detailsReady + ($this->guidedStart ? 0 : (int) $this->catalogReady())
            + (int) $this->appearanceReady + (int) $this->publicationSubmitted;
    }

    public function initialComplete(): bool
    {
        return $this->launchCompleted || $this->completedCount() === $this->totalSteps();
    }

    public function totalSteps(): int
    {
        return $this->guidedStart ? 3 : 4;
    }

    public function stepComplete(string $step): bool
    {
        return match ($step) {
            'details' => $this->detailsReady, 'products' => $this->catalogReady(),
            'appearance' => $this->appearanceReady, 'publication' => $this->publicationSubmitted,
            default => false,
        };
    }

    public function nextStep(): ?string
    {
        foreach ($this->guidedStart ? ['details', 'appearance', 'publication'] : ($this->thematicStart ? ['appearance', 'details', 'products', 'publication'] : ['details', 'appearance', 'products', 'publication']) as $step) {
            if (!$this->stepComplete($step)) return $step;
        }
        return null;
    }

    public function returnAfter(self $after, string $step): ?string
    {
        if ($this->initialComplete() || $this->stepComplete($step) || !$after->stepComplete($step)) return null;
        return $after->initialComplete() ? '/owner' : '/owner#launch-'.$after->nextStep();
    }

    private static function themeValue(array $theme, string $key, mixed $default): mixed
    {
        $value = $theme[$key] ?? null;

        return $value === null || $value === false || $value === '' || $value === [] ? $default : $value;
    }
}
