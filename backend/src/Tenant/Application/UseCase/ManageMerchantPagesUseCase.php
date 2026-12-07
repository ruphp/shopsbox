<?php

declare(strict_types=1);

namespace App\Tenant\Application\UseCase;

use App\Tenant\Application\Contracts\MerchantPagesRepository;
use App\Tenant\Domain\MerchantPageDraft;
use InvalidArgumentException;

final readonly class ManageMerchantPagesUseCase
{
    public function __construct(private MerchantPagesRepository $pages, private \App\Tenant\Application\Service\MerchantPageLayout $layouts)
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

        foreach (MerchantPageDraft::OPTIONAL as $slug => $title) {
            $rows[$slug] ??= $this->emptyPage($slug, $title);
            $rows[$slug]['system_default'] = $rows[$slug]['published_title'] === null;
        }
        return ['required' => $required, 'custom' => array_values($rows), 'publishedCount' => count(array_filter($required, static fn (array $page): bool => $page['published_title'] !== null))];
    }

    public function edit(string $email, string $storeId, string $slug): ?array
    {
        return $this->pages->findForOwner($email, $storeId, $slug)
            ?? (isset((MerchantPageDraft::REQUIRED + MerchantPageDraft::OPTIONAL)[$slug]) ? $this->emptyPage($slug, (MerchantPageDraft::REQUIRED + MerchantPageDraft::OPTIONAL)[$slug]) : null);
    }

    public function save(string $email, string $storeId, array $input): void
    {
        $action = (string) ($input['action'] ?? 'save');
        if (!in_array($action, ['save', 'publish', 'unpublish', 'delete'], true)) {
            throw new InvalidArgumentException('Неизвестное действие страницы.');
        }
        $draft = $this->draft($email, $storeId, $input);
        if ($action === 'publish') {
            $draft->requirePublishable();
        }
        $this->pages->write($email, $storeId, $draft, (string) ($input['revision'] ?? ''), $action);
    }

    public function draft(string $email, string $storeId, array $input): MerchantPageDraft
    {
        $layout = null;
        if (array_key_exists('layout', $input)) {
            if (!is_array($input['layout'])) throw new InvalidArgumentException('Некорректный макет страницы.');
            $layout = $this->layouts->normalize($email, $storeId, $input['layout']);
        } elseif (trim((string) ($input['body'] ?? '')) === '') {
            $layout = $this->pages->findForOwner($email, $storeId, strtolower(trim((string) ($input['slug'] ?? ''))))['draft_layout'] ?? null;
        }
        return new MerchantPageDraft(strtolower(trim((string) ($input['slug'] ?? ''))), trim((string) ($input['title'] ?? '')), trim((string) ($input['body'] ?? '')), $layout);
    }

    private function emptyPage(string $slug, string $title): array
    {
        return ['slug' => $slug, 'draft_title' => $title, 'draft_body' => MerchantPageDraft::templateBody($slug), 'draft_layout' => \App\Tenant\Application\Service\MerchantPageLayout::EMPTY, 'published_layout' => null, 'published_title' => null, 'published_body' => null, 'published_at' => null, 'revision' => '', 'updated_at' => null];
    }
}
