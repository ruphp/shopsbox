<?php

declare(strict_types=1);

namespace App\Tests\Tenant\Application\Service;

use App\FileStorage\Application\Dto\StoreMediaFileView;
use App\Tenant\Application\Service\NativeMediaElementNormalizer;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class NativeMediaElementNormalizerTest extends TestCase
{
    public function testCleanEmptyDraftsAreValidAndIdempotent(): void
    {
        foreach (['panel', 'overlay', 'grid', 'gallery'] as $type) {
            $payload = NativeMediaElementNormalizer::normalize($type, [], []);
            self::assertSame($payload, NativeMediaElementNormalizer::normalize($type, $payload, []));
            self::assertArrayNotHasKey('type', $payload);
            self::assertArrayNotHasKey('id', $payload);
            if (in_array($type, ['grid', 'gallery'], true)) {
                self::assertSame([], $payload['items']);
            } else {
                foreach (['title', 'meta', 'text', 'image_id', 'image_url', 'alt', 'url', 'button_label'] as $key) self::assertSame('', $payload[$key]);
            }
        }
    }

    public function testAuthorizedImageUrlsAreCanonicalAndEveryPanelFieldIsPreserved(): void
    {
        $images = ['own-image'=>$this->image('own-image', '/files/canonical.webp')];
        $input = ['title'=>' Title ', 'meta'=>' Meta ', 'text'=>" First\nSecond ", 'image_id'=>'own-image', 'image_url'=>'https://forged.test/photo', 'alt'=>' Alt ', 'url'=>'/catalog?color=rose', 'button_label'=>' Choose ', 'style'=>'card', 'image_position'=>'right', 'ratio'=>'portrait', 'fit'=>'contain', 'tone'=>'light', 'overlay'=>90, 'html'=>'<script>bad()</script>', 'extra'=>'ignored'];
        foreach (['panel', 'overlay'] as $type) {
            $result = NativeMediaElementNormalizer::normalize($type, $input, $images);
            self::assertSame('/files/canonical.webp', $result['image_url']);
            foreach (['title'=>'Title', 'meta'=>'Meta', 'text'=>"First\nSecond", 'alt'=>'Alt', 'button_label'=>'Choose'] as $key=>$value) self::assertSame($value, $result[$key]);
            foreach (['image_id', 'url', 'style', 'image_position', 'ratio', 'fit', 'tone', 'overlay'] as $key) self::assertSame($input[$key], $result[$key]);
            self::assertArrayNotHasKey('html', $result);
            self::assertArrayNotHasKey('extra', $result);
            self::assertSame($result, NativeMediaElementNormalizer::normalize($type, $result, $images));
        }
        self::assertSame('', NativeMediaElementNormalizer::normalize('panel', ['image_url'=>'https://forged.test/photo'], [])['image_url']);
    }

    public function testGridAndGalleryKeepStableItemIdsAndAllPayloadFields(): void
    {
        foreach (['grid', 'gallery'] as $type) {
            $input = ['items'=>[['id'=>'first-item', 'image_id'=>'own-image', 'title'=>'First', 'image_position'=>'left'], ['id'=>'empty-item']], 'columns'=>4, 'mobile_columns'=>2, 'ratio'=>'square', 'fit'=>'contain', 'style'=>'card'];
            $images = ['own-image'=>$this->image('own-image', '/files/own.webp')];
            $result = NativeMediaElementNormalizer::normalize($type, $input, $images);
            self::assertSame(['first-item', 'empty-item'], array_column($result['items'], 'id'));
            self::assertSame('/files/own.webp', $result['items'][0]['image_url']);
            self::assertSame('left', $result['items'][0]['image_position']);
            self::assertSame('', $result['items'][1]['image_id']);
            foreach (['columns', 'mobile_columns', 'ratio', 'fit', 'style'] as $key) self::assertSame($input[$key], $result[$key]);
            self::assertSame($result, NativeMediaElementNormalizer::normalize($type, $result, $images));
        }
    }

    public function testTheCallerMustProvideAuthorizedSystemMedia(): void
    {
        $id = 'system-kit:flowers:hydrangea.webp';
        $result = NativeMediaElementNormalizer::normalize('panel', ['image_id'=>$id], [$id=>$this->image($id, '/assets/demo/flowers/hydrangea.webp')]);
        self::assertSame('/assets/demo/flowers/hydrangea.webp', $result['image_url']);
        $this->expectException(\DomainException::class);
        NativeMediaElementNormalizer::normalize('panel', ['image_id'=>$id], []);
    }

    public function testMaximumItemCountAndTextBoundariesAreAccepted(): void
    {
        $items = [];
        foreach (range(1, NativeMediaElementNormalizer::MAX_ITEMS) as $index) $items[] = ['id'=>'item-'.$index];
        self::assertCount(24, NativeMediaElementNormalizer::normalize('grid', ['items'=>$items], [])['items']);
        $input = ['title'=>str_repeat('я', 160), 'meta'=>str_repeat('м', 160), 'text'=>str_repeat('т', 4000), 'alt'=>str_repeat('а', 180), 'button_label'=>str_repeat('к', 60)];
        $result = NativeMediaElementNormalizer::normalize('panel', $input, []);
        foreach ($input as $key=>$value) self::assertSame($value, $result[$key]);
    }

    #[DataProvider('validUrls')]
    public function testSafeExplicitUrlsAreAccepted(string $url): void
    {
        self::assertSame($url, NativeMediaElementNormalizer::normalize('panel', ['url'=>$url], [])['url']);
    }

    public static function validUrls(): iterable
    {
        foreach (['', '/', '/catalog?color=rose&size=2', '#section-products', 'https://example.test/flowers', 'http://example.test/a'] as $url) yield [$url];
    }

    #[DataProvider('invalidPayloads')]
    public function testMalformedOrUnauthorizedPayloadsThrowDomainExceptions(string $type, array $input): void
    {
        $this->expectException(\DomainException::class);
        NativeMediaElementNormalizer::normalize($type, $input, []);
    }

    public static function invalidPayloads(): iterable
    {
        yield 'unknown type'=>['video', []];
        foreach (['title'=>160, 'meta'=>160, 'text'=>4000, 'alt'=>180, 'url'=>500, 'button_label'=>60, 'image_id'=>80] as $key=>$maximum) {
            yield 'long '.$key=>['panel', [$key=>str_repeat('x', $maximum + 1)]];
            yield 'wrong type '.$key=>['panel', [$key=>[]]];
            yield 'null '.$key=>['panel', [$key=>null]];
        }
        yield 'nul text'=>['panel', ['text'=>"a\0b"]];
        yield 'foreign image'=>['overlay', ['image_id'=>'foreign-image']];
        foreach (['javascript:alert(1)', '//evil.test/x', '/\\evil.test', '/a b', "https://example.test/\nnext", 'data:text/html,test', 'mailto:owner@example.test', '#bad fragment', 'relative/path'] as $url) yield 'unsafe '.$url=>['panel', ['url'=>$url]];
        foreach (['style'=>'rounded', 'image_position'=>'bottom', 'ratio'=>'auto', 'fit'=>'fill', 'tone'=>'auto', 'overlay'=>91] as $key=>$value) yield 'invalid '.$key=>['overlay', [$key=>$value]];
        foreach ([-1, '20', 1.5, false, null] as $value) yield ['overlay', ['overlay'=>$value]];
        foreach ([0, 5, '2', null] as $value) yield ['grid', ['columns'=>$value]];
        foreach ([0, 3, '2', null] as $value) yield ['gallery', ['mobile_columns'=>$value]];
        foreach ([null, 'bad', ['not-a-list'=>[]], [null], [['id'=>'']], [['id'=>'a']], [['id'=>'bad_id']], [['id'=>'same-id'], ['id'=>'same-id']]] as $items) yield ['grid', ['items'=>$items]];
        $items = [];
        foreach (range(1, 25) as $index) $items[] = ['id'=>'item-'.$index];
        yield 'too many items'=>['gallery', ['items'=>$items]];
    }

    private function image(string $id, string $url): StoreMediaFileView
    {
        return new StoreMediaFileView($id, $id, $url, 'image/webp', 'image', 0, '', '2026-12-10');
    }
}
