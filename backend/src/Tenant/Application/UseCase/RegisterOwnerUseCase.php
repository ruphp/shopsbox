<?php

declare(strict_types=1);

namespace App\Tenant\Application\UseCase;

use App\Tenant\Application\Contracts\EntityFlusher;
use App\Tenant\Application\Contracts\OwnerRegistrationRepository;
use App\Tenant\Application\Contracts\UuidGenerator;
use App\Tenant\Application\Dto\RegisterOwnerInput;
use App\Tenant\Application\Dto\RegisterOwnerResult;
use App\Tenant\Application\Exception\InvalidTenantInput;
use App\Tenant\Application\Security\PasswordPolicy;
use DateTimeZone;

final readonly class RegisterOwnerUseCase
{
    private const RESERVED_STORE_SLUGS = [
        'demo',
        'www',
        'api',
        'admin',
        'app',
        'static',
        'assets',
        'cdn',
        'mail',
        'support',
        'help',
        'billing',
        'status',
        'shopsbox',
    ];

    public function __construct(
        private OwnerRegistrationRepository $registrationRepository,
        private EntityFlusher $entityFlusher,
        private UuidGenerator $uuidGenerator,
    ) {
    }

    public function execute(RegisterOwnerInput $input): RegisterOwnerResult
    {
        $ownerName = trim($input->ownerName);
        $email = strtolower(trim($input->email));
        $phone = trim($input->phone);
        $storeName = trim($input->storeName);
        $storeSlug = strtolower(trim($input->storeSlug));
        if ($input->accountOnly) {
            $storeName = 'Новый магазин';
            $storeSlug = 'store-'.str_replace('-','',$this->uuidGenerator->generate());
        }
        $storeDomain = $storeSlug . '.shopsbox.ru';
        $timezone = $this->normalizeTimezone(trim($input->timezone));
        $passwordError = PasswordPolicy::validationError($input->password, $input->passwordConfirmation);
        $initial = [];
        if ($input->accountOnly) $initial['account_saved'] = true;
        foreach (['description'=>$input->publicDescription, 'city'=>$input->contactCity, 'address'=>$input->contactAddress,
            'seller'=>$input->sellerLegalName, 'inn'=>$input->sellerInn, 'delivery'=>$input->deliveryText, 'payment'=>$input->paymentText] as $key=>$value) {
            $value = trim((string) $value);
            if (mb_strlen($value) > ($key === 'description' ? 1000 : 4000)) throw InvalidTenantInput::forField($key, 'Сократите текст поля.');
            $initial[$key] = $value === '' ? null : $value;
        }
        if ($input->publicDescription !== null && $initial['description'] === null) throw InvalidTenantInput::forField('public_description', 'Добавьте описание магазина.');
        if ($initial['inn'] !== null && !preg_match('/^(?:\d{10}|\d{12})$/D', $initial['inn'])) throw InvalidTenantInput::forField('seller_inn', 'ИНН должен содержать 10 или 12 цифр.');

        if ($ownerName === '' || mb_strlen($ownerName) > 120) {
            throw InvalidTenantInput::forField('owner_name', 'Укажите имя владельца, от 1 до 120 символов.');
        }
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw InvalidTenantInput::forField('email', 'Укажите корректный email.');
        }
        if (!preg_match('/^\+79\d{9}$/', $phone)) {
            throw InvalidTenantInput::forField('phone', 'Укажите мобильный номер РФ в формате +79XXXXXXXXX.');
        }
        if ($storeName === '' || mb_strlen($storeName) > 160) {
            throw InvalidTenantInput::forField('store_name', 'Название магазина должно содержать от 1 до 160 символов.');
        }
        if (!preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $storeSlug)) {
            throw InvalidTenantInput::forField('store_slug', 'Адрес магазина может содержать строчные латинские буквы, цифры и дефисы.');
        }
        if (in_array($storeSlug, self::RESERVED_STORE_SLUGS, true)) {
            throw InvalidTenantInput::forField('store_slug', 'Этот поддомен зарезервирован. Выберите другой.');
        }
        if ($timezone === null || !in_array($timezone, DateTimeZone::listIdentifiers(), true)) {
            throw InvalidTenantInput::forField('timezone', 'Выберите корректный часовой пояс.');
        }
        if ($passwordError !== null) {
            throw InvalidTenantInput::forField('password', $passwordError);
        }
        if ($this->registrationRepository->emailExists($email)) {
            throw InvalidTenantInput::forField('email', 'Этот email уже зарегистрирован. Войдите или восстановите доступ.');
        }
        if ($this->registrationRepository->phoneExists($phone)) {
            throw InvalidTenantInput::forField('phone', 'Этот номер уже зарегистрирован. Войдите по email или восстановите доступ.');
        }
        if ($this->registrationRepository->storeSlugExists($storeSlug)) {
            throw InvalidTenantInput::forField('store_slug', 'Этот адрес магазина уже занят. Выберите другой.');
        }
        if ($this->registrationRepository->storeDomainExists($storeDomain)) {
            throw InvalidTenantInput::forField('store_slug', 'Этот поддомен уже занят. Выберите другой.');
        }

        $result = $this->registrationRepository->register(
            $this->uuidGenerator->generate(),
            $this->uuidGenerator->generate(),
            $this->uuidGenerator->generate(),
            $ownerName,
            $email,
            $phone,
            $storeName,
            $storeSlug,
            $storeDomain,
            $timezone,
            $input->password,
            $initial,
        );
        $this->entityFlusher->flush();

        return $result;
    }

    private function normalizeTimezone(string $timezone): ?string
    {
        return match ($timezone) {
            '+02:00' => 'Europe/Kaliningrad',
            '+03:00' => 'Europe/Moscow',
            '+04:00' => 'Europe/Samara',
            '+05:00' => 'Asia/Yekaterinburg',
            '+06:00' => 'Asia/Omsk',
            '+07:00' => 'Asia/Krasnoyarsk',
            '+08:00' => 'Asia/Irkutsk',
            '+09:00' => 'Asia/Yakutsk',
            '+10:00' => 'Asia/Vladivostok',
            '+11:00' => 'Asia/Magadan',
            '+12:00' => 'Asia/Kamchatka',
            default => $timezone,
        };
    }
}
