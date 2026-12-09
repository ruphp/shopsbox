<?php
declare(strict_types=1);
namespace App\Tenant\Presentation\Http;

use App\Storefront\Application\TemplateDemoFactory;
use Symfony\Component\HttpFoundation\Session\SessionInterface;

final class TemplateChoiceSession
{
    public static function consume(SessionInterface $session): ?string
    {
        $choice = $session->remove('shopsbox_template_choice');
        if (!is_array($choice) || !is_int($choice['time'] ?? null) || $choice['time'] < time() - 86400 || !is_string($choice['slug'] ?? null)) return null;
        try { $selection = (new TemplateDemoFactory())->selection($choice['slug']); }
        catch (\InvalidArgumentException) { return null; }
        return '/owner/store/appearance?'.http_build_query(['kit' => $selection['theme'], 'kit_style' => $selection['style']]);
    }
}
