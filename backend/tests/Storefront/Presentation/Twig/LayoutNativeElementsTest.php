<?php

declare(strict_types=1);

namespace App\Tests\Storefront\Presentation\Twig;

use App\Tenant\Application\Service\LayoutDocumentNormalizer;
use App\FileStorage\Application\Dto\StoreMediaFileView;
use App\Storefront\Application\Dto\StorefrontStoreView;
use Symfony\Bridge\Twig\Extension\HtmlSanitizerExtension;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Twig\Environment;
use Twig\Loader\FilesystemLoader;
use Twig\TwigFunction;

final class LayoutNativeElementsTest extends KernelTestCase
{
    protected static function getKernelClass(): string { return \App\Kernel::class; }

    protected function setUp(): void
    {
        parent::setUp();
        self::bootKernel(['environment'=>'test', 'debug'=>false]);
    }

    public function testImageUsesOnePictureSourceAndImageWithEscapedCanonicalUrls(): void
    {
        $images = [
            'desktop'=>new StoreMediaFileView('desktop', 'desktop', '/media/main"photo.webp?x=1&y=2', 'image/webp', 'image', 0, '', '2026-12-10'),
            'mobile'=>new StoreMediaFileView('mobile', 'mobile', '/media/mobile"photo.webp?a=1&b=2', 'image/webp', 'image', 0, '', '2026-12-10'),
        ];
        $html = $this->twig()->render('storefront/_layout_section.html.twig', $this->context([
            ['id'=>'element-picture', 'type'=>'image', 'image_id'=>'desktop', 'mobile_image_id'=>'mobile',
                'image_url'=>'https://forged.test/desktop', 'mobile_image_url'=>'https://forged.test/mobile',
                'alt'=>'<Bouquet & leaves>', 'ratio'=>'portrait', 'fit'=>'contain'],
        ], $images));
        self::assertSame(1, substr_count($html, '<picture '));
        self::assertSame(1, substr_count($html, '<source '));
        self::assertSame(1, substr_count($html, '<img '));
        self::assertStringContainsString('media="(max-width: 640px)" srcset="/media/mobile&quot;photo.webp?a=1&amp;b=2"', $html);
        self::assertStringContainsString('src="/media/main&quot;photo.webp?x=1&amp;y=2"', $html);
        self::assertStringContainsString('alt="&lt;Bouquet &amp; leaves&gt;"', $html);
        self::assertStringContainsString('ratio-portrait fit-contain', $html);
        self::assertStringContainsString('data-layout-empty="0"', $html);
        self::assertStringNotContainsString('forged.test', $html);
    }

    public function testMobileOnlyImageAlsoProvidesTheDesktopFallbackSource(): void
    {
        $images = ['mobile'=>new StoreMediaFileView('mobile', 'mobile', '/media/mobile.webp?x=1&y=2', 'image/webp', 'image', 0, '', '2026-12-10')];
        $html = $this->twig()->render('storefront/_layout_section.html.twig', $this->context([
            ['id'=>'element-mobile', 'type'=>'image', 'mobile_image_id'=>'mobile', 'image_url'=>'https://forged.test/desktop', 'alt'=>'Mobile bouquet'],
        ], $images));
        self::assertSame(1, substr_count($html, '<picture '));
        self::assertSame(1, substr_count($html, '<source '));
        self::assertSame(1, substr_count($html, '<img '));
        self::assertStringContainsString('src="/media/mobile.webp?x=1&amp;y=2"', $html);
        self::assertStringContainsString('data-layout-empty="0"', $html);
        self::assertStringNotContainsString('forged.test', $html);
    }

    public function testDesktopOnlyImageKeepsItsSingleImageMarkup(): void
    {
        $images = ['desktop'=>new StoreMediaFileView('desktop', 'desktop', '/media/desktop.webp', 'image/webp', 'image', 0, '', '2026-12-10')];
        $html = $this->twig()->render('storefront/_layout_section.html.twig', $this->context([
            ['id'=>'element-desktop', 'type'=>'image', 'image_id'=>'desktop', 'alt'=>'Desktop bouquet'],
        ], $images));
        self::assertStringNotContainsString('<picture', $html);
        self::assertStringNotContainsString('<source', $html);
        self::assertSame(1, substr_count($html, '<img '));
        self::assertStringContainsString('src="/media/desktop.webp"', $html);
    }

    public function testContactsEscapePublicStoreValuesWithoutUsingPrivateAccountData(): void
    {
        $store = new StorefrontStoreView('store', 'tenant', 'Public shop', 'shop', 'shop.test',
            contactEmail:'sales@example.test" onclick="bad', contactPhone:'+7 (999) " onmouseover="bad',
            contactCity:'<Public city>', contactAddress:"<script>address()</script>\nDoor & more");
        $html = $this->twig()->render('storefront/_layout_section.html.twig', $this->context([
            ['id'=>'element-contacts', 'type'=>'contacts', 'title'=>'<Contacts>'],
        ]) + ['store'=>$store, 'account'=>['email'=>'PRIVATE_EMAIL'], 'settings'=>['contactEmail'=>'PRIVATE_EMAIL', 'contactAddress'=>'PRIVATE_ADDRESS']]);
        foreach (['&lt;Contacts&gt;', '&lt;Public city&gt;', '&lt;script&gt;address()&lt;/script&gt;<br', 'Door &amp; more',
            'href="mailto:sales@example.test&quot; onclick=&quot;bad"', 'onmouseover=&quot;bad'] as $escaped) self::assertStringContainsString($escaped, $html);
        foreach (['<script>', '" onclick="', '" onmouseover="', 'PRIVATE_EMAIL', 'PRIVATE_ADDRESS'] as $unsafe) self::assertStringNotContainsString($unsafe, $html);
    }

    public function testEmptyPublicContactsDoNotFallBackToPrivateAccountFields(): void
    {
        $html = $this->twig()->render('storefront/_layout_section.html.twig', $this->context([
            ['id'=>'element-contacts', 'type'=>'contacts', 'title'=>'Hidden title'],
        ]) + ['store'=>new StorefrontStoreView('store', 'tenant', 'Public shop', 'shop', 'shop.test'),
            'account'=>['email'=>'PRIVATE_EMAIL', 'phone'=>'PRIVATE_PHONE'], 'settings'=>['contactEmail'=>'PRIVATE_EMAIL', 'contactAddress'=>'PRIVATE_ADDRESS']]);
        self::assertStringContainsString('data-layout-empty="1"', $html);
        foreach (['class="layout-contacts"', 'Hidden title', 'PRIVATE_EMAIL', 'PRIVATE_PHONE', 'PRIVATE_ADDRESS'] as $absent) self::assertStringNotContainsString($absent, $html);
    }

    public function testCategoriesUseViewDataScopedRouteAndExistingThemeImages(): void
    {
        $calls = [];
        $twig = $this->twig(static function (string $route, array $parameters) use (&$calls): string {
            $calls[] = [$route, $parameters];
            return '/preview/'.rawurlencode($parameters['storeSlug']).'/category/'.rawurlencode($parameters['categorySlug']);
        });
        $html = $twig->render('storefront/_layout_section.html.twig', $this->context([
            ['id' => 'element-categories', 'type' => 'categories', 'title' => '<Catalog>', 'columns' => 4, 'mobile_columns' => 2, 'image_ratio' => 'portrait', 'image_fit' => 'contain'],
        ]) + [
            'view' => ['categories' => [['name' => '<Roses>', 'slug' => 'roses'], ['name' => 'No photo', 'slug' => 'without-photo']]],
            'store' => ['themeSettings' => ['category_images' => ['roses' => ['image_url' => '/media/rose.jpg?x=1&y=2']]]],
            'storefront_category_route' => 'owner_preview_storefront_category', 'storefront_route_slug' => 'own-store',
        ]);
        self::assertSame([
            ['owner_preview_storefront_category', ['storeSlug' => 'own-store', 'categorySlug' => 'roses']],
            ['owner_preview_storefront_category', ['storeSlug' => 'own-store', 'categorySlug' => 'without-photo']],
        ], $calls);
        foreach (['&lt;Catalog&gt;', '&lt;Roses&gt;', '/preview/own-store/category/roses', '/media/rose.jpg?x=1&amp;y=2', '--layout-category-columns:4', '--layout-category-mobile-columns:2', 'ratio-portrait fit-contain'] as $text) self::assertStringContainsString($text, $html);
        self::assertSame(1, substr_count($html, '<img '));
        self::assertStringNotContainsString('src=""', $html);
    }

    public function testCategoriesPreferPreviewThemeImagesAndUseAllRouteFamilies(): void
    {
        foreach (['storefront_category', 'host_storefront_category', 'local_host_storefront_category', 'template_demo_storefront_category', 'owner_preview_storefront_category'] as $route) {
            $twig = $this->twig(static fn (string $name, array $parameters): string => '/'.$name.'/'.$parameters['storeSlug'].'/'.$parameters['categorySlug']);
            $html = $twig->render('storefront/_layout_section.html.twig', $this->context([['id' => 'element-categories', 'type' => 'categories']]) + [
                'view' => ['categories' => [['name' => 'Flowers', 'slug' => 'flowers']]],
                'theme' => ['category_images' => ['flowers' => ['image_url' => '/media/draft.jpg']]],
                'store' => ['themeSettings' => ['category_images' => ['flowers' => ['image_url' => '/media/published.jpg']]]],
                'storefront_category_route' => $route, 'storefront_route_slug' => 'scoped-store',
            ]);
            self::assertStringContainsString('/'.$route.'/scoped-store/flowers', $html);
            self::assertStringContainsString('/media/draft.jpg', $html);
            self::assertStringNotContainsString('/media/published.jpg', $html);
        }
    }

    public function testAccordionEscapesPlainTextAddsLineBreaksAndOmitsIncompleteDraftItems(): void
    {
        $html = $this->twig()->render('storefront/_layout_section.html.twig', $this->context([[
            'id' => 'element-accordion', 'type' => 'accordion', 'items' => [
                ['id' => 'question-one', 'title' => '<Question>', 'text' => "<script>alert(1)</script>\nSecond & line"],
                ['id' => 'question-empty', 'title' => '', 'text' => ''],
                ['id' => 'question-no-title', 'title' => '', 'text' => 'Draft answer'],
                ['id' => 'question-no-text', 'title' => 'Draft question', 'text' => ''],
            ],
        ]]));
        self::assertSame(1, substr_count($html, '<details '));
        self::assertStringContainsString('<summary>&lt;Question&gt;</summary>', $html);
        self::assertStringContainsString('&lt;script&gt;alert(1)&lt;/script&gt;<br', $html);
        self::assertStringContainsString('Second &amp; line', $html);
        foreach (['<script>', 'Draft answer', 'Draft question', 'question-empty', 'question-no-title', 'question-no-text'] as $omitted) self::assertStringNotContainsString($omitted, $html);
    }

    public function testEmptyNewElementsDoNotMakeEmptySectionsVisible(): void
    {
        foreach ([['id' => 'element-empty', 'type' => 'categories'], ['id' => 'element-empty', 'type' => 'accordion'],
            ['id' => 'element-empty', 'type' => 'accordion', 'items' => [['id' => 'question-one', 'title' => ' ', 'text' => ' ']]]] as $element) {
            $html = $this->twig()->render('storefront/_layout_section.html.twig', $this->context([$element]));
            self::assertStringContainsString('data-layout-empty="1"', $html);
            self::assertStringNotContainsString('<nav ', $html);
            self::assertStringNotContainsString('<details ', $html);
        }
    }

    public function testOptionalVerticalAlignmentEmitsOnlyExplicitValues(): void
    {
        $context = $this->context();
        self::assertStringNotContainsString('data-section-align', $this->twig()->render('storefront/_layout_section.html.twig', $context));
        foreach (['top', 'center', 'bottom'] as $alignment) {
            $context['layoutSection']['vertical_alignment'] = $alignment;
            self::assertStringContainsString('data-section-align="'.$alignment.'"', $this->twig()->render('storefront/_layout_section.html.twig', $context));
        }
    }

    public function testEmptyHtmlDoesNotRenderIframeOrHideFilledNeighborElements(): void
    {
        $context = $this->context([
            ['id' => 'html-empty', 'type' => 'html', 'html' => ''],
            ['id' => 'heading-filled', 'type' => 'heading', 'text' => 'Heading'],
            ['id' => 'accordion-filled', 'type' => 'accordion', 'items' => [['id' => 'question-one', 'title' => 'Question', 'text' => 'Answer']]],
        ]);
        $html = $this->twig()->render('storefront/_layout_section.html.twig', $context);
        self::assertStringContainsString('data-layout-element="html-empty" data-layout-type="html" data-layout-empty="1"', $html);
        self::assertStringNotContainsString('<iframe', $html);
        self::assertStringContainsString('data-layout-element="heading-filled" data-layout-type="heading" data-layout-empty="0"', $html);
        self::assertStringContainsString('>Heading</h2>', $html);
        self::assertStringContainsString('<summary>Question</summary>', $html);

        $filled = $this->twig()->render('storefront/_layout_section.html.twig', $this->context([['id' => 'html-filled', 'type' => 'html', 'html' => '<p>Content</p>']]));
        self::assertStringContainsString('data-layout-empty="0"', $filled);
        self::assertStringContainsString('<iframe', $filled);
    }

    private function context(array $elements = [], array $images = []): array
    {
        $document = ['version' => 1, 'sections' => [['id' => 'section-one', 'rows' => [['id' => 'row-one', 'columns' => [['id' => 'column-one', 'span' => 12, 'elements' => $elements]]]]]]];
        return ['layoutSection' => (new LayoutDocumentNormalizer())->normalize($document, $images, [])['sections'][0]];
    }

    private function twig(?callable $path = null): Environment
    {
        $twig = new Environment(new FilesystemLoader(dirname(__DIR__, 4).'/templates'), ['autoescape' => 'html', 'strict_variables' => true]);
        $twig->addExtension(self::getContainer()->get('twig')->getExtension(HtmlSanitizerExtension::class));
        $twig->addFunction(new TwigFunction('path', $path ?? static fn (): string => ''));
        foreach (['store_lead_form', 'store_promotion'] as $name) $twig->addFunction(new TwigFunction($name, static fn (): string => ''));
        return $twig;
    }
}
