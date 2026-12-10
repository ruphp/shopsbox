<?php

declare(strict_types=1);

namespace App\Tests\Tenant\Application\Service;

use App\FileStorage\Application\Dto\StoreMediaFileView;
use App\FileStorage\Application\SystemMediaCatalog;
use App\Tenant\Application\Exception\InvalidTenantInput;
use App\Tenant\Application\Service\LayoutDocumentNormalizer;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class LayoutDocumentColumnsTest extends TestCase
{
    public function testAbsentColumnPropertiesLeaveLegacyDocumentExactlyUnchanged(): void
    {
        $document = $this->document();
        self::assertSame($document, (new LayoutDocumentNormalizer())->normalize($document, [], []));
    }

    public function testColumnMediaUsesOnlyOwnOrSystemImageUrls(): void
    {
        $own = new StoreMediaFileView('own-image', 'own.jpg', '/media/own.jpg', 'image/jpeg', 'image', 10, '', '2026-12-10');
        $system = (new SystemMediaCatalog())->bannerImages()[0];
        $normalizer = new LayoutDocumentNormalizer();
        foreach ([$own, $system] as $image) {
            $document = $this->document(['background_image_id' => $image->id, 'background_image_url' => 'https://forged.test/image.jpg']);
            $images = $image === $own ? [$image->id => $image] : [];
            $result = $normalizer->normalize($document, $images, []);
            $column = $result['sections'][0]['rows'][0]['columns'][0];
            self::assertSame($image->id, $column['background_image_id']);
            self::assertSame($image->publicUrl, $column['background_image_url']);
            self::assertSame($result, $normalizer->normalize($result, $images, []));
            self::assertSame($image->publicUrl, $normalizer->normalize($document, $images, [], true)['sections'][0]['rows'][0]['columns'][0]['background_image_url']);
        }
        foreach ([['background_image_url' => 'javascript:alert(1)'], ['background_image_id' => '', 'background_image_url' => 'https://forged.test/image.jpg']] as $fields) {
            $column = $normalizer->normalize($this->document($fields), [], [])['sections'][0]['rows'][0]['columns'][0];
            self::assertSame('', $column['background_image_id']);
            self::assertSame('', $column['background_image_url']);
        }
    }

    public function testOptionalColumnPresentationAndResponsiveValuesRoundTrip(): void
    {
        $normalizer = new LayoutDocumentNormalizer();
        foreach ([0, 16, 32, 48, 64] as $padding) foreach (['auto', 'compact', 'regular', 'tall'] as $height) {
            $document = $this->document(['background' => '#ABCDEF', 'padding' => $padding, 'min_height' => $height, 'responsive' => [
                'tablet' => ['span' => 5, 'order' => 4, 'hidden' => true, 'unknown' => 'ignored'],
                'mobile' => ['span' => 0, 'order' => 0, 'hidden' => false],
            ]]);
            $result = $normalizer->normalize($document, [], []);
            $column = $result['sections'][0]['rows'][0]['columns'][0];
            self::assertSame('#abcdef', $column['background']);
            self::assertSame($padding, $column['padding']);
            self::assertSame($height, $column['min_height']);
            self::assertSame(['tablet' => ['span' => 5, 'order' => 4, 'hidden' => true], 'mobile' => ['span' => 0, 'order' => 0, 'hidden' => false]], $column['responsive']);
            self::assertSame($result, $normalizer->normalize($result, [], []));
        }
        foreach (range(0, 12) as $span) foreach (range(0, 4) as $order) {
            $document = $this->document(['responsive' => ['mobile' => ['span' => $span, 'order' => $order]]]);
            self::assertSame($document, $normalizer->normalize($document, [], []));
        }
        self::assertArrayNotHasKey('responsive', $normalizer->normalize($this->document(['responsive' => ['tablet' => [], 'mobile' => []]]), [], [])['sections'][0]['rows'][0]['columns'][0]);
    }

    public function testElementResponsiveHiddenPreservesFalseAndRoundTrips(): void
    {
        $document = $this->document();
        $document['sections'][0]['rows'][0]['columns'][0]['elements'][0]['responsive'] = ['tablet' => ['hidden' => true], 'mobile' => ['hidden' => false]];
        $normalizer = new LayoutDocumentNormalizer();
        self::assertSame($document, $normalizer->normalize($document, [], []));
    }

    #[DataProvider('invalidColumnValues')]
    public function testInvalidColumnValuesAreRejected(array $fields): void
    {
        $this->expectException(InvalidTenantInput::class);
        (new LayoutDocumentNormalizer())->normalize($this->document($fields), [], []);
    }

    public static function invalidColumnValues(): iterable
    {
        foreach (['foreign-image', 'https://forged.test/image.jpg', null, [], 1] as $id) yield [['background_image_id' => $id]];
        foreach (['red;display:none', '#fff', null, []] as $background) yield [['background' => $background]];
        foreach ([-1, 8, 65, '16', null] as $padding) yield [['padding' => $padding]];
        foreach (['viewport', '400px', null] as $height) yield [['min_height' => $height]];
        foreach (['invalid', [1], ['tablet' => null], ['mobile' => [1]]] as $responsive) yield [['responsive' => $responsive]];
        foreach ([-1, 13, '6', null, false] as $span) yield [['responsive' => ['mobile' => ['span' => $span]]]];
        foreach ([-1, 5, '1', null] as $order) yield [['responsive' => ['tablet' => ['order' => $order]]]];
        foreach (['true', 1, null] as $hidden) yield [['responsive' => ['mobile' => ['hidden' => $hidden]]]];
    }

    public function testElementHiddenRejectsNonBooleanValues(): void
    {
        foreach (['true', 1, null, []] as $hidden) {
            $document = $this->document();
            $document['sections'][0]['rows'][0]['columns'][0]['elements'][0]['responsive'] = ['mobile' => ['hidden' => $hidden]];
            try { (new LayoutDocumentNormalizer())->normalize($document, [], []); self::fail('Invalid visibility accepted'); }
            catch (InvalidTenantInput $error) { self::assertSame('layout_document', $error->field); }
        }
    }

    public function testH1RequiresOptInAndIsOnlyAllowedOnHomeNotMerchantPages(): void
    {
        $document = $this->document();
        $document['sections'][0]['rows'][0]['columns'][0]['elements'][0]['level'] = 1;
        $normalizer = new LayoutDocumentNormalizer();
        self::assertSame($document, $normalizer->normalize($document, [], [], false, true));
        foreach ([[false, false, 'home'], [true, true, 'page'], [false, true, 'catalog'], [false, true, 'product']] as [$page, $allowH1, $surface]) {
            $invalid = $document;
            $invalid['sections'][0]['surface'] = $surface;
            try { $normalizer->normalize($invalid, [], [], $page, $allowH1); self::fail('H1 accepted outside opted-in home'); }
            catch (InvalidTenantInput $error) { self::assertSame('layout_document', $error->field); }
        }
    }

    private function document(array $columnFields = []): array
    {
        return ['version' => 1, 'sections' => [[
            'id' => 'section-one', 'label' => 'Legacy', 'background' => '', 'padding' => null, 'rows' => [[
                'id' => 'row-one', 'gap' => 24, 'columns' => [array_merge([
                    'id' => 'column-one', 'span' => 12, 'align' => 'top', 'elements' => [[
                        'id' => 'element-one', 'type' => 'heading', 'align' => 'left', 'text' => 'Heading', 'color' => '', 'size' => 'normal', 'level' => 2,
                    ]],
                ], $columnFields)],
            ]],
        ]]];
    }
}
