<?php

declare(strict_types=1);

namespace App\Tests\Tenant\Application\Service;

use App\FileStorage\Application\Contracts\StoreMediaLibraryRepository;
use App\FileStorage\Application\Dto\StoreMediaFileView;
use App\Tenant\Application\Contracts\StoreRepository;
use App\Tenant\Application\Dto\StoreSettingsView;
use App\Tenant\Application\Exception\StoreSettingsAccessDenied;
use App\Tenant\Application\Service\MerchantPageLayout;
use PHPUnit\Framework\TestCase;

final class MerchantPageLayoutTest extends TestCase
{
    private function document(string $image): array
    {
        $element = ['id' => 'element-one', 'type' => 'image', 'image_id' => $image, 'image_url' => 'https://foreign.test/image'];
        $column = ['id' => 'column-one', 'span' => 12, 'elements' => [$element]];
        $row = ['id' => 'row-one', 'columns' => [$column]];
        return ['version' => 1, 'sections' => [['id' => 'section-one', 'rows' => [$row]]]];
    }
    private function service(): MerchantPageLayout
    {
        $stores = $this->createStub(StoreRepository::class);
        $stores->method('findSettingsByOwnerEmail')->willReturn(new StoreSettingsView('tenant', 'store', 'Shop', 'shop', 'shop.test', 'active', 'RUB', 'UTC', null, null, null));
        $media = $this->createStub(StoreMediaLibraryRepository::class);
        $media->method('listByStore')->willReturn([new StoreMediaFileView('own-image', 'own.jpg', '/media/own.jpg', 'image/jpeg', 'image', 10, '', '2026-12-03')]);
        return new MerchantPageLayout($media, $stores);
    }
    public function testAuthoritativeOwnMediaUrlAndJsonDecode(): void
    {
        $document = MerchantPageLayout::decode(json_encode($this->document('own-image'), JSON_THROW_ON_ERROR));
        $result = $this->service()->normalize('owner', 'store', $document);
        self::assertSame('/media/own.jpg', $result['sections'][0]['rows'][0]['columns'][0]['elements'][0]['image_url']);
        self::assertSame('page', $result['sections'][0]['surface']);
    }
    public function testForeignStoreCannotNormalizeLayout(): void
    {
        $this->expectException(StoreSettingsAccessDenied::class);
        $this->service()->normalize('owner', 'another-store', $this->document('own-image'));
    }
    public function testForeignImageIsRejectedWithAnEditablePageError(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('медиатеки своего магазина');
        $this->service()->normalize('owner', 'store', $this->document('foreign-image'));
    }
    public function testMalformedJsonDoesNotFallBackToAnEmptyLayout(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        MerchantPageLayout::decode('{broken');
    }

    public function testMerchantPageAcceptsSixteenSectionsAndRejectsSeventeen(): void
    {
        $sections = [];
        for ($i = 0; $i < 17; ++$i) $sections[] = ['id' => 'section-'.$i, 'rows' => [[
            'id' => 'row-'.$i, 'columns' => [['id' => 'column-'.$i, 'span' => 12, 'elements' => []]],
        ]]];
        $service = $this->service();
        $result = $service->normalize('owner', 'store', ['version' => 1, 'sections' => array_slice($sections, 0, 16)]);
        self::assertCount(16, $result['sections']);
        self::assertSame($result, $service->normalize('owner', 'store', $result));
        $withContent = MerchantPageLayout::withContentSection($result);
        self::assertCount(17, $service->normalize('owner', 'store', $withContent)['sections']);
        $this->expectException(\InvalidArgumentException::class);
        $service->normalize('owner', 'store', ['version' => 1, 'sections' => $sections]);
    }

    public function testPageHeadingAndBodyUseThePersistedCopyAndCannotBeHidden(): void
    {
        $document = MerchantPageLayout::withContentSection(MerchantPageLayout::EMPTY);
        $section = &$document['sections'][0];
        $section['enabled'] = false;
        $section['placement'] = 'before';
        [$heading, $text] = $section['rows'][0]['columns'][0]['elements'];
        $heading['level'] = 3;
        $section['rows'][0]['columns'][0]['elements'] = [
            $heading + ['responsive' => ['mobile' => ['hidden' => true]]],
            array_replace($text, ['text' => 'An unrelated duplicate', 'format' => 'html', 'font_weight' => 500]),
        ];
        $normalized = $this->service()->normalize('owner', 'store', $document);
        self::assertSame($normalized, MerchantPageLayout::withContentSection($normalized));
        $core = $normalized['sections'][0];
        self::assertTrue($core['enabled']);
        self::assertSame('content', $core['placement']);
        [$heading, $text] = $core['rows'][0]['columns'][0]['elements'];
        self::assertSame(1, $heading['level']);
        self::assertArrayNotHasKey('responsive', $heading);
        self::assertSame('', $text['text']);
        self::assertArrayNotHasKey('format', $text);
        self::assertSame(500, $text['font_weight']);
    }

    public function testDeletingAPartOfTheCoreSectionIsRejected(): void
    {
        $document = MerchantPageLayout::withContentSection(MerchantPageLayout::EMPTY);
        array_pop($document['sections'][0]['rows'][0]['columns'][0]['elements']);
        $this->expectException(\InvalidArgumentException::class);
        $this->service()->normalize('owner', 'store', $document);
    }
}
