<?php

declare(strict_types=1);

namespace App\Tests\Tenant\Application\Service;

use App\FileStorage\Application\Contracts\StoreMediaLibraryRepository;
use App\FileStorage\Application\Dto\StoreMediaFileView;
use App\Tenant\Application\Dto\StoreSettingsView;
use App\Tenant\Application\Service\SectionLibraryNormalizer;
use PHPUnit\Framework\TestCase;

final class SectionLibraryNormalizerTest extends TestCase
{
    private function store(): StoreSettingsView { return new StoreSettingsView('tenant', 'store', 'Shop', 'shop', 'shop.test', 'active', 'RUB', 'UTC', null, null, null); }
    private function section(string $image = 'own'): array
    {
        $column = ['id' => 'column-one', 'span' => 12, 'elements' => [['id' => 'image-one', 'type' => 'image', 'image_id' => $image, 'image_url' => 'https://wrong.test/photo']]];
        return ['id' => 'section-one', 'surface' => 'page', 'placement' => 'before', 'enabled' => false, 'rows' => [['id' => 'row-one', 'columns' => [$column]]]];
    }
    private function normalizer(): SectionLibraryNormalizer
    {
        $media = $this->createStub(StoreMediaLibraryRepository::class);
        $media->method('listByStore')->willReturn([new StoreMediaFileView('own', 'own.jpg', '/media/own.jpg', 'image/jpeg', 'image', 10, '', '2026-12-03')]);
        return new SectionLibraryNormalizer($media);
    }
    public function testPortableSectionAndAuthoritativeMedia(): void
    {
        $result = $this->normalizer()->normalize($this->store(), $this->section());
        self::assertArrayNotHasKey('surface', $result); self::assertArrayNotHasKey('placement', $result); self::assertArrayNotHasKey('enabled', $result);
        self::assertSame('/media/own.jpg', $result['rows'][0]['columns'][0]['elements'][0]['image_url']);
        self::assertSame($result, $this->normalizer()->normalize($this->store(), $result));
        self::assertSame('Секция', SectionLibraryNormalizer::name(' Секция '));
    }
    public function testForeignMediaRejected(): void { $this->expectException(\InvalidArgumentException::class); $this->normalizer()->normalize($this->store(), $this->section('foreign')); }
    public function testInvalidNameRejected(): void { $this->expectException(\InvalidArgumentException::class); SectionLibraryNormalizer::name(str_repeat('я', 81)); }
    public function testNulInSectionRejectedBeforeDatabaseWrite(): void
    {
        $section = $this->section(); $section['label'] = "bad\0name";
        $this->expectException(\InvalidArgumentException::class); $this->normalizer()->normalize($this->store(), $section);
    }
}
