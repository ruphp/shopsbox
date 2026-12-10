<?php

declare(strict_types=1);

namespace App\Tenant\Application\Service;

use App\FileStorage\Application\Dto\StoreMediaFileView;

final class NativeMediaElementNormalizer
{
    public const MAX_ITEMS = 24;

    /** @param array<string, StoreMediaFileView> $authorizedImages */
    public static function normalize(string $type, array $element, array $authorizedImages): array
    {
        if (in_array($type, ['panel', 'overlay'], true)) return self::panel($element, $authorizedImages);
        if (!in_array($type, ['grid', 'gallery'], true)) self::invalid('Неизвестный медиаэлемент.');
        $element += ['items'=>[], 'columns'=>3, 'mobile_columns'=>1, 'ratio'=>'landscape', 'fit'=>'cover', 'style'=>'plain'];
        $items = $element['items'];
        if (!is_array($items) || !array_is_list($items) || count($items) > self::MAX_ITEMS) self::invalid('В группе может быть не больше 24 карточек.');
        $result = [
            'items'=>[],
            'columns'=>self::integer($element['columns'], 1, 4),
            'mobile_columns'=>self::integer($element['mobile_columns'], 1, 2),
            'ratio'=>self::choice($element['ratio'], ['square', 'landscape', 'portrait']),
            'fit'=>self::choice($element['fit'], ['cover', 'contain']),
            'style'=>self::choice($element['style'], ['plain', 'card']),
        ];
        $ids = [];
        foreach ($items as $item) {
            if (!is_array($item)) self::invalid('Проверьте карточку медиаэлемента.');
            $id = $item['id'] ?? null;
            if (!is_string($id) || !preg_match('/^[a-z][a-z0-9-]{2,47}$/D', $id) || isset($ids[$id])) self::invalid('Карточкам нужны разные корректные идентификаторы.');
            $ids[$id] = true;
            $result['items'][] = ['id'=>$id] + self::panel($item, $authorizedImages);
        }
        return $result;
    }

    private static function panel(array $element, array $authorizedImages): array
    {
        $element += ['title'=>'', 'meta'=>'', 'text'=>'', 'image_id'=>'', 'alt'=>'', 'url'=>'', 'button_label'=>'', 'style'=>'plain', 'image_position'=>'top', 'ratio'=>'landscape', 'fit'=>'cover', 'tone'=>'dark', 'overlay'=>0];
        $id = self::text($element['image_id'], 80);
        $image = $id === '' ? null : ($authorizedImages[$id] ?? null);
        if ($id !== '' && (!$image instanceof StoreMediaFileView || $image->mediaType !== 'image')) self::invalid('Выберите изображение из медиатеки своего магазина.');
        return [
            'title'=>self::text($element['title'], 160),
            'meta'=>self::text($element['meta'], 160),
            'text'=>self::text($element['text'], 4000),
            'image_id'=>$id,
            'image_url'=>$image?->publicUrl ?? '',
            'alt'=>self::text($element['alt'], 180),
            'url'=>self::url($element['url']),
            'button_label'=>self::text($element['button_label'], 60),
            'style'=>self::choice($element['style'], ['plain', 'card']),
            'image_position'=>self::choice($element['image_position'], ['top', 'left', 'right']),
            'ratio'=>self::choice($element['ratio'], ['square', 'landscape', 'portrait']),
            'fit'=>self::choice($element['fit'], ['cover', 'contain']),
            'tone'=>self::choice($element['tone'], ['dark', 'light']),
            'overlay'=>self::integer($element['overlay'], 0, 90),
        ];
    }

    private static function text(mixed $value, int $maximum): string
    {
        if (!is_string($value) || mb_strlen($value) > $maximum || str_contains($value, "\0")) self::invalid('Текст медиаэлемента слишком длинный или имеет неверный формат.');
        return trim($value);
    }

    private static function url(mixed $value): string
    {
        $url = self::text($value, 500);
        if ($url === '') return '';
        if (preg_match('/[\x00-\x20\x7f\\\\]/', $url) || str_starts_with($url, '//')) self::invalid('Недопустимая ссылка медиаэлемента.');
        if (str_starts_with($url, '/') || preg_match('/^#[a-zA-Z0-9_-]+$/D', $url)) return $url;
        if (!in_array(parse_url($url, PHP_URL_SCHEME), ['http', 'https'], true) || !filter_var($url, FILTER_VALIDATE_URL)) self::invalid('Используйте относительную ссылку или адрес HTTP/HTTPS.');
        return $url;
    }

    private static function choice(mixed $value, array $allowed): string
    {
        if (!is_string($value) || !in_array($value, $allowed, true)) self::invalid('Проверьте настройку медиаэлемента.');
        return $value;
    }

    private static function integer(mixed $value, int $minimum, int $maximum): int
    {
        if (!is_int($value) || $value < $minimum || $value > $maximum) self::invalid('Проверьте числовую настройку медиаэлемента.');
        return $value;
    }

    private static function invalid(string $message): never
    {
        throw new \DomainException($message);
    }
}
