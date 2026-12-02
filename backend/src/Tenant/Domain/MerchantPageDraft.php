<?php

declare(strict_types=1);

namespace App\Tenant\Domain;

use InvalidArgumentException;

final readonly class MerchantPageDraft
{
    public const REQUIRED = [
        'contacts' => 'Продавец и контакты',
        'delivery' => 'Доставка и получение',
        'returns' => 'Возврат и отмена заказа',
        'offer' => 'Условия покупки и оплаты',
        'privacy' => 'Обработка персональных данных',
    ];

    public function __construct(public string $slug, public string $title, public string $body)
    {
        if (!preg_match('/^[a-z][a-z0-9]*(?:-[a-z0-9]+)*$/D', $slug) || strlen($slug) > 64) {
            throw new InvalidArgumentException('Адрес: латинские буквы, цифры и одиночные дефисы, до 64 символов; начните с буквы.');
        }
        if (trim($title) === '' || mb_strlen($title) > 180) {
            throw new InvalidArgumentException('Укажите название страницы, до 180 символов.');
        }
        if (mb_strlen($body) > 60000 || str_contains($body, "\0")) {
            throw new InvalidArgumentException('Текст страницы должен быть не длиннее 60000 символов.');
        }
    }

    public function requirePublishable(): void
    {
        if (trim($this->body) === '') {
            throw new InvalidArgumentException('Перед публикацией заполните текст страницы.');
        }
    }

    public static function hint(string $slug): string
    {
        return match ($slug) {
            'contacts' => 'Укажите сведения именно о продавце этого магазина: ФИО или наименование, статус, ИНН, применимые регистрационные сведения и контакты для покупателей и претензий. Не размещайте паспорт, ключи API и пароли.',
            'delivery' => 'Опишите способы получения, географию, стоимость или порядок ее расчета, сроки и условия выдачи. Для цифровых товаров укажите способ и срок предоставления доступа.',
            'returns' => 'Укажите порядок отмены заказа, обращения за возвратом товара и денег, контакты и применимые условия для ваших товаров. Не копируйте неподходящие сроки и ограничения.',
            'offer' => 'Опишите продавца, товары, оформление и подтверждение заказа, способы и порядок оплаты, получение и обращение по претензиям. Это условия вашего магазина, не тарифы платформы ShopsBox.',
            'privacy' => 'Опишите, кто обрабатывает данные покупателей, цели и основания, состав данных, получателей, сроки хранения и способы обращения. Учтите фактически подключенные платежные и доставочные сервисы.',
            default => 'Разместите сведения, необходимые покупателям или выбранному сервису подключения. Не добавляйте секретные ключи, пароли и паспортные данные.',
        };
    }

    public static function publicPath(string $slug, string $storeSlug, bool $onSubdomain): string
    {
        return ($onSubdomain ? '' : '/s/' . rawurlencode($storeSlug))
            . (isset(self::REQUIRED[$slug]) ? '/' : '/pages/') . rawurlencode($slug);
    }
}
