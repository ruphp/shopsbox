<?php

declare(strict_types=1);

namespace App\Tenant\Application\UseCase;

use App\Tenant\Application\Contracts\EntityFlusher;
use App\Tenant\Application\Contracts\StoreRepository;
use App\Tenant\Application\Dto\StoreSettingsView;
use App\Tenant\Application\Dto\UpdateStoreSettingsInput;
use App\Tenant\Application\Exception\InvalidTenantInput;
use App\Tenant\Application\Exception\StoreSettingsAccessDenied;

final readonly class UpdateStoreSettingsUseCase
{
    public function __construct(
        private StoreRepository $storeRepository,
        private EntityFlusher $entityFlusher,
    ) {
    }

    public function execute(UpdateStoreSettingsInput $input): StoreSettingsView
    {
        $ownerEmail = strtolower(trim($input->ownerEmail));
        $current = $this->storeRepository->findSettingsByOwnerEmail($ownerEmail);
        if (!$current instanceof StoreSettingsView) {
            throw new StoreSettingsAccessDenied('Настройки магазина недоступны для этой учётной записи.');
        }

        $name = trim($input->name);
        $description = $this->emptyToNull($input->publicDescription);
        $contactEmail = $this->emptyToNull($input->contactEmail);
        $contactPhone = $this->emptyToNull($input->contactPhone);
        $contactCity = $this->emptyToNull($input->contactCity);
        $contactAddress = $this->emptyToNull($input->contactAddress);
        $sellerLegalName = $this->emptyToNull($input->sellerLegalName);
        $sellerInn = $this->emptyToNull($input->sellerInn);
        $sellerLegalText = $this->emptyToNull($input->sellerLegalText);
        $deliveryText = $input->deliveryText === null ? $current->deliveryText : $this->emptyToNull($input->deliveryText);
        $paymentText = $input->paymentText === null ? $current->paymentText : $this->emptyToNull($input->paymentText);
        $currency = strtoupper(trim($input->defaultCurrency));
        $timezone = trim($input->timezone);
        $themeSettings = $input->themeSettings === []
            ? $current->themeSettings
            : $this->normalizeThemeSettings($input->themeSettings);
        foreach (['launch_setup','starter_product_ids','starter_product_keys','starter_hidden_ids','indexing'] as $key) if (isset($current->themeSettings[$key])) $themeSettings[$key]=$current->themeSettings[$key];
        if (($current->themeSettings['launch_setup']['version'] ?? 0) === 3 && !isset($current->themeSettings['launch_setup']['account_saved'])) {
            foreach (['public_description'=>$description, 'contact_email'=>$contactEmail, 'contact_phone'=>$contactPhone] as $field=>$value) {
                if ($value === null) throw InvalidTenantInput::forField($field, 'Заполните описание магазина, контактный email и телефон.');
            }
            $themeSettings['launch_setup']['details_saved'] = true;
        }

        if ($name === '' || mb_strlen($name) > 160) {
            throw InvalidTenantInput::forField('name', 'Название магазина должно содержать от 1 до 160 символов.');
        }

        if ($description !== null && mb_strlen($description) > 1000) {
            throw InvalidTenantInput::forField('public_description', 'Описание магазина должно быть не длиннее 1000 символов.');
        }

        if ($contactEmail !== null && !filter_var($contactEmail, FILTER_VALIDATE_EMAIL)) {
            throw InvalidTenantInput::forField('contact_email', 'Укажите корректный контактный email.');
        }
        if ($sellerInn !== null && !preg_match('/^(?:\d{10}|\d{12})$/', $sellerInn)) {
            throw InvalidTenantInput::forField('seller_inn', 'ИНН продавца должен содержать 10 или 12 цифр.');
        }

        if (!preg_match('/^[A-Z]{3}$/', $currency)) {
            throw InvalidTenantInput::forField('default_currency', 'Укажите трёхбуквенный код валюты, например RUB.');
        }

        if (!in_array($timezone, timezone_identifiers_list(), true)) {
            throw InvalidTenantInput::forField('timezone', 'Выберите корректный часовой пояс.');
        }

        $view = $this->storeRepository->updateSettingsForOwnerEmail(
            $ownerEmail,
            $name,
            $description,
            $contactEmail,
            $contactPhone,
            $contactCity,
            $contactAddress,
            $sellerLegalName,
            $sellerInn,
            $sellerLegalText,
            $deliveryText,
            $paymentText,
            $currency,
            $timezone,
            $themeSettings,
        );

        if (!$view instanceof StoreSettingsView) {
            throw new StoreSettingsAccessDenied('Настройки магазина недоступны для этой учётной записи.');
        }

        $this->entityFlusher->flush();

        return $view;
    }

    private function emptyToNull(?string $value): ?string
    {
        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }

    /**
     * @param array<string, mixed> $settings
     *
     * @return array<string, mixed>
     */
    private function normalizeThemeSettings(array $settings): array
    {
        $primaryColor = trim((string) ($settings['primary_color'] ?? '#0077b6'));
        if (!preg_match('/^#[0-9a-fA-F]{6}$/', $primaryColor)) {
            throw InvalidTenantInput::forField('primary_color', 'Укажите основной цвет в формате #RRGGBB.');
        }

        $heroTitle = trim((string) ($settings['hero_title'] ?? ''));
        $heroText = trim((string) ($settings['hero_text'] ?? ''));
        if (strlen($heroTitle) > 120) {
            throw InvalidTenantInput::forField('hero_title', 'Заголовок баннера должен быть не длиннее 120 символов.');
        }

        if (strlen($heroText) > 500) {
            throw InvalidTenantInput::forField('hero_text', 'Текст баннера должен быть не длиннее 500 символов.');
        }

        $sections = array_values(array_intersect(
            (array) ($settings['sections'] ?? []),
            ['hero', 'featured', 'contacts'],
        ));
        $accent = (string) ($settings['accent'] ?? 'blue');
        if (!in_array($accent, ['blue', 'green', 'coral'], true)) {
            $accent = 'blue';
        }

        return [
            'primary_color' => $primaryColor,
            'accent' => $accent,
            'hero_title' => $heroTitle,
            'hero_text' => $heroText,
            'sections' => $sections === [] ? ['hero', 'featured'] : $sections,
        ];
    }
}
