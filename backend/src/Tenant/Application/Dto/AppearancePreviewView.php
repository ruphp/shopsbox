<?php

declare(strict_types=1);

namespace App\Tenant\Application\Dto;

final readonly class AppearancePreviewView
{
    /** @param array<string, mixed> $theme */
    public function __construct(public StoreSettingsView $settings, public array $theme)
    {
    }
}
