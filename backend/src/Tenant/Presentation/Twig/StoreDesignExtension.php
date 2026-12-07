<?php
declare(strict_types=1);
namespace App\Tenant\Presentation\Twig;

use App\Tenant\Application\Service\StoreDesignTokens;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

final class StoreDesignExtension extends AbstractExtension
{
    public function getFunctions(): array
    {
        return [new TwigFunction('store_contrast_text', StoreDesignTokens::buttonTextColor(...))];
    }
}
