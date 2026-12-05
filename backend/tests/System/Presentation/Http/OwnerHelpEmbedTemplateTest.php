<?php

declare(strict_types=1);

namespace App\Tests\System\Presentation\Http;

use App\System\Application\Service\OwnerHelpPages;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Twig\Environment;
use Twig\Loader\FilesystemLoader;
use Twig\TwigFunction;

final class OwnerHelpEmbedTemplateTest extends TestCase
{
    public function testSingleProviderScriptReceivesOnlyCanonicalContext(): void
    {
        $html = $this->render('owner_product_edit', new OwnerHelpPages(14, 5, true));
        $dom = new \DOMDocument();
        $dom->loadHTML($html);
        $scripts = $dom->getElementsByTagName('script');
        self::assertCount(1, $scripts);
        $script = $scripts->item(0);
        self::assertSame('https://sitewidget.ru/widget.js', $script->getAttribute('src'));
        self::assertTrue($script->hasAttribute('defer'));
        self::assertTrue($script->hasAttribute('data-sitewidget-embed'));
        self::assertSame('anonymous', $script->getAttribute('crossorigin'));
        self::assertSame('no-referrer', $script->getAttribute('referrerpolicy'));
        self::assertSame('14', $script->getAttribute('data-sitewidget-key'));
        self::assertSame('/owner/products/edit', $script->getAttribute('data-sitewidget-path'));
        self::assertSame(array_keys(OwnerHelpPages::TARGETS), json_decode($script->getAttribute('data-sitewidget-paths'), true, flags: JSON_THROW_ON_ERROR));
        self::assertSame('account', $script->getAttribute('data-sitewidget-history'));
        self::assertSame('csrf-test', $script->getAttribute('data-sitewidget-csrf'));
        self::assertStringNotContainsString('owner-help.js', $html);
        self::assertStringNotContainsString('sitewidget-help-v1.js', $html);
        self::assertStringNotContainsString('private-query', $html);
    }

    public function testDisabledAndUnknownRoutesDoNotLoadWidget(): void
    {
        self::assertStringNotContainsString('<script', $this->render('owner_dashboard', new OwnerHelpPages()));
        self::assertStringNotContainsString('<script', $this->render('owner_store_appearance_canvas', new OwnerHelpPages(14, 5, true)));
    }

    public function testDisabledHistoryDoesNotExposeCsrfConfiguration(): void
    {
        $html = $this->render('owner_dashboard', new OwnerHelpPages(14, 5, false));
        self::assertStringContainsString('data-sitewidget-embed', $html);
        self::assertStringNotContainsString('data-sitewidget-history', $html);
        self::assertStringNotContainsString('data-sitewidget-csrf', $html);
    }

    private function render(string $route, OwnerHelpPages $help): string
    {
        $twig = new Environment(new FilesystemLoader(dirname(__DIR__, 4).'/templates'), ['strict_variables' => true]);
        $twig->addFunction(new TwigFunction('csrf_token', static function (string $id): string {
            self::assertSame('owner-help-events', $id);
            return 'csrf-test';
        }));
        $request = Request::create('https://shopsbox.ru/owner/products/private-id?private-query=secret');
        $request->attributes->set('_route', $route);
        return $twig->render('tenant/_owner_help_scripts.html.twig', ['owner_help' => $help, 'app' => ['request' => $request]]);
    }
}
