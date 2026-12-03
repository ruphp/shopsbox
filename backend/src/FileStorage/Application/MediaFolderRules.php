<?php

declare(strict_types=1);

namespace App\FileStorage\Application;

final class MediaFolderRules
{
    public static function name(string $value): string
    {
        $value = strtolower(trim($value));
        if (!preg_match('/^[a-z](?:[a-z0-9-]{0,46}[a-z0-9])?$/D', $value)) throw new \InvalidArgumentException('Имя папки: до 48 символов, латиница, цифры и дефис. Начните с буквы; пробелы, точки и дефис в конце недопустимы.');
        return $value;
    }
    public static function type(string $value): string
    {
        if (!in_array($value, ['image', 'video', 'document'], true)) throw new \InvalidArgumentException('Выберите изображения, видео или документы.');
        return $value;
    }
}
