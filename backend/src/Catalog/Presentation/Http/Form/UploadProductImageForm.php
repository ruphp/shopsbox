<?php

declare(strict_types=1);

namespace App\Catalog\Presentation\Http\Form;

use App\Catalog\Application\Dto\UploadProductImageInput;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;

final class UploadProductImageForm
{
    public function fromRequest(Request $request, string $storeId, string $productId): UploadProductImageInput
    {
        $file = $request->files->get('image');
        if (!$file instanceof UploadedFile) {
            throw new BadRequestHttpException('Выберите файл изображения.');
        }

        if (!$file->isValid()) {
            throw new BadRequestHttpException('Не удалось загрузить изображение. Выберите файл повторно.');
        }

        $contents = file_get_contents($file->getPathname());
        if (!is_string($contents)) {
            throw new BadRequestHttpException('Не удалось прочитать загруженное изображение.');
        }

        return new UploadProductImageInput(
            $storeId,
            $productId,
            $file->getClientOriginalName(),
            (string) ($file->getMimeType() ?? $file->getClientMimeType()),
            (int) $file->getSize(),
            $contents,
        );
    }
}
