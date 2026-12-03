<?php

declare(strict_types=1);

namespace App\Tests\Tenant\Application\Service;

use App\FileStorage\Application\Dto\StoreMediaFileView;
use App\Tenant\Application\Exception\InvalidTenantInput;
use App\Tenant\Application\Service\LayoutDocumentNormalizer;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class LayoutDocumentNormalizerTest extends TestCase
{
    private function document(array $elements = []): array
    {
        return ['version' => 1, 'sections' => [['id' => 'section-one', 'rows' => [['id' => 'row-one', 'columns' => [['id' => 'column-one', 'span' => 12, 'elements' => $elements]]]]]]];
    }

    public function testCanonicalDefaultsAndUnknownKeysAreRemoved(): void
    {
        $document = $this->document([['id' => 'element-one', 'type' => 'heading', 'text' => ' <script>alert(1)</script> ', 'html' => '<b>no</b>']]);
        $document['css'] = 'body{display:none}';
        $result = (new LayoutDocumentNormalizer())->normalize($document, [], []);
        self::assertArrayNotHasKey('css', $result);
        self::assertNull($result['sections'][0]['padding']);
        self::assertSame(24, $result['sections'][0]['rows'][0]['gap']);
        self::assertSame(['id' => 'element-one', 'type' => 'heading', 'align' => 'left', 'text' => '<script>alert(1)</script>', 'color' => '', 'size' => 'normal', 'level' => 2], $result['sections'][0]['rows'][0]['columns'][0]['elements'][0]);
        self::assertSame($result, (new LayoutDocumentNormalizer())->normalize($result, [], []));
    }

    public function testAllElementTypesAndAuthoritativeMediaUrl(): void
    {
        $image = new StoreMediaFileView('own-image', 'image.jpg', '/media/own.jpg', 'image/jpeg', 'image', 10, '', '2026-12-03');
        $elements = [
            ['id' => 'element-text', 'type' => 'text', 'text' => "Line one\nLine two", 'color' => '#ABCDEF'],
            ['id' => 'element-image', 'type' => 'image', 'image_id' => 'own-image', 'image_url' => 'https://foreign.test/a.jpg', 'alt' => 'Photo', 'ratio' => 'square'],
            ['id' => 'element-button', 'type' => 'button', 'label' => 'Buy', 'url' => '/products?a=1&b=2', 'new_tab' => true],
            ['id' => 'element-products', 'type' => 'products', 'block_id' => 'featured', 'columns' => 3, 'layout' => 'carousel'],
        ];
        $result = (new LayoutDocumentNormalizer())->normalize($this->document($elements), ['own-image' => $image], ['featured']);
        $actual = $result['sections'][0]['rows'][0]['columns'][0]['elements'];
        self::assertSame('#abcdef', $actual[0]['color']);
        self::assertSame('/media/own.jpg', $actual[1]['image_url']);
        self::assertTrue($actual[2]['new_tab']);
        self::assertSame(3, $actual[3]['columns']);
    }

    #[DataProvider('invalidElements')]
    public function testInvalidElementsAreRejected(array $element): void
    {
        $this->expectException(InvalidTenantInput::class);
        (new LayoutDocumentNormalizer())->normalize($this->document([['id' => 'element-one'] + $element]), [], ['featured']);
    }

    public static function invalidElements(): iterable
    {
        yield 'unknown type' => [['type' => 'script']];
        yield 'oversized HTML' => [['type' => 'html', 'html' => str_repeat('x', 16001)]];
        yield 'HTML height' => [['type' => 'html', 'height' => 1201]];
        yield 'h1' => [['type' => 'heading', 'level' => 1]];
        yield 'oversized text' => [['type' => 'text', 'text' => str_repeat('x', 4001)]];
        yield 'css injection' => [['type' => 'text', 'color' => 'red;display:none']];
        yield 'foreign media' => [['type' => 'image', 'image_id' => 'another-store']];
        yield 'missing products' => [['type' => 'products', 'block_id' => 'missing']];
        yield 'wrong columns type' => [['type' => 'products', 'block_id' => 'featured', 'columns' => '3']];
        foreach (['javascript:alert(1)', '//evil.test', '/\\evil.test', "https://good.test/\nwrong", 'data:text/html,test', 'ftp://example.test/a'] as $url) yield $url => [['type' => 'button', 'url' => $url]];
    }

    public function testMalformedStructuresAreRejected(): void
    {
        $valid = $this->document();
        $cases = [];
        $cases[] = ['version' => 2, 'sections' => []];
        $cases[] = ['version' => '1', 'sections' => []];
        $cases[] = ['version' => 1, 'sections' => ['key' => []]];
        $cases[] = ['version' => 1, 'sections' => [false]];
        $cases[] = ['version' => 1, 'sections' => [['id' => 'section-one', 'rows' => []]]];
        $duplicate = $valid; $duplicate['sections'][0]['rows'][0]['id'] = 'section-one'; $cases[] = $duplicate;
        $width = $valid; $width['sections'][0]['rows'][0]['columns'][0]['span'] = 11; $cases[] = $width;
        $padding = $valid; $padding['sections'][0]['padding'] = 7; $cases[] = $padding;
        $gap = $valid; $gap['sections'][0]['rows'][0]['gap'] = 9; $cases[] = $gap;
        $oversize = $valid; $oversize['ignored'] = str_repeat('x', 131073); $cases[] = $oversize;
        foreach ($cases as $case) {
            try { (new LayoutDocumentNormalizer())->normalize($case, [], []); self::fail('Invalid document accepted'); }
            catch (InvalidTenantInput $exception) { self::assertSame('layout_document', $exception->field); }
        }
    }

    public function testColumnAndTotalLimits(): void
    {
        $elements = [];
        for ($i = 0; $i < 13; ++$i) $elements[] = ['id' => 'element-' . $i, 'type' => 'text'];
        $this->expectException(InvalidTenantInput::class);
        (new LayoutDocumentNormalizer())->normalize($this->document($elements), [], []);
    }

    public function testSurfacesAndHtmlStayCanonical(): void
    {
        $document = $this->document([['id' => 'element-html', 'type' => 'html', 'html' => '<b>Hello</b><script>alert(1)</script>'], ['id' => 'element-line', 'type' => 'divider']]);
        $document['sections'][0] += ['surface' => 'catalog', 'placement' => 'before', 'visibility' => 'all'];
        $normalizer = new LayoutDocumentNormalizer();
        $result = $normalizer->normalize($document, [], []);
        self::assertSame('catalog', $result['sections'][0]['surface']);
        self::assertSame('before', $result['sections'][0]['placement']);
        self::assertSame('all', $result['sections'][0]['visibility']);
        self::assertSame('<b>Hello</b><script>alert(1)</script>', $result['sections'][0]['rows'][0]['columns'][0]['elements'][0]['html']);
        self::assertSame($result, $normalizer->normalize($result, [], []));
        $document['sections'][0]['surface'] = 'checkout';
        $this->expectException(InvalidTenantInput::class);
        $normalizer->normalize($document, [], []);
    }

    public function testSectionLimitIsPerSurface(): void
    {
        $sections = [];
        foreach (['home', 'catalog', 'product'] as $surface) for ($i = 0; $i < 8; ++$i) {
            $section = $this->document()['sections'][0];
            $section['id'] = 'section-'.$surface.'-'.$i; $section['surface'] = $surface;
            $section['rows'][0]['id'] = 'row-'.$surface.'-'.$i;
            $section['rows'][0]['columns'][0]['id'] = 'column-'.$surface.'-'.$i;
            $sections[] = $section;
        }
        self::assertCount(24, (new LayoutDocumentNormalizer())->normalize(['version' => 1, 'sections' => $sections], [], [])['sections']);
        $sections[0]['surface'] = 'catalog';
        $this->expectException(InvalidTenantInput::class);
        (new LayoutDocumentNormalizer())->normalize(['version' => 1, 'sections' => $sections], [], []);
    }

    public function testPageLayoutsAreIndependentAndKeepPlacementAndVisibility(): void
    {
        $document = $this->document([['id' => 'element-text', 'type' => 'text', 'text' => 'Page text']]);
        $document['sections'][0] += ['placement' => 'before', 'enabled' => false];
        $normalizer = new LayoutDocumentNormalizer();
        $result = $normalizer->normalize($document, [], [], true);
        self::assertSame('page', $result['sections'][0]['surface']);
        self::assertSame('before', $result['sections'][0]['placement']);
        self::assertFalse($result['sections'][0]['enabled']);
        self::assertSame($result, $normalizer->normalize($result, [], [], true));
        $this->expectException(InvalidTenantInput::class);
        $normalizer->normalize($result, [], []);
    }

    public function testPageCannotPointItsSectionsAtAnotherSurface(): void
    {
        $document = $this->document(); $document['sections'][0]['surface'] = 'catalog';
        $this->expectException(InvalidTenantInput::class);
        (new LayoutDocumentNormalizer())->normalize($document, [], [], true);
    }
}
