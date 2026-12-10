<?php

declare(strict_types=1);

namespace App\Tests\Storefront\Presentation;

use App\FileStorage\Application\Dto\StoreMediaFileView;
use App\Tenant\Application\Service\NativeMediaElementNormalizer;
use PHPUnit\Framework\TestCase;
use Twig\Environment;
use Twig\Loader\FilesystemLoader;

final class NativeMediaElementTemplateTest extends TestCase
{
    public function testEmptyDraftsRenderNoPublicMarkup(): void
    {
        foreach (['panel', 'overlay', 'grid', 'gallery'] as $type) self::assertSame('', trim($this->render($type, [])));
        self::assertSame('', trim($this->render('panel', ['url'=>'/catalog', 'alt'=>'Unrendered alt'])));
        self::assertSame('', trim($this->render('grid', ['items'=>[['id'=>'empty-item']]])));
        self::assertSame('', trim($this->render('gallery', ['items'=>[['id'=>'no-photo', 'title'=>'Draft caption']]])));
    }

    public function testPanelAndOverlayEscapeCopyAndRenderCanonicalImagesAndLinks(): void
    {
        foreach (['panel', 'overlay'] as $type) {
            $html = $this->render($type, ['image_id'=>'photo', 'image_url'=>'https://forged.test', 'title'=>'<script>bad()</script>', 'meta'=>'<b>Meta</b>', 'text'=>"First\nSecond", 'url'=>'/catalog?a=1&b=2', 'button_label'=>'Choose <flowers>', 'style'=>'card', 'ratio'=>'portrait', 'image_position'=>'right', 'tone'=>'light', 'overlay'=>65]);
            self::assertStringNotContainsString('<script>', $html);
            self::assertStringContainsString('&lt;script&gt;bad()&lt;/script&gt;', $html);
            self::assertStringContainsString('&lt;b&gt;Meta&lt;/b&gt;', $html);
            self::assertStringContainsString('Choose &lt;flowers&gt;', $html);
            self::assertStringContainsString('/files/canonical.webp', $html);
            self::assertStringNotContainsString('forged.test', $html);
            self::assertStringContainsString('href="/catalog?a=1&amp;b=2"', $html);
            self::assertStringContainsString('style-card position-right tone-light', $html);
            self::assertStringContainsString('--layout-media-ratio:3 / 4', $html);
            self::assertStringContainsString('--layout-media-overlay:0.65', $html);
            self::assertStringContainsString('First<br', $html);
            self::assertSame(1, substr_count($html, '<a '));
        }
    }

    public function testLinkedPanelsNeverNestACtaInsideTheCardLink(): void
    {
        $html = $this->render('panel', ['image_id'=>'photo', 'title'=>'Flowers', 'url'=>'/flowers']);
        self::assertStringContainsString('<a class="layout-media-panel', $html);
        self::assertSame(1, substr_count($html, '<a '));
        self::assertStringNotContainsString('layout-media-button', $html);
    }

    public function testGridUsesPanelsAndGroupDisplaySettingsWhileHidingEmptyItems(): void
    {
        $html = $this->render('grid', ['columns'=>4, 'mobile_columns'=>2, 'ratio'=>'square', 'fit'=>'contain', 'style'=>'card', 'items'=>[
            ['id'=>'first-item', 'image_id'=>'photo', 'title'=>'First', 'ratio'=>'portrait', 'fit'=>'cover'], ['id'=>'empty-item'],
        ]]);
        self::assertStringContainsString('layout-media-grid', $html);
        self::assertStringContainsString('layout-media-panel style-card', $html);
        self::assertStringContainsString('--layout-media-columns:4;--layout-media-mobile-columns:2', $html);
        self::assertStringContainsString('--layout-media-ratio:1 / 1;--layout-media-fit:contain', $html);
        self::assertStringContainsString('data-media-item="first-item"', $html);
        self::assertStringNotContainsString('data-media-item="empty-item"', $html);
    }

    public function testGalleryRendersAnImageAndOptionalSafeCaptionWithoutLightboxControls(): void
    {
        $html = $this->render('gallery', ['items'=>[
            ['id'=>'photo-item', 'image_id'=>'photo', 'title'=>'Caption', 'url'=>'https://example.test/photo'],
            ['id'=>'image-only', 'image_id'=>'photo'], ['id'=>'no-photo', 'title'=>'Hidden caption'],
        ]]);
        self::assertSame(2, substr_count($html, '<figure '));
        self::assertSame(1, substr_count($html, '<figcaption '));
        self::assertStringContainsString('href="https://example.test/photo"', $html);
        self::assertStringNotContainsString('Hidden caption', $html);
        self::assertStringNotContainsString('lightbox', $html);
        self::assertStringNotContainsString('<button', $html);
    }

    private function render(string $type, array $input): string
    {
        $images = ['photo'=>new StoreMediaFileView('photo', 'photo', '/files/canonical.webp', 'image/webp', 'image', 0, '', '2026-12-10')];
        $element = ['id'=>'test-element', 'type'=>$type] + NativeMediaElementNormalizer::normalize($type, $input, $images);
        $twig = new Environment(new FilesystemLoader(dirname(__DIR__, 3).'/templates'), ['strict_variables'=>true, 'autoescape'=>'html']);
        return $twig->render('storefront/_layout_media_element.html.twig', ['element'=>$element]);
    }
}
