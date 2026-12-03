<?php

declare(strict_types=1);

namespace App\Catalog\Application\Service;

use App\FileStorage\Application\Dto\StoreMediaFileView;
use InvalidArgumentException;

final class VariantGalleryNormalizer
{
    /** @param list<StoreMediaFileView> $available */
    public function normalize(string $mode, bool $includeInGeneral, array $mediaIds, array $available): array
    {
        if (!in_array($mode, ['shared', 'append', 'replace'], true)) throw new InvalidArgumentException('Выберите режим фотографий комплектации.');
        if (count($mediaIds) > 12) throw new InvalidArgumentException('У комплектации может быть не больше 12 фотографий.');
        $images = [];
        foreach ($available as $file) if ($file->mediaType === 'image') $images[$file->id] = true;
        $ids = [];
        foreach ($mediaIds as $id) {
            if (!is_string($id) || !isset($images[$id])) throw new InvalidArgumentException('Выберите фотографии из медиатеки своего магазина.');
            if (!in_array($id, $ids, true)) $ids[] = $id;
        }
        return ['mode' => $mode, 'include_in_general' => $includeInGeneral, 'media_ids' => $ids];
    }
}
