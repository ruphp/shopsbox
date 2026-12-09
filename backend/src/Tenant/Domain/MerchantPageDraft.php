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
    public const OPTIONAL = ['cookies' => 'Использование cookie'];

    public function __construct(public string $slug, public string $title, public string $body, public ?array $layout = null)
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
        if ($this->slug === 'privacy' && preg_match('/\[\[[A-Z_]+\]\]/', $this->body)) throw new InvalidArgumentException('Заполните отмеченные поля шаблона перед публикацией.');
        if (trim($this->body) === '' && (isset(self::REQUIRED[$this->slug]) || !$this->hasLayoutContent())) {
            throw new InvalidArgumentException('Перед публикацией заполните текст страницы.');
        }
    }

    private function hasLayoutContent(): bool
    {
        foreach ($this->layout['sections'] ?? [] as $section) {
            if (!($section['enabled'] ?? true)) continue;
            foreach ($section['rows'] as $row) foreach ($row['columns'] as $column) foreach ($column['elements'] as $element) {
                $key = match ($element['type']) { 'heading', 'text' => 'text', 'image' => 'image_id', 'button' => 'label', 'html' => 'html', 'products' => 'block_id', 'promotion'=>'title', 'form','quiz' => ($element['enabled'] ?? true) ? 'title' : null, default => null };
                if ($key !== null && trim((string) ($element[$key] ?? '')) !== '') return true;
            }
        }
        return false;
    }

    public static function hint(string $slug): string
    {
        return match ($slug) {
            'contacts' => 'Укажите сведения именно о продавце этого магазина: ФИО или наименование, статус, ИНН, применимые регистрационные сведения и контакты для покупателей и претензий. Не размещайте паспорт, ключи API и пароли.',
            'delivery' => 'Опишите способы получения, географию, стоимость или порядок ее расчета, сроки и условия выдачи. Для цифровых товаров укажите способ и срок предоставления доступа.',
            'returns' => 'Укажите порядок отмены заказа, обращения за возвратом товара и денег, контакты и применимые условия для ваших товаров. Не копируйте неподходящие сроки и ограничения.',
            'offer' => 'Опишите продавца, товары, оформление и подтверждение заказа, способы и порядок оплаты, получение и обращение по претензиям. Это условия вашего магазина, не тарифы платформы ShopsBox.',
            'privacy' => 'Опишите, кто обрабатывает данные покупателей, цели и основания, состав данных, получателей, сроки хранения и способы обращения. Учтите фактически подключенные платежные и доставочные сервисы.',
            'cookies' => 'Шаблон описывает необходимые cookie, локальное хранение выбора и аналитику после разрешения посетителя. Дополните его, если подключаете другие сервисы.',
            default => 'Разместите сведения, необходимые покупателям или выбранному сервису подключения. Не добавляйте секретные ключи, пароли и паспортные данные.',
        };
    }

    public static function publicPath(string $slug, string $storeSlug, bool $onSubdomain): string
    {
        return ($onSubdomain ? '' : '/s/' . rawurlencode($storeSlug))
            . (isset(self::REQUIRED[$slug]) || isset(self::OPTIONAL[$slug]) ? '/' : '/pages/') . rawurlencode($slug);
    }

    public static function templateBody(string $slug): string
    {
        return match ($slug) {
            'cookies' => "Cookie и локальное хранилище\n\nЭта витрина использует cookie и хранилище браузера для работы корзины, входа покупателя, защиты форм и сохранения выбранных настроек. Без необходимых данных отдельные функции магазина могут не работать.\n\nАналитика\n\nЯндекс Метрика загружается только после выбора «Разрешить аналитику» в уведомлении магазина. Она получает сведения о просмотренных страницах, браузере и действиях на сайте. Техническое описание сервиса: https://yandex.ru/support/metrica/ru/general/how-it-works\n\nВаш выбор\n\nМожно оставить только необходимые данные. Изменить решение можно кнопкой «Настройки cookie» внизу витрины. Выбор сохраняется отдельно для этого магазина в данном браузере. Очистка хранилища браузера удаляет этот выбор.\n\nУправление браузером\n\nCookie можно удалить или ограничить в настройках браузера. Это может очистить корзину и потребовать повторного входа.\n\nВопросы о работе магазина можно направить продавцу по контактам на витрине.",
            'privacy' => "Оператор персональных данных\n\n[[OPERATOR]]\nАдрес и контакт для обращений: [[CONTACT]]\n\nЦели обработки\n\nОформление, подтверждение и исполнение заказов, связь с покупателем и работа его кабинета. Данные могут включать имя, телефон, email, адрес получения и сведения о заказе, которые покупатель предоставляет магазину.\n\nОснования и сроки\n\n[[BASIS_AND_RETENTION]]\n\nПолучатели данных\n\nПлатформа ShopsBox обеспечивает техническую работу витрины. Укажите реально подключённые службы оплаты, доставки, поддержки и другие получатели: [[RECIPIENTS]]\n\nОбращения покупателя\n\nУкажите порядок получения информации об обработке, уточнения и удаления данных и отзыва согласия в применимых случаях: [[REQUESTS]]\n\nCookie и аналитика\n\nНеобходимые данные обеспечивают работу витрины. Яндекс Метрика загружается после отдельного разрешения в уведомлении cookie. Изменить выбор можно внизу витрины.\n\nДата и редакция политики: [[POLICY_DATE]]",
            default => '',
        };
    }
}
