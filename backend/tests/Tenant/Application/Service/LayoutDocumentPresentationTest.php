<?php

declare(strict_types=1);

namespace App\Tests\Tenant\Application\Service;

use App\Tenant\Application\Exception\InvalidTenantInput;
use App\Tenant\Application\Service\LayoutDocumentNormalizer;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class LayoutDocumentPresentationTest extends TestCase
{
    #[DataProvider('defaults')]
    public function testCleanCreationDefaultsAndRoundTrip(string $type, array $fields): void
    {
        $result = $this->normalize(['type' => $type]);
        self::assertSame(['id' => 'element-one', 'type' => $type, 'align' => 'left'] + $fields, $result);
        self::assertSame($result, $this->normalize($result));
    }

    public static function defaults(): iterable
    {
        yield ['list', ['items' => [], 'style' => 'bullet']];
        yield ['quotation', ['text' => '', 'author' => '']];
        yield ['alert', ['text' => '', 'tone' => 'info']];
        yield ['code', ['code' => '', 'language' => 'plain']];
        yield ['icon', ['icon' => 'check', 'size' => 32, 'color' => '', 'url' => '']];
        yield ['description_list', ['items' => [], 'layout' => 'stacked']];
        yield ['table', ['columns' => [], 'rows' => [], 'striped' => false]];
    }

    public function testListsAndDescriptionsAllowTwelveItemsAndLocallyUniqueIds(): void
    {
        $items = array_map(static fn (int $i): array => ['id' => 'item-'.$i, 'title' => str_repeat('t', 160), 'text' => str_repeat('x', 4000), 'url' => '/page'], range(1, 12));
        foreach (['plain', 'bullet', 'numbered'] as $style) {
            $value = $this->normalize(['type' => 'list', 'items' => $items, 'style' => $style]);
            self::assertCount(12, $value['items']); self::assertSame($style, $value['style']);
            self::assertArrayNotHasKey('title', $value['items'][0]);
            self::assertSame($value, $this->normalize($value));
        }
        foreach (['stacked', 'horizontal'] as $layout) {
            $value = $this->normalize(['type' => 'description_list', 'items' => $items, 'layout' => $layout]);
            self::assertSame($layout, $value['layout']); self::assertArrayNotHasKey('url', $value['items'][0]);
            self::assertSame($value, $this->normalize($value));
        }
        self::assertSame(['id' => 'item-one', 'text' => '', 'url' => ''], $this->normalize(['type' => 'list', 'items' => [['id' => 'item-one']]])['items'][0]);
    }

    public function testCodePreservesIndentationAndAllLanguageChoices(): void
    {
        $code = "\n    <script>alert('plain')</script>\n\t  ";
        foreach (['plain', 'html', 'css', 'javascript', 'php', 'json'] as $language) {
            $value = $this->normalize(['type' => 'code', 'code' => $code, 'language' => $language]);
            self::assertSame($code, $value['code']); self::assertSame($value, $this->normalize($value));
        }
        self::assertSame(16000, strlen($this->normalize(['type' => 'code', 'code' => str_repeat('x', 16000)])['code']));
    }

    public function testIconAllowlistContainsOnlyRealLocalAssetsAndSafeSettings(): void
    {
        foreach (LayoutDocumentNormalizer::ICONS as $icon) {
            self::assertFileExists(dirname(__DIR__, 4).'/public/assets/editor-icons/'.$icon.'.svg');
            self::assertSame($icon, $this->normalize(['type' => 'icon', 'icon' => $icon])['icon']);
        }
        foreach ([24, 32, 48, 64] as $size) {
            $value = $this->normalize(['type' => 'icon', 'icon' => 'heart', 'size' => $size, 'color' => '#ABCDEF', 'url' => 'https://example.test/ok?a=1&b=2']);
            self::assertSame($size, $value['size']); self::assertSame('#abcdef', $value['color']);
            self::assertSame($value, $this->normalize($value));
        }
        self::assertSame('', $this->normalize(['type' => 'icon', 'icon' => ''])['icon']);
    }

    public function testQuotationAndAllAlertTonesPreservePlainText(): void
    {
        $value = $this->normalize(['type' => 'quotation', 'text' => ' <b>Plain</b> ', 'author' => str_repeat('a', 160)]);
        self::assertSame('<b>Plain</b>', $value['text']); self::assertSame($value, $this->normalize($value));
        foreach (['info', 'success', 'warning', 'danger'] as $tone) {
            $value = $this->normalize(['type' => 'alert', 'text' => str_repeat('x', 4000), 'tone' => $tone]);
            self::assertSame($tone, $value['tone']); self::assertSame($value, $this->normalize($value));
        }
    }

    public function testTableLimitsPartialRowsAndBooleanFalseRoundTrip(): void
    {
        $columns = array_map(static fn (int $i): array => ['id' => 'column-'.$i, 'title' => str_repeat('t', 160)], range(1, 6));
        $rows = array_map(static fn (int $i): array => ['id' => 'row-'.$i, 'cells' => array_fill(0, 6, str_repeat('x', 1000))], range(1, 20));
        $value = $this->normalize(['type' => 'table', 'columns' => $columns, 'rows' => $rows, 'striped' => true]);
        self::assertCount(6, $value['columns']); self::assertCount(20, $value['rows']); self::assertTrue($value['striped']);
        self::assertSame($value, $this->normalize($value));
        $partial = $this->normalize(['type' => 'table', 'columns' => [['id' => 'column-one'], ['id' => 'column-two']], 'rows' => [['id' => 'row-one', 'cells' => ['Cell']], ['id' => 'row-two']], 'striped' => false]);
        self::assertSame(['Cell'], $partial['rows'][0]['cells']); self::assertSame([], $partial['rows'][1]['cells']);
        self::assertFalse($partial['striped']); self::assertSame($partial, $this->normalize($partial));
    }

    #[DataProvider('invalidValues')]
    public function testInvalidSettingsAreRejected(array $element): void
    {
        $this->expectException(InvalidTenantInput::class);
        $this->normalize($element);
    }

    public static function invalidValues(): iterable
    {
        foreach (['list', 'description_list'] as $type) {
            foreach ([null, 'bad', [['id' => 'bad id']], [['id' => 'item-one'], ['id' => 'item-one']], array_map(static fn (int $i): array => ['id' => 'item-'.$i], range(1, 13))] as $items) yield [['type' => $type, 'items' => $items]];
            yield [['type' => $type, 'items' => [['id' => 'item-one', 'text' => str_repeat('x', 4001)]]]];
        }
        yield [['type' => 'list', 'style' => 'disc;display:none']];
        yield [['type' => 'description_list', 'layout' => 'grid']];
        yield [['type' => 'description_list', 'items' => [['id' => 'item-one', 'title' => str_repeat('x', 161)]]]];
        foreach (['javascript:alert(1)', '//evil.test', '/\\evil.test', "https://example.test/x\ny", 'data:text/html,test'] as $url) {
            yield [['type' => 'list', 'items' => [['id' => 'item-one', 'url' => $url]]]];
            yield [['type' => 'icon', 'url' => $url]];
        }
        foreach (['quotation', 'alert'] as $type) yield [['type' => $type, 'text' => str_repeat('x', 4001)]];
        yield [['type' => 'quotation', 'author' => str_repeat('x', 161)]];
        yield [['type' => 'alert', 'tone' => 'alert(1)']];
        yield [['type' => 'code', 'code' => str_repeat('x', 16001)]];
        yield [['type' => 'code', 'code' => "a\0b"]];
        yield [['type' => 'code', 'language' => 'svg']];
        foreach (['../check', 'check.svg', 'https://evil.test/x.svg', 'LICENSE', 'nonexistent'] as $icon) yield [['type' => 'icon', 'icon' => $icon]];
        foreach ([0, 128, '32', null] as $size) yield [['type' => 'icon', 'size' => $size]];
        foreach (['red', '#fff', '#ffffff;background:red'] as $color) yield [['type' => 'icon', 'color' => $color]];
        $columns = [['id' => 'column-one', 'title' => 'Title']];
        foreach ([null, '1', 1] as $striped) yield [['type' => 'table', 'striped' => $striped]];
        yield [['type' => 'table', 'columns' => array_map(static fn (int $i): array => ['id' => 'column-'.$i], range(1, 7))]];
        yield [['type' => 'table', 'rows' => array_map(static fn (int $i): array => ['id' => 'row-'.$i], range(1, 21))]];
        yield [['type' => 'table', 'columns' => [['id' => 'column-one'], ['id' => 'column-one']]]];
        yield [['type' => 'table', 'rows' => [['id' => 'row-one'], ['id' => 'row-one']]]];
        yield [['type' => 'table', 'columns' => [['id' => 'column-one', 'title' => str_repeat('x', 161)]]]];
        foreach ([null, 'bad', ['key' => 'Cell'], [false], ['a', 'b'], [str_repeat('x', 1001)]] as $cells) yield [['type' => 'table', 'columns' => $columns, 'rows' => [['id' => 'row-one', 'cells' => $cells]]]];
    }

    private function normalize(array $element): array
    {
        $document = ['version' => 1, 'sections' => [['id' => 'section-one', 'rows' => [['id' => 'row-one', 'columns' => [['id' => 'column-one', 'span' => 12, 'elements' => [['id' => 'element-one'] + $element]]]]]]]];
        return (new LayoutDocumentNormalizer())->normalize($document, [], [])['sections'][0]['rows'][0]['columns'][0]['elements'][0];
    }
}
