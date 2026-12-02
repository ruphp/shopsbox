<?php

declare(strict_types=1);

namespace App\Sales\Application\Service;

final readonly class DeliveryProviderCatalog
{
    /** @return list<array<string, mixed>> */
    public function planned(): array
    {
        $aggregator = 'https://docs.apiship.ru/docs/delivery-services/list-delivery-services/';

        $providers = [
            ['id' => 'apiship', 'label' => 'ApiShip', 'documentation' => 'https://docs.apiship.ru/docs/api/'],
            ['id' => 'cdek', 'label' => 'СДЭК', 'documentation' => 'https://www.cdek.ru/ru/integration/'],
            ['id' => 'yandex', 'label' => 'Яндекс Доставка', 'documentation' => 'https://yandex.ru/support/delivery-profile/ru/api/other-day/access'],
            ['id' => 'russian_post', 'label' => 'Почта России', 'documentation' => 'https://otpravka.pochta.ru/specification'],
            ['id' => 'fivepost', 'label' => '5Post', 'documentation' => 'https://fivepost.ru/become-partner/'],
            ['id' => 'dpd', 'label' => 'DPD', 'documentation' => 'https://new.dpd.ru/integration'],
            ['id' => 'magnit', 'label' => 'Магнит Пост', 'documentation' => $aggregator],
            ['id' => 'ozon', 'label' => 'Ozon Доставка для бизнеса', 'documentation' => $aggregator],
            ['id' => 'dalli', 'label' => 'Dalli', 'documentation' => 'https://dalli-service.com/voprosy/integraciya-i-kabinet/'],
            ['id' => 'dostavista', 'label' => 'Dostavista', 'documentation' => $aggregator],
            ['id' => 'pony', 'label' => 'PONY EXPRESS', 'documentation' => $aggregator],
        ];

        return array_map(fn (array $provider): array => $provider + $this->guide($provider['id']), $providers);
    }

    private function guide(string $id): array
    {
        return match ($id) {
            'apiship' => [
                'registration' => 'https://apiship.ru/start',
                'credentials' => 'Токен API ApiShip',
                'steps' => [
                    'Зарегистрируйте кабинет ApiShip и подтвердите email.',
                    'Подключите в ApiShip нужные службы доставки с реквизитами вашего магазина.',
                    'Получите токен авторизации API по инструкции ApiShip. Тестовый и боевой контуры разделены.',
                ],
            ],
            'cdek' => [
                'registration' => 'https://www.cdek.ru/ru/integration/',
                'credentials' => 'Идентификатор аккаунта и секретный API-ключ',
                'steps' => [
                    'Заключите договор со СДЭК для интеграции магазина.',
                    'Получите ключи интеграции в личном кабинете СДЭК, раздел интеграций.',
                    'Для тестового контура используйте отдельные тестовые реквизиты из документации.',
                ],
            ],
            'yandex' => [
                'registration' => 'https://dostavka.yandex.ru/',
                'credentials' => 'Bearer-токен Яндекс Доставки',
                'steps' => [
                    'Создайте бизнес-кабинет Яндекс Доставки и подключите нужный вид доставки.',
                    'Откройте раздел «Интеграция» и получите токен API.',
                    'Уточните тип API: доставка по России и экспресс-доставка используют разные методы и настройки.',
                ],
            ],
            'russian_post' => [
                'registration' => 'https://otpravka.pochta.ru/',
                'credentials' => 'Токен приложения и ключ авторизации пользователя',
                'steps' => [
                    'Подключите магазин к сервису «Отправка» Почты России.',
                    'Получите токен приложения и ключ авторизации пользователя по инструкции API.',
                    'Подготовьте параметры отправителя, места приема и доступных почтовых услуг.',
                ],
            ],
            'fivepost' => [
                'registration' => 'https://fivepost.ru/become-partner/',
                'credentials' => 'API-реквизиты, выданные 5Post',
                'steps' => [
                    'Оставьте заявку на партнерство и согласуйте договор с 5Post.',
                    'Получите данные подключения к партнерскому API у 5Post.',
                    'Уточните параметры передачи отправлений и доступные услуги вашего договора.',
                ],
            ],
            'dpd' => [
                'registration' => 'https://new.dpd.ru/integration',
                'credentials' => 'Клиентские реквизиты API DPD',
                'steps' => [
                    'Оформите клиентское подключение магазина к DPD.',
                    'Получите реквизиты доступа к веб-сервисам по интеграционной инструкции DPD.',
                    'Согласуйте доступные услуги, пункт отправления и параметры договора.',
                ],
            ],
            default => [
                'registration' => 'https://apiship.ru/start',
                'credentials' => 'Токен ApiShip и подключение нужного перевозчика в его кабинете',
                'steps' => [
                    'Зарегистрируйте кабинет ApiShip.',
                    'Выберите эту службу в ApiShip и выполните условия ее подключения; наличие в каталоге не гарантирует доступность вашему магазину.',
                    'Получите токен ApiShip и проверьте доступные услуги подключенной службы.',
                ],
            ],
        };
    }
}
