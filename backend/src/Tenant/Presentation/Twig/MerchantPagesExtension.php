<?php

declare(strict_types=1);

namespace App\Tenant\Presentation\Twig;

use App\Tenant\Application\Contracts\MerchantPagesRepository;
use App\Tenant\Domain\MerchantPageDraft;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

final class MerchantPagesExtension extends AbstractExtension
{
    public function __construct(private readonly MerchantPagesRepository $pages)
    {
    }

    public function getFunctions(): array
    {
        return [new TwigFunction('merchant_page_links', $this->links(...))];
    }

    public function links(string $storeId, string $storeSlug, bool $onSubdomain): array
    {
        return array_map(static fn (array $page): array => $page + ['path' => MerchantPageDraft::publicPath($page['slug'], $storeSlug, $onSubdomain)], $this->pages->publicLinks($storeId));
    }
}
