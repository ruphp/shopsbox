<?php

declare(strict_types=1);

namespace App\Tests\Tenant\Application\Service;

use App\Tenant\Application\Exception\InvalidTenantInput;
use App\Tenant\Application\Service\LayoutDocumentNormalizer;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class NativeContactsTextNormalizerTest extends TestCase
{
    public function testContactsDefaultsAndSwitchesContainOnlyPublicDisplayConfiguration(): void
    {
        $default = $this->normalize(['type'=>'contacts', 'phone'=>'private-phone', 'email'=>'private@example.test', 'address'=>'Private address', 'account'=>['name'=>'Private owner']]);
        self::assertSame(['id'=>'element-test', 'type'=>'contacts', 'align'=>'left', 'title'=>'', 'show_phone'=>true, 'show_email'=>true, 'show_address'=>true], $default);
        foreach ([true, false] as $phone) foreach ([true, false] as $email) foreach ([true, false] as $address) {
            $input = ['type'=>'contacts', 'title'=>' Public contacts ', 'show_phone'=>$phone, 'show_email'=>$email, 'show_address'=>$address];
            $actual = $this->normalize($input);
            self::assertSame('Public contacts', $actual['title']);
            foreach (['show_phone', 'show_email', 'show_address'] as $key) self::assertSame($input[$key], $actual[$key]);
            self::assertSame($actual, $this->normalize($actual));
        }
    }

    public function testPlainAndHtmlFormatsPreserveSourceWithoutASilentConversion(): void
    {
        $source = '<p><strong>Formatting</strong><script>unsafe()</script></p>';
        $legacy = $this->normalize(['type'=>'text', 'text'=>$source]);
        self::assertArrayNotHasKey('format', $legacy);
        self::assertArrayNotHasKey('font_weight', $legacy);
        foreach (['plain', 'html'] as $format) {
            $actual = $this->normalize(['type'=>'text', 'text'=>$source, 'format'=>$format]);
            self::assertSame($source, $actual['text']);
            self::assertSame($format, $actual['format']);
            self::assertSame($actual, $this->normalize($actual));
        }
        self::assertArrayNotHasKey('format', $this->normalize(['type'=>'heading', 'text'=>$source, 'format'=>'html']));
    }

    public function testFontWeightsAndTheNativeTextBoundaryRoundTrip(): void
    {
        foreach (['heading', 'text'] as $type) foreach ([300, 400, 500, 600, 700, 800] as $weight) {
            $actual = $this->normalize(['type'=>$type, 'text'=>'Sample', 'font_weight'=>$weight]);
            self::assertSame($weight, $actual['font_weight']);
            self::assertSame($actual, $this->normalize($actual));
        }
        foreach (['plain', 'html'] as $format) {
            $text = str_repeat('я', 5000);
            self::assertSame($text, $this->normalize(['type'=>'text', 'format'=>$format, 'text'=>$text])['text']);
        }
        self::assertSame(str_repeat('я', 160), $this->normalize(['type'=>'contacts', 'title'=>str_repeat('я', 160)])['title']);
    }

    public function testNativeProductColumnsPreserveFourAndFiveWithoutClamping(): void
    {
        foreach (range(1, 5) as $columns) {
            $actual = $this->normalize(['type'=>'products', 'block_id'=>'featured', 'columns'=>$columns], ['featured']);
            self::assertSame($columns, $actual['columns']);
            self::assertSame($actual, $this->normalize($actual, ['featured']));
        }
        $this->expectException(InvalidTenantInput::class);
        $this->normalize(['type'=>'products', 'block_id'=>'featured', 'columns'=>6], ['featured']);
    }

    #[DataProvider('invalidFields')]
    public function testInvalidContactOrTypographyFieldsAreRejected(array $element): void
    {
        try {
            $this->normalize($element);
            self::fail('Invalid native element accepted');
        } catch (InvalidTenantInput $error) {
            self::assertSame('layout_document', $error->field);
        }
    }

    public static function invalidFields(): iterable
    {
        foreach (['show_phone', 'show_email', 'show_address'] as $key) foreach (['1', 1, null, [], 'false'] as $value) yield [['type'=>'contacts', $key=>$value]];
        yield [['type'=>'contacts', 'title'=>str_repeat('x', 161)]];
        yield [['type'=>'contacts', 'title'=>[]]];
        yield [['type'=>'text', 'text'=>str_repeat('я', 5001)]];
        foreach (['', 'markdown', '<script>', null, []] as $format) yield [['type'=>'text', 'format'=>$format]];
        foreach (['heading', 'text'] as $type) foreach ([200, 900, '400', 400.5, null, '400;display:none', []] as $weight) yield [['type'=>$type, 'font_weight'=>$weight]];
    }

    private function normalize(array $element, array $blocks = []): array
    {
        $element += ['id'=>'element-test'];
        $document = ['version'=>1, 'sections'=>[['id'=>'section-test', 'rows'=>[['id'=>'row-test', 'columns'=>[['id'=>'column-test', 'span'=>12, 'elements'=>[$element]]]]]]]];
        return (new LayoutDocumentNormalizer())->normalize($document, [], $blocks)['sections'][0]['rows'][0]['columns'][0]['elements'][0];
    }
}
