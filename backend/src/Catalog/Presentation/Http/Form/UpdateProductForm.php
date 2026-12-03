<?php

declare(strict_types=1);

namespace App\Catalog\Presentation\Http\Form;

use App\Catalog\Application\Dto\UpdateProductInput;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;

final class UpdateProductForm
{
    public function fromRequest(Request $request, string $storeId, string $productId): UpdateProductInput
    {
        $payload = $this->payload($request);

        $name = trim((string) ($payload['name'] ?? ''));
        $slug = trim((string) ($payload['slug'] ?? ''));
        if ($name === '' || $slug === '') {
            throw new BadRequestHttpException('Заполните обязательные поля.');
        }

        $categoryId = isset($payload['category_id']) ? trim((string) $payload['category_id']) : null;
        $description = isset($payload['description']) ? trim((string) $payload['description']) : null;
        $price = trim((string) ($payload['price'] ?? '0.00'));

        return new UpdateProductInput(
            $storeId,
            $productId,
            $name,
            $slug,
            $categoryId === '' ? null : $categoryId,
            $description === '' ? null : $description,
            $price,
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(Request $request): array
    {
        $payload = json_decode((string) $request->getContent(), true);
        if (!is_array($payload)) {
            throw new BadRequestHttpException('Некорректные данные JSON.');
        }

        return $payload;
    }
}
