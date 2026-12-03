<?php

declare(strict_types=1);

namespace App\Storefront\Presentation\Http;

use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

final class CatalogPageNumber
{
    public static function fromRequest(Request $request): int
    {
        $page = $request->query->all()['page'] ?? '1';
        if (!is_string($page) || !preg_match('/^[1-9][0-9]{0,5}$/D', $page) || (int) $page > 100000) throw new NotFoundHttpException('Страница каталога не найдена.');
        return (int) $page;
    }
}
