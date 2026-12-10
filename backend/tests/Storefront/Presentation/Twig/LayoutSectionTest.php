<?php

declare(strict_types=1);

namespace App\Tests\Storefront\Presentation\Twig;

use Symfony\Bridge\Twig\Extension\HtmlSanitizerExtension;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Twig\Environment;
use Twig\Loader\FilesystemLoader;
use Twig\TwigFunction;

final class LayoutSectionTest extends KernelTestCase
{
    protected static function getKernelClass(): string { return \App\Kernel::class; }

    protected function setUp(): void
    {
        parent::setUp();
        self::bootKernel(['environment'=>'test', 'debug'=>false]);
    }

    public function testOptionalSectionPresentationIsEscapedAndKeepsExistingContent(): void
    {
        $section = $this->section() + [
            'background_image_id' => 'own-image', 'background_image_url' => "/media/own');color:red;/*<test>.jpg",
            'background_position' => 'top', 'background_overlay' => 45, 'text_tone' => 'light',
            'min_height' => 'viewport', 'content_width' => 'wide',
        ];
        $html = $this->twig()->render('storefront/_layout_section.html.twig', ['layoutSection' => $section]);
        self::assertStringContainsString('has-section-background', $html);
        self::assertStringContainsString('data-section-tone="light"', $html);
        self::assertStringContainsString('data-section-height="viewport"', $html);
        self::assertStringContainsString('data-section-width="wide"', $html);
        self::assertStringContainsString('--layout-section-position:top;', $html);
        self::assertStringContainsString('--layout-section-overlay:0.45;', $html);
        self::assertStringNotContainsString("/media/own');color:red", $html);
        self::assertStringNotContainsString('<test>', $html);
        self::assertStringContainsString('<h2 class="layout-heading size-normal">Existing heading</h2>', $html);
        self::assertStringNotContainsString('<h1', $html);
    }

    public function testLegacySectionDoesNotAcquirePresentationAttributesOrStyles(): void
    {
        $html = $this->twig()->render('storefront/_layout_section.html.twig', ['layoutSection' => $this->section()]);
        foreach (['has-section-background', 'data-section-tone', 'data-section-height', 'data-section-width', '--layout-section-'] as $added) {
            self::assertStringNotContainsString($added, $html);
        }
        self::assertStringContainsString('class="section layout-section"', $html);
    }

    public function testColumnMediaSizingAndResponsiveFlagsAreEscapedAndKeepZeroOverrides(): void
    {
        $section = $this->section();
        $section['rows'][0]['columns'][0] += [
            'background_image_url' => "/media/column');color:red;/*<test>.jpg", 'background' => '#abcdef', 'padding' => 0, 'min_height' => 'tall',
            'responsive' => ['tablet' => ['span' => 5, 'order' => 3, 'hidden' => true], 'mobile' => ['span' => 0, 'order' => 0, 'hidden' => false]],
        ];
        $section['rows'][0]['columns'][0]['elements'][0]['responsive'] = ['tablet' => ['hidden' => true], 'mobile' => ['hidden' => false]];
        $html = $this->twig()->render('storefront/_layout_section.html.twig', ['layoutSection' => $section]);
        foreach (['has-column-background', 'has-responsive-column', 'data-column-height="tall"', 'background-color:#abcdef;', 'padding:0px;',
            'data-row-tablet-grid="custom"', 'data-row-mobile-grid="equal"', '--column-span-tablet:5;', '--column-order-mobile:0;', '--column-display-tablet:none;', '--column-display-mobile:flex;',
            'has-responsive-visibility', '--element-display-tablet:none;', '--element-display-mobile:block;'] as $expected) self::assertStringContainsString($expected, $html);
        self::assertStringNotContainsString('--column-span-mobile:', $html);
        self::assertStringNotContainsString("/media/column');color:red", $html);
        self::assertStringNotContainsString('<test>', $html);
    }

    public function testPositiveColumnSpansOverrideOnlyTheirBreakpointAndZeroKeepsEqualRowGrid(): void
    {
        $section = $this->section();
        $section['rows'][0]['responsive'] = ['tablet' => ['columns' => 1], 'mobile' => ['columns' => 'inherit']];
        $section['rows'][0]['columns'][0]['responsive'] = ['tablet' => ['span' => 0], 'mobile' => ['span' => 6]];
        $html = $this->twig()->render('storefront/_layout_section.html.twig', ['layoutSection' => $section]);
        self::assertStringContainsString('data-row-tablet-grid="equal"', $html);
        self::assertStringContainsString('data-row-mobile-grid="custom"', $html);
        self::assertStringContainsString('--column-span-mobile:6;', $html);
        self::assertStringNotContainsString('--column-span-tablet:', $html);
        $section['rows'][0]['columns'][0]['responsive']['mobile']['span'] = 0;
        $html = $this->twig()->render('storefront/_layout_section.html.twig', ['layoutSection' => $section]);
        self::assertStringContainsString('data-row-tablet-grid="equal"', $html);
        self::assertStringContainsString('data-row-mobile-grid="equal"', $html);
        self::assertStringNotContainsString('grid="custom"', $html);
    }

    public function testMobileBackgroundUsesEscapedUrlAndExplicitZeroLightOverlay(): void
    {
        $section = $this->section() + ['background_image_url' => '/media/desktop.jpg', 'background_overlay' => 60,
            'mobile_background_image_url' => "/media/mobile');color:red;/*<test>.jpg", 'mobile_background_overlay' => 0,
            'mobile_background_position' => 'top', 'background_overlay_tone' => 'dark', 'mobile_background_overlay_tone' => 'light'];
        $html = $this->twig()->render('storefront/_layout_section.html.twig', ['layoutSection' => $section]);
        foreach (['--layout-section-mobile-image:', '--layout-section-mobile-position:top;', '--layout-section-mobile-overlay:0;', '--layout-section-overlay:0.6;', '--layout-section-overlay-rgb:0 0 0;', '--layout-section-mobile-overlay-rgb:255 255 255;'] as $expected) self::assertStringContainsString($expected, $html);
        self::assertStringNotContainsString("/media/mobile');color:red", $html); self::assertStringNotContainsString('<test>', $html);
        $legacy = $this->twig()->render('storefront/_layout_section.html.twig', ['layoutSection' => $this->section() + ['background_image_url' => '/media/desktop.jpg']]);
        self::assertStringNotContainsString('--layout-section-mobile-', $legacy);
        self::assertStringNotContainsString('--layout-section-overlay-rgb', $legacy);
    }

    private function twig(): Environment
    {
        $twig = new Environment(new FilesystemLoader(dirname(__DIR__, 4).'/templates'), ['autoescape' => 'html', 'strict_variables' => true]);
        $twig->addExtension(self::getContainer()->get('twig')->getExtension(HtmlSanitizerExtension::class));
        foreach (['path', 'store_lead_form', 'store_promotion'] as $function) $twig->addFunction(new TwigFunction($function, static fn (): string => ''));
        return $twig;
    }

    private function section(): array
    {
        return ['id' => 'section-one', 'label' => 'Legacy', 'background' => '', 'padding' => null, 'rows' => [[
            'id' => 'row-one', 'gap' => 24, 'columns' => [[
                'id' => 'column-one', 'span' => 12, 'align' => 'top', 'elements' => [[
                    'id' => 'element-one', 'type' => 'heading', 'align' => 'left', 'text' => 'Existing heading', 'color' => '', 'size' => 'normal', 'level' => 2,
                ]],
            ]],
        ]]];
    }
}
