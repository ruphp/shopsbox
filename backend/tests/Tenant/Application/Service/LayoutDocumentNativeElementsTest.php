<?php

declare(strict_types=1);

namespace App\Tests\Tenant\Application\Service;

use App\Tenant\Application\Exception\InvalidTenantInput;
use App\Tenant\Application\Service\LayoutDocumentNormalizer;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class LayoutDocumentNativeElementsTest extends TestCase
{
    public function testImageWidthIsOptionalAndRoundTripsWithoutChangingTheDefault(): void
    {
        $normalizer = new LayoutDocumentNormalizer();
        foreach ([0, 48, 64, 1600] as $width) {
            $result = $normalizer->normalize($this->document([['id'=>'image-one','type'=>'image','max_width'=>$width]]), [], []);
            self::assertSame($width, $result['sections'][0]['rows'][0]['columns'][0]['elements'][0]['max_width']);
            self::assertSame($result, $normalizer->normalize($result, [], []));
        }
        $default = $normalizer->normalize($this->document([['id'=>'image-one','type'=>'image']]), [], []);
        self::assertArrayNotHasKey('max_width', $default['sections'][0]['rows'][0]['columns'][0]['elements'][0]);
    }

    public function testCategoriesHaveCanonicalDefaultsAndNoMerchantProvidedMediaOrRoutes(): void
    {
        $document = $this->document([['id' => 'element-categories', 'type' => 'categories', 'image_url' => 'https://forged.test/image', 'category_ids' => ['foreign'], 'route' => 'admin']]);
        $normalizer = new LayoutDocumentNormalizer();
        $result = $normalizer->normalize($document, [], []);
        self::assertSame([
            'id' => 'element-categories', 'type' => 'categories', 'align' => 'left', 'title' => '',
            'columns' => 3, 'mobile_columns' => 1, 'image_ratio' => 'square', 'image_fit' => 'cover',
        ], $result['sections'][0]['rows'][0]['columns'][0]['elements'][0]);
        self::assertSame($result, $normalizer->normalize($result, [], []));
    }

    public function testAllCategoryChoicesAndResponsiveVisibilityRoundTrip(): void
    {
        $normalizer = new LayoutDocumentNormalizer();
        foreach (range(1, 4) as $columns) foreach ([1, 2] as $mobile) foreach (['square', 'portrait', 'landscape'] as $ratio) foreach (['cover', 'contain'] as $fit) {
            $document = $this->document([['id' => 'element-categories', 'type' => 'categories', 'title' => '  Collection  ', 'columns' => $columns,
                'mobile_columns' => $mobile, 'image_ratio' => $ratio, 'image_fit' => $fit, 'responsive' => ['tablet' => ['hidden' => true], 'mobile' => ['hidden' => false]]]]);
            $result = $normalizer->normalize($document, [], []);
            $element = $result['sections'][0]['rows'][0]['columns'][0]['elements'][0];
            self::assertSame('Collection', $element['title']);
            self::assertSame($columns, $element['columns']); self::assertSame($mobile, $element['mobile_columns']);
            self::assertSame($ratio, $element['image_ratio']); self::assertSame($fit, $element['image_fit']);
            self::assertSame($result, $normalizer->normalize($result, [], []));
            self::assertSame($element, $normalizer->normalize($document, [], [], true)['sections'][0]['rows'][0]['columns'][0]['elements'][0]);
        }
    }

    public function testAccordionPreservesEmptyDraftsPlainTextAndLocallyUniqueItemIds(): void
    {
        $normalizer = new LayoutDocumentNormalizer();
        $items = [['id' => 'question-one', 'title' => '', 'text' => ''], ['id' => 'question-two', 'title' => '  Question  ', 'text' => "  <script>plain text</script>\nSecond line  "]];
        $document = $this->document([
            ['id' => 'accordion-one', 'type' => 'accordion', 'items' => $items],
            ['id' => 'accordion-two', 'type' => 'accordion', 'items' => $items],
            ['id' => 'accordion-empty', 'type' => 'accordion'],
        ]);
        $result = $normalizer->normalize($document, [], []);
        $elements = $result['sections'][0]['rows'][0]['columns'][0]['elements'];
        self::assertSame(['id' => 'question-one', 'title' => '', 'text' => ''], $elements[0]['items'][0]);
        self::assertSame('Question', $elements[0]['items'][1]['title']);
        self::assertSame("<script>plain text</script>\nSecond line", $elements[0]['items'][1]['text']);
        self::assertSame($elements[0]['items'], $elements[1]['items']);
        self::assertSame([], $elements[2]['items']);
        self::assertSame($result, $normalizer->normalize($result, [], []));
        self::assertSame($elements, $normalizer->normalize($document, [], [], true)['sections'][0]['rows'][0]['columns'][0]['elements']);
    }

    public function testAccordionAllowsTwelveItemsAndExactTextLimits(): void
    {
        $items = array_map(static fn (int $i): array => ['id' => 'question-'.$i, 'title' => str_repeat('x', 160), 'text' => str_repeat('y', 4000)], range(1, 12));
        $result = (new LayoutDocumentNormalizer())->normalize($this->document([['id' => 'accordion-one', 'type' => 'accordion', 'items' => $items]]), [], []);
        self::assertSame($items, $result['sections'][0]['rows'][0]['columns'][0]['elements'][0]['items']);
    }

    public function testSectionVerticalAlignmentIsOptionalStrictAndCanonical(): void
    {
        $normalizer = new LayoutDocumentNormalizer();
        $document = $normalizer->normalize($this->document(), [], []);
        self::assertArrayNotHasKey('vertical_alignment', $document['sections'][0]);
        self::assertSame($document, $normalizer->normalize($document, [], []));
        foreach (['top', 'center', 'bottom'] as $alignment) {
            $document['sections'][0]['vertical_alignment'] = $alignment;
            self::assertSame($document, $normalizer->normalize($document, [], []));
        }
        foreach (['middle', 'top;display:none', null, 0] as $alignment) {
            $document['sections'][0]['vertical_alignment'] = $alignment;
            try { $normalizer->normalize($document, [], []); self::fail('Invalid alignment accepted'); }
            catch (InvalidTenantInput $error) { self::assertSame('layout_document', $error->field); }
        }
    }

    #[DataProvider('invalidElements')]
    public function testMalformedNativeElementsAreRejected(array $element): void
    {
        $this->expectException(InvalidTenantInput::class);
        (new LayoutDocumentNormalizer())->normalize($this->document([['id' => 'element-one'] + $element]), [], []);
    }

    public static function invalidElements(): iterable
    {
        foreach ([-1, 1601, '64', null, true] as $width) yield 'image width '.json_encode($width) => [['type'=>'image','max_width'=>$width]];
        foreach ([0, 5, '3', null, true] as $value) yield 'category columns '.json_encode($value) => [['type' => 'categories', 'columns' => $value]];
        foreach ([0, 3, '1', null] as $value) yield 'category mobile '.json_encode($value) => [['type' => 'categories', 'mobile_columns' => $value]];
        foreach (['circle', 'square;display:none', null] as $value) yield 'category ratio '.json_encode($value) => [['type' => 'categories', 'image_ratio' => $value]];
        foreach (['stretch', null] as $value) yield 'category fit '.json_encode($value) => [['type' => 'categories', 'image_fit' => $value]];
        foreach ([str_repeat('x', 161), null, []] as $value) yield 'category title '.json_encode($value) => [['type' => 'categories', 'title' => $value]];
        foreach ([null, 'items', ['key' => []], [false]] as $value) yield 'accordion structure '.json_encode($value) => [['type' => 'accordion', 'items' => $value]];
        yield 'too many items' => [['type' => 'accordion', 'items' => array_map(static fn (int $i): array => ['id' => 'question-'.$i], range(1, 13))]];
        yield 'duplicate item ID' => [['type' => 'accordion', 'items' => [['id' => 'question-one'], ['id' => 'question-one']]]];
        foreach (['', 'x', 'unsafe id', 'UPPER-case', [], null] as $id) yield 'item ID '.json_encode($id) => [['type' => 'accordion', 'items' => [['id' => $id]]]];
        foreach ([['title' => str_repeat('x', 161)], ['text' => str_repeat('x', 4001)], ['title' => null], ['text' => []], ['text' => "a\0b"]] as $fields) yield 'item text '.json_encode($fields) => [['type' => 'accordion', 'items' => [['id' => 'question-one'] + $fields]]];
    }

    private function document(array $elements = []): array
    {
        return ['version' => 1, 'sections' => [['id' => 'section-one', 'rows' => [['id' => 'row-one', 'columns' => [['id' => 'column-one', 'span' => 12, 'elements' => $elements]]]]]]];
    }
}
