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
    public function testContactsKeepUserSpecifiedSpacingAndAdditionalNumbers(): void
    {
        $document = $this->document();
        $document['sections'][0]['rows'][0]['columns'][0]['elements'] = [[
            'id'=>'contacts', 'type'=>'contacts', 'contact_gap'=>0,
            'extra_phones'=>['+7 (900) 444-55-66', '+7 900 222-33-44'],
        ]];
        $normalized = (new LayoutDocumentNormalizer())->normalize($document, [], []);
        $contacts = $normalized['sections'][0]['rows'][0]['columns'][0]['elements'][0];
        self::assertSame(0, $contacts['contact_gap']);
        self::assertSame(['+7 (900) 444-55-66', '+7 900 222-33-44'], $contacts['extra_phones']);
    }

    public function testContactLinksWorkOnButtonsListsAndIcons(): void
    {
        $document = $this->document();
        $document['sections'][0]['rows'][0]['columns'][0]['elements'] = [
            ['id'=>'phone-button','type'=>'button','label'=>'Позвонить','url'=>'tel:+79001112233'],
            ['id'=>'email-list','type'=>'list','items'=>[['id'=>'email-item','text'=>'Написать','url'=>'mailto:shop@example.test']]],
            ['id'=>'phone-icon','type'=>'icon','icon'=>'smartphone','url'=>'tel:+7(900)111-22-33'],
        ];
        $normalizer = new LayoutDocumentNormalizer();
        [$button, $list, $icon] = $normalizer->normalize($document, [], [])['sections'][0]['rows'][0]['columns'][0]['elements'];
        self::assertSame('tel:+79001112233', $button['url']);
        self::assertSame('mailto:shop@example.test', $list['items'][0]['url']);
        self::assertSame('tel:+7(900)111-22-33', $icon['url']);
        $document['sections'][0]['rows'][0]['columns'][0]['elements'][0]['url'] = 'mailto:shop@example.test?subject=unexpected';
        $this->expectException(InvalidTenantInput::class);
        $normalizer->normalize($document, [], []);
    }

    public function testEachHeaderGridAllowsOnlyOneSectionAndRetainsColumnWidths(): void
    {
        $document = $this->document();
        $document['sections'][0]['surface'] = 'header-desktop-grid';
        $document['sections'][0]['rows'][0]['columns'] = [
            ['id'=>'grid-left', 'span'=>3, 'elements'=>[['id'=>'grid-logo', 'type'=>'header_logo']]],
            ['id'=>'grid-center', 'span'=>6, 'elements'=>[['id'=>'grid-search', 'type'=>'header_search']]],
            ['id'=>'grid-right', 'span'=>3, 'elements'=>[['id'=>'grid-toggle', 'type'=>'header_toggle']]],
        ];
        $normalizer = new LayoutDocumentNormalizer();
        $normalized = $normalizer->normalize($document, [], []);
        self::assertSame([3,6,3], array_column($normalized['sections'][0]['rows'][0]['columns'], 'span'));
        $document['sections'][] = ['id'=>'second-header', 'surface'=>'header-desktop-grid', 'rows'=>[['id'=>'second-row','columns'=>[['id'=>'second-column']]]]];
        $this->expectException(InvalidTenantInput::class);
        $this->expectExceptionMessage('Шапка собирается в одной секции.');
        $normalizer->normalize($document, [], []);
    }

    public function testHeaderModulesHaveIndependentDesktopAndMobilePositions(): void
    {
        $document = $this->document();
        $document['sections'][0]['surface'] = 'header-desktop-header';
        $document['sections'][0]['rows'][0]['columns'][0]['elements'] = [['id' => 'desktop-cart', 'type' => 'header_cart']];
        $document['sections'][] = [
            'id' => 'mobile-panel', 'surface' => 'header-mobile-dialog',
            'rows' => [['id' => 'mobile-row', 'columns' => [['id' => 'mobile-column', 'elements' => [
                ['id' => 'mobile-cart', 'type' => 'header_cart'],
                ['id' => 'mobile-note', 'type' => 'text', 'text' => 'Mobile only'],
            ]]]]],
        ];
        $normalizer = new LayoutDocumentNormalizer();
        $normalized = $normalizer->normalize($document, [], []);
        self::assertSame(['header-desktop-header', 'header-mobile-dialog'], array_column($normalized['sections'], 'surface'));
        self::assertSame($normalized, $normalizer->normalize($normalized, [], []));

        $document['sections'][1]['surface'] = 'header-desktop-dialog';
        $this->expectException(InvalidTenantInput::class);
        $normalizer->normalize($document, [], []);
    }

    public function testCommerceSectionsKeepTheRequiredComponentAndOrdinaryElements(): void
    {
        $document = LayoutDocumentNormalizer::withCommerceSections($this->document());
        $document['sections'][0]['rows'][0]['columns'][0]['elements'][] = ['id' => 'home-catalog', 'type' => 'catalog', 'align' => 'left'];
        $document['sections'][1]['rows'][0]['columns'][0]['elements'][] = ['id' => 'catalog-note', 'type' => 'text', 'text' => 'Catalog note'];
        $document['sections'][1]['visibility'] = 'first';
        $normalized = (new LayoutDocumentNormalizer())->normalize($document, [], []);
        self::assertSame($normalized, LayoutDocumentNormalizer::withCommerceSections($normalized));
        self::assertSame('all', $normalized['sections'][1]['visibility']);
        self::assertSame(['catalog', 'text'], array_column($normalized['sections'][1]['rows'][0]['columns'][0]['elements'], 'type'));
        self::assertSame('product', $normalized['sections'][2]['rows'][0]['columns'][0]['elements'][0]['type']);
        self::assertSame('cart', $normalized['sections'][3]['rows'][0]['columns'][0]['elements'][0]['type']);
        self::assertSame('catalog', $normalized['sections'][0]['rows'][0]['columns'][0]['elements'][0]['type']);
    }

    #[DataProvider('invalidCommerceChanges')]
    public function testRequiredComponentsAndUniqueHomeCatalogCannotBeBypassed(string $change): void
    {
        $document = LayoutDocumentNormalizer::withCommerceSections($this->document());
        if ($change === 'remove') $document['sections'][2]['rows'][0]['columns'][0]['elements'] = [];
        if ($change === 'remove-cart') $document['sections'][3]['rows'][0]['columns'][0]['elements'] = [];
        if ($change === 'move') $document['sections'][0]['rows'][0]['columns'][0]['elements'][] = array_shift($document['sections'][1]['rows'][0]['columns'][0]['elements']);
        if ($change === 'hide') $document['sections'][2]['rows'][0]['columns'][0]['responsive'] = ['mobile' => ['hidden' => true]];
        if ($change === 'duplicate') $document['sections'][0]['rows'][0]['columns'][0]['elements'] = [
            ['id' => 'home-catalog-a', 'type' => 'catalog'], ['id' => 'home-catalog-b', 'type' => 'catalog'],
        ];
        $this->expectException(InvalidTenantInput::class);
        (new LayoutDocumentNormalizer())->normalize($document, [], []);
    }

    public static function invalidCommerceChanges(): iterable
    {
        foreach (['remove', 'remove-cart', 'move', 'hide', 'duplicate'] as $change) yield $change => [$change];
    }

    public function testAbsentSectionMediaAndSizeFieldsPreserveExactLegacyDocument(): void
    {
        $document = ['version' => 1, 'sections' => [[
            'id' => 'section-one', 'label' => 'Legacy', 'background' => '#abcdef', 'padding' => null,
            'rows' => [['id' => 'row-one', 'gap' => 24, 'columns' => [[
                'id' => 'column-one', 'span' => 12, 'align' => 'top', 'elements' => [],
            ]]]],
        ]]];
        self::assertSame($document, (new LayoutDocumentNormalizer())->normalize($document, [], []));
    }

    public function testSectionBackgroundMediaUsesOnlyAuthoritativeOwnOrSystemUrls(): void
    {
        $normalizer = new LayoutDocumentNormalizer();
        $own = new StoreMediaFileView('own-image', 'image.jpg', '/media/own.jpg', 'image/jpeg', 'image', 10, '', '2026-12-10');
        $system = (new \App\FileStorage\Application\SystemMediaCatalog())->bannerImages()[0];
        foreach ([$own, $system] as $image) {
            $document = $this->document();
            $document['sections'][0] += ['background_image_id' => $image->id, 'background_image_url' => 'https://foreign.test/forged.jpg'];
            $images = $image === $own ? [$own->id => $own] : [];
            $result = $normalizer->normalize($document, $images, []);
            self::assertSame($image->id, $result['sections'][0]['background_image_id']);
            self::assertSame($image->publicUrl, $result['sections'][0]['background_image_url']);
            self::assertSame($result, $normalizer->normalize($result, $images, []));
            self::assertSame($image->publicUrl, $normalizer->normalize($document, $images, [], true)['sections'][0]['background_image_url']);
        }
        $document = $this->document();
        $document['sections'][0]['background_image_url'] = 'javascript:alert(1)';
        $section = $normalizer->normalize($document, [], [])['sections'][0];
        self::assertSame('', $section['background_image_id']);
        self::assertSame('', $section['background_image_url']);
    }

    public function testSectionSizeAndMediaChoicesPreserveExplicitDefaultsAndZero(): void
    {
        $normalizer = new LayoutDocumentNormalizer();
        $choices = [
            'background_position' => ['center', 'top', 'bottom', 'left', 'right'],
            'background_overlay' => [0, 1, 45, 90],
            'text_tone' => ['auto', 'light', 'dark'],
            'min_height' => ['auto', 'compact', 'regular', 'tall', 'viewport'],
            'content_width' => ['inherit', 'narrow', 'standard', 'wide', 'full'],
        ];
        foreach ($choices as $key => $values) foreach ($values as $value) {
            $document = $this->document();
            $document['sections'][0][$key] = $value;
            $result = $normalizer->normalize($document, [], []);
            self::assertSame($value, $result['sections'][0][$key]);
            self::assertSame($result, $normalizer->normalize($result, [], []));
            self::assertSame($value, $normalizer->normalize($document, [], [], true)['sections'][0][$key]);
            foreach (array_diff(array_keys($choices), [$key]) as $absent) self::assertArrayNotHasKey($absent, $result['sections'][0]);
        }
    }

    #[DataProvider('invalidSectionMediaAndSizes')]
    public function testInvalidSectionMediaAndSizesAreRejected(string $key, mixed $value): void
    {
        $document = $this->document();
        $document['sections'][0][$key] = $value;
        $this->expectException(InvalidTenantInput::class);
        (new LayoutDocumentNormalizer())->normalize($document, [], []);
    }

    public static function invalidSectionMediaAndSizes(): iterable
    {
        yield 'foreign store image' => ['background_image_id', 'another-store'];
        yield 'raw URL as image ID' => ['background_image_id', 'https://evil.test/image.jpg'];
        yield 'array image ID' => ['background_image_id', []];
        yield 'null image ID' => ['background_image_id', null];
        yield 'unknown position' => ['background_position', 'cover'];
        yield 'CSS position injection' => ['background_position', 'center;background:red'];
        yield 'null position' => ['background_position', null];
        yield 'negative overlay' => ['background_overlay', -1];
        yield 'excessive overlay' => ['background_overlay', 91];
        yield 'string overlay' => ['background_overlay', '45'];
        yield 'float overlay' => ['background_overlay', 45.5];
        yield 'boolean overlay' => ['background_overlay', false];
        yield 'unknown text tone' => ['text_tone', 'white'];
        yield 'array text tone' => ['text_tone', []];
        yield 'numeric height' => ['min_height', 500];
        yield 'unknown height' => ['min_height', '100vh'];
        yield 'CSS height injection' => ['min_height', 'auto;display:none'];
        yield 'unknown width' => ['content_width', '100%'];
        yield 'null width' => ['content_width', null];
    }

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

    public function testResponsiveOverridesAreOptionalCanonicalAndPreserveExplicitZero(): void
    {
        $document = $this->document([
            ['id' => 'element-heading', 'type' => 'heading', 'size' => 'large', 'spacing_before' => 16, 'spacing_after' => 0, 'responsive' => [
                'tablet' => ['align' => 'center', 'size' => 'normal', 'spacing_before' => 32, 'css' => 'color:red'],
                'mobile' => ['spacing_before' => 0],
                'unknown' => ['align' => 'right'],
            ]],
            ['id' => 'element-text', 'type' => 'text', 'responsive' => ['tablet' => [], 'mobile' => []]],
        ]);
        $normalizer = new LayoutDocumentNormalizer();
        $result = $normalizer->normalize($document, [], []);
        [$heading, $text] = $result['sections'][0]['rows'][0]['columns'][0]['elements'];
        self::assertSame(16, $heading['spacing_before']);
        self::assertArrayNotHasKey('spacing_after', $heading);
        self::assertSame(['tablet' => ['align' => 'center', 'size' => 'normal', 'spacing_before' => 32], 'mobile' => ['spacing_before' => 0]], $heading['responsive']);
        self::assertArrayNotHasKey('responsive', $text);
        self::assertSame($result, $normalizer->normalize($result, [], []));
        self::assertSame($heading['responsive'], $normalizer->normalize($document, [], [], true)['sections'][0]['rows'][0]['columns'][0]['elements'][0]['responsive']);
    }

    public function testDecorativeImagesRetainAltAndDoNotChangeExistingDefaults(): void
    {
        $normalizer = new LayoutDocumentNormalizer();
        $image = ['id' => 'element-image', 'type' => 'image', 'alt' => 'Saved description'];
        $normalize = fn (array $element) => $normalizer->normalize($this->document([$element]), [], [])['sections'][0]['rows'][0]['columns'][0]['elements'][0];
        $plain = $normalize($image);
        self::assertArrayNotHasKey('decorative', $plain);
        self::assertSame($plain, $normalize($image + ['decorative' => false]));
        $decorative = $normalize($image + ['decorative' => true]);
        self::assertTrue($decorative['decorative']);
        self::assertSame('Saved description', $decorative['alt']);
        self::assertSame($decorative, $normalize($decorative));
        $page = $normalizer->normalize($this->document([$image + ['decorative' => true]]), [], [], true);
        self::assertTrue($page['sections'][0]['rows'][0]['columns'][0]['elements'][0]['decorative']);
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
        yield 'oversized text' => [['type' => 'text', 'text' => str_repeat('x', 5001)]];
        yield 'css injection' => [['type' => 'text', 'color' => 'red;display:none']];
        yield 'foreign media' => [['type' => 'image', 'image_id' => 'another-store']];
        yield 'decorative string' => [['type' => 'image', 'decorative' => 'true']];
        yield 'decorative integer' => [['type' => 'image', 'decorative' => 1]];
        yield 'decorative null' => [['type' => 'image', 'decorative' => null]];
        yield 'missing products' => [['type' => 'products', 'block_id' => 'missing']];
        yield 'wrong columns type' => [['type' => 'products', 'block_id' => 'featured', 'columns' => '3']];
        yield 'responsive not object' => [['type' => 'text', 'responsive' => 'mobile']];
        yield 'responsive list' => [['type' => 'text', 'responsive' => [['align' => 'left']]]];
        yield 'device not object' => [['type' => 'text', 'responsive' => ['mobile' => false]]];
        yield 'device list' => [['type' => 'text', 'responsive' => ['mobile' => ['left']]]];
        yield 'adaptive CSS injection' => [['type' => 'text', 'responsive' => ['tablet' => ['align' => 'left;display:none']]]];
        yield 'adaptive unknown size' => [['type' => 'heading', 'responsive' => ['mobile' => ['size' => 'huge']]]];
        yield 'adaptive button size' => [['type' => 'button', 'responsive' => ['mobile' => ['size' => 'large']]]];
        yield 'adaptive spacing type' => [['type' => 'text', 'responsive' => ['mobile' => ['spacing_before' => '16']]]];
        yield 'adaptive spacing negative' => [['type' => 'text', 'responsive' => ['tablet' => ['spacing_after' => -8]]]];
        yield 'adaptive spacing too large' => [['type' => 'text', 'responsive' => ['mobile' => ['spacing_before' => 128]]]];
        yield 'base spacing not preset' => [['type' => 'text', 'spacing_before' => 5]];
        yield 'base spacing injection' => [['type' => 'text', 'spacing_after' => '0;display:none']];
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
        foreach (['home', 'catalog', 'product'] as $surface) for ($i = 0; $i < 16; ++$i) {
            $section = $this->document()['sections'][0];
            $section['id'] = 'section-'.$surface.'-'.$i; $section['surface'] = $surface;
            $section['rows'][0]['id'] = 'row-'.$surface.'-'.$i;
            $section['rows'][0]['columns'][0]['id'] = 'column-'.$surface.'-'.$i;
            $sections[] = $section;
        }
        $normalizer = new LayoutDocumentNormalizer();
        $result = $normalizer->normalize(['version' => 1, 'sections' => $sections], [], []);
        self::assertCount(48, $result['sections']);
        self::assertSame($result, $normalizer->normalize($result, [], []));
        $sections[0]['surface'] = 'catalog';
        $this->expectException(InvalidTenantInput::class);
        $this->expectExceptionMessage('16 дополнительных секций');
        (new LayoutDocumentNormalizer())->normalize(['version' => 1, 'sections' => $sections], [], []);
    }

    public function testTotalSectionLimitRejectsFortyNine(): void
    {
        $sections = [];
        for ($i = 0; $i < 49; ++$i) $sections[] = ['id' => 'section-'.$i, 'rows' => [[
            'id' => 'row-'.$i, 'columns' => [['id' => 'column-'.$i, 'span' => 12, 'elements' => []]],
        ]]];
        $this->expectException(InvalidTenantInput::class);
        $this->expectExceptionMessage('Недопустимое число секций');
        (new LayoutDocumentNormalizer())->normalize(['version' => 1, 'sections' => $sections], [], []);
    }

    public function testPageSectionLimitAcceptsSixteenAndRejectsSeventeen(): void
    {
        $sections = [];
        for ($i = 0; $i < 17; ++$i) $sections[] = ['id' => 'section-'.$i, 'rows' => [[
            'id' => 'row-'.$i, 'columns' => [['id' => 'column-'.$i, 'span' => 12, 'elements' => []]],
        ]]];
        $normalizer = new LayoutDocumentNormalizer();
        $result = $normalizer->normalize(['version' => 1, 'sections' => array_slice($sections, 0, 16)], [], [], true);
        self::assertCount(16, $result['sections']);
        self::assertSame($result, $normalizer->normalize($result, [], [], true));
        $this->expectException(InvalidTenantInput::class);
        $normalizer->normalize(['version' => 1, 'sections' => $sections], [], [], true);
    }

    public function testLargerSectionCapacityStillEnforcesOneHundredElements(): void
    {
        $sections = [];
        $count = 0;
        for ($i = 0; $i < 16; ++$i) {
            $elements = [];
            for ($j = 0; $j < 12 && $count < 100; ++$j) $elements[] = ['id' => 'element-'.$count++, 'type' => 'text', 'text' => 'Content'];
            $sections[] = ['id' => 'section-'.$i, 'rows' => [[
                'id' => 'row-'.$i, 'columns' => [['id' => 'column-'.$i, 'span' => 12, 'elements' => $elements]],
            ]]];
        }
        $normalizer = new LayoutDocumentNormalizer();
        $result = $normalizer->normalize(['version' => 1, 'sections' => $sections], [], []);
        self::assertCount(16, $result['sections']);
        self::assertSame($result, $normalizer->normalize($result, [], []));
        $sections[15]['rows'][0]['columns'][0]['elements'][] = ['id' => 'element-100', 'type' => 'text'];
        $this->expectException(InvalidTenantInput::class);
        $this->expectExceptionMessage('100 элементов');
        $normalizer->normalize(['version' => 1, 'sections' => $sections], [], []);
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

    public function testResponsiveRowsKeepPhysicalColumnsAndCanonicalDefaults(): void
    {
        $document = $this->document([['id' => 'element-text', 'type' => 'text', 'text' => 'Content']]);
        $row = &$document['sections'][0]['rows'][0];
        $row['columns'][0]['span'] = 8;
        $row['columns'][] = ['id' => 'column-two', 'span' => 4, 'elements' => []];
        $row['responsive'] = ['tablet' => ['columns' => 1, 'gap' => 16, 'css' => 'display:none'], 'mobile' => ['columns' => 'inherit', 'gap' => 8], 'unknown' => []];
        $normalizer = new LayoutDocumentNormalizer();
        $result = $normalizer->normalize($document, [], []);
        $actual = $result['sections'][0]['rows'][0];
        self::assertSame(['tablet' => ['columns' => 1, 'gap' => 16], 'mobile' => ['columns' => 'inherit', 'gap' => 8]], $actual['responsive']);
        self::assertSame([8, 4], array_column($actual['columns'], 'span'));
        self::assertSame('Content', $actual['columns'][0]['elements'][0]['text']);
        self::assertSame($result, $normalizer->normalize($result, [], []));
        self::assertSame($actual['responsive'], $normalizer->normalize($document, [], [], true)['sections'][0]['rows'][0]['responsive']);
        $row['responsive'] = ['tablet' => [], 'mobile' => []];
        self::assertArrayNotHasKey('responsive', $normalizer->normalize($document, [], [])['sections'][0]['rows'][0]);
    }

    #[DataProvider('invalidResponsiveRows')]
    public function testInvalidResponsiveRowsAreRejected(mixed $settings): void
    {
        $document = $this->document(); $document['sections'][0]['rows'][0]['responsive'] = $settings;
        $this->expectException(InvalidTenantInput::class);
        (new LayoutDocumentNormalizer())->normalize($document, [], []);
    }

    public static function invalidResponsiveRows(): iterable
    {
        yield 'not object' => ['tablet'];
        yield 'list' => [[['columns' => 1]]];
        yield 'device not object' => [['tablet' => null]];
        yield 'device list' => [['mobile' => [1]]];
        yield 'too many columns' => [['tablet' => ['columns' => 2]]];
        yield 'zero columns' => [['mobile' => ['columns' => 0]]];
        yield 'string count' => [['tablet' => ['columns' => '1']]];
        yield 'tablet inherit not allowed' => [['tablet' => ['columns' => 'inherit']]];
        yield 'gap injection' => [['mobile' => ['gap' => '8;display:none']]];
        yield 'gap outside preset' => [['tablet' => ['gap' => 0]]];
    }

    public function testPageCannotPointItsSectionsAtAnotherSurface(): void
    {
        $document = $this->document(); $document['sections'][0]['surface'] = 'catalog';
        $this->expectException(InvalidTenantInput::class);
        (new LayoutDocumentNormalizer())->normalize($document, [], [], true);
    }

    public function testCustomColumnSpansKeepContentAndResponsiveOverrides(): void
    {
        $normalizer = new LayoutDocumentNormalizer();
        foreach ([[5, 7], [1, 11], [2, 3, 7], [1, 2, 4, 5]] as $spans) {
            $document = $this->document();
            $row = &$document['sections'][0]['rows'][0];
            $row['columns'] = array_map(static fn (int $index, int $span): array => ['id' => 'column-'.$index, 'span' => $span, 'elements' => [['id' => 'text-'.$index, 'type' => 'text', 'text' => 'Column '.$index]]], array_keys($spans), $spans);
            $row['responsive'] = ['tablet' => ['columns' => count($spans)], 'mobile' => ['columns' => 'inherit']];
            $result = $normalizer->normalize($document, [], []);
            self::assertSame($spans, array_column($result['sections'][0]['rows'][0]['columns'], 'span'));
            self::assertSame($row['responsive'], $result['sections'][0]['rows'][0]['responsive']);
            self::assertSame($result, $normalizer->normalize($result, [], []));
            self::assertSame($spans, array_column($normalizer->normalize($document, [], [], true)['sections'][0]['rows'][0]['columns'], 'span'));
        }
    }
}
