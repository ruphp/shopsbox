<?php

declare(strict_types=1);

namespace App\Tenant\Application\UseCase;

use App\Tenant\Application\Contracts\MerchantPagesRepository;
use App\Tenant\Domain\MerchantPageDraft;
use InvalidArgumentException;

final readonly class ManageMerchantPagesUseCase
{
    public function __construct(private MerchantPagesRepository $pages)
    {
    }

    public function listing(string $email, string $storeId): array
    {
        $rows = [];
        foreach ($this->pages->listForOwner($email, $storeId) as $row) {
            $rows[$row['slug']] = $row;
        }
        $required = [];
        foreach (MerchantPageDraft::REQUIRED as $slug => $title) {
            $required[] = $rows[$slug] ?? $this->emptyPage($slug, $title);
            unset($rows[$slug]);
        }

        return ['required' => $required, 'custom' => array_values($rows), 'publishedCount' => count(array_filter($required, static fn (array $page): bool => $page['published_title'] !== null))];
    }

    public function edit(string $email, string $storeId, string $slug): ?array
    {
        return $this->pages->findForOwner($email, $storeId, $slug)
            ?? (isset(MerchantPageDraft::REQUIRED[$slug]) ? $this->emptyPage($slug, MerchantPageDraft::REQUIRED[$slug]) : null);
    }

    public function save(string $email, string $storeId, array $input): void
    {
        $action = (string) ($input['action'] ?? 'save');
        if (!in_array($action, ['save', 'publish', 'unpublish', 'delete'], true)) {
            throw new InvalidArgumentException('Неизвестное действие страницы.');
        }
        $draft = new MerchantPageDraft(strtolower(trim((string) ($input['slug'] ?? ''))), trim((string) ($input['title'] ?? '')), trim((string) ($input['body'] ?? '')));
        if ($action === 'publish') {
            $draft->requirePublishable();
        }
        $this->pages->write($email, $storeId, $draft, (string) ($input['revision'] ?? ''), $action);
    }

    private function emptyPage(string $slug, string $title): array
    {
        return ['slug' => $slug, 'draft_title' => $title, 'draft_body' => '', 'published_title' => null, 'published_body' => null, 'published_at' => null, 'revision' => '', 'updated_at' => null];
    }
}
