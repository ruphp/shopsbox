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
    public function testSinglePublicEmbedWithoutSeparateHelpRuntime(): void
    {
        $html = $this->render('owner_product_edit', new OwnerHelpPages(14, 5, true));
        $dom = new \DOMDocument();
        $dom->loadHTML($html);
        $scripts = $dom->getElementsByTagName('script');
        self::assertCount(1, $scripts);
        $script = $scripts->item(0);
        self::assertSame('/assets/sitewidget-embed.js?v=20261210-two-step-no-tour', $script->getAttribute('src'));
        self::assertTrue($script->hasAttribute('defer'));
        self::assertSame('5', $script->getAttribute('data-owner-intro-tour'));
        self::assertFalse($script->hasAttribute('data-sitewidget-csrf'));
        self::assertStringNotContainsString('owner-help.js', $html);
        self::assertStringNotContainsString('sitewidget-help-v1.js', $html);
        self::assertStringNotContainsString('sitewidget.ru/widget.js', $html);
        self::assertStringNotContainsString('private-query', $html);
    }

    public function testDisabledFeatureDoesNotLoadWidgetButAllOwnerLayoutsCan(): void
    {
        self::assertStringNotContainsString('<script', $this->render('owner_dashboard', new OwnerHelpPages()));
        foreach (['owner_dashboard', 'owner_orders', 'owner_service', 'owner_delivery_settings'] as $route) {
            self::assertStringContainsString('/assets/sitewidget-embed.js', $this->render($route, new OwnerHelpPages(14, 5, true)));
        }
    }

    public function testDisabledHistoryDoesNotExposeCsrfConfiguration(): void
    {
        $html = $this->render('owner_dashboard', new OwnerHelpPages(14, 5, false));
        self::assertStringContainsString('/assets/sitewidget-embed.js', $html);
        self::assertStringNotContainsString('data-sitewidget-history', $html);
        self::assertStringNotContainsString('data-sitewidget-csrf', $html);
    }

    public function testBootstrapUsesExistingPublicContractAndCanvasIsUnchanged(): void
    {
        $root = dirname(__DIR__, 4);
        $script = file_get_contents($root.'/public/assets/sitewidget-embed.js');
        foreach (['https://sitewidget.ru/api', 'https://sitewidget.ru/static', 'https://sitewidget.ru/custom', 'wss://sitewidget.ru/ws-support', 'publicKey: 14', '_user: {id: null, role: null, name: null, email: null}', 'https://sitewidget.ru/static/lib.js'] as $value) self::assertStringContainsString($value, $script);
        self::assertStringNotContainsString('SiteWidgetHelp', $script);
        self::assertStringNotContainsString('/owner/help/', $script);
        self::assertStringNotContainsString('owner_help_scripts', file_get_contents($root.'/templates/tenant/appearance_canvas.html.twig'));
        self::assertStringContainsString('window.top !== window.self', $script);
    }

    public function testPrivateProfileIsJsonEncodedWithoutExecutableMarkupOrLegacyIdentity(): void
    {
        $profile=['context'=>str_repeat('a',64),'email'=>'owner@example.test','name'=>'</script><script>alert(1)</script>','phone'=>'+79991234567'];
        $html=$this->render('owner_dashboard',new OwnerHelpPages(14,5,false),$profile);
        self::assertStringNotContainsString('<script>alert(1)</script>',$html);
        $dom=new \DOMDocument();$dom->loadHTML($html);$xp=new \DOMXPath($dom);
        $node=$xp->query('//script[@data-owner-support-profile]')->item(0);
        self::assertNotNull($node);
        self::assertSame('application/json',$node->getAttribute('type'));
        self::assertSame($profile,json_decode($node->textContent,true,512,JSON_THROW_ON_ERROR));
        self::assertStringNotContainsString('is_uuid',$html);
    }

    private function render(string $route, OwnerHelpPages $help, ?array $profile=null): string
    {
        $twig = new Environment(new FilesystemLoader(dirname(__DIR__, 4).'/templates'), ['strict_variables' => true]);
        $twig->addFunction(new TwigFunction('owner_launch_progress', static fn () => null));
        $twig->addFunction(new TwigFunction('owner_support_profile', static fn () => $profile));
        $twig->addFunction(new TwigFunction('csrf_token', static function (string $id): string {
            self::assertSame('owner-help-events', $id);
            return 'csrf-test';
        }));
        $request = Request::create('https://shopsbox.ru/owner/products/private-id?private-query=secret');
        $request->attributes->set('_route', $route);
        return $twig->render('tenant/_owner_help_scripts.html.twig', ['owner_help' => $help, 'app' => ['request' => $request]]);
    }
}
