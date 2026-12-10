<?php

declare(strict_types=1);

namespace App\Tests\Tenant\Application\Service;

use App\FileStorage\Application\Dto\StoreMediaFileView;
use App\FileStorage\Application\SystemMediaCatalog;
use App\Tenant\Application\Exception\InvalidTenantInput;
use App\Tenant\Application\Service\LayoutDocumentNormalizer;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class LayoutSectionMobileBackgroundTest extends TestCase
{
    public function testMissingMobileFieldsDoNotChangeLegacyCanonicalDocument(): void
    {
        $normalizer = new LayoutDocumentNormalizer();
        $document = $normalizer->normalize($this->document(), [], []);
        self::assertSame($document, $normalizer->normalize($document, [], []));
        foreach (['mobile_background_image_id', 'mobile_background_image_url', 'mobile_background_position', 'mobile_background_overlay', 'background_overlay_tone', 'mobile_background_overlay_tone'] as $field) self::assertArrayNotHasKey($field, $document['sections'][0]);
    }

    public function testOwnAndSystemMobileImagesHaveAuthoritativeUrlsAndRoundTrip(): void
    {
        $own = new StoreMediaFileView('own-mobile', 'mobile.jpg', '/media/mobile.jpg', 'image/jpeg', 'image', 10, '', '2026-12-10');
        $system = (new SystemMediaCatalog())->bannerImages()[0];
        $normalizer = new LayoutDocumentNormalizer();
        foreach ([$own, $system] as $image) {
            $document = $this->document(['mobile_background_image_id' => $image->id, 'mobile_background_image_url' => 'https://forged.test/image.jpg',
                'mobile_background_position' => 'top', 'background_overlay' => 60, 'mobile_background_overlay' => 0,
                'background_overlay_tone' => 'dark', 'mobile_background_overlay_tone' => 'light']);
            $images = $image === $own ? [$image->id => $image] : [];
            $result = $normalizer->normalize($document, $images, []);
            self::assertSame($image->publicUrl, $result['sections'][0]['mobile_background_image_url']);
            self::assertSame(0, $result['sections'][0]['mobile_background_overlay']);
            self::assertSame($result, $normalizer->normalize($result, $images, []));
            self::assertSame($image->publicUrl, $normalizer->normalize($document, $images, [], true)['sections'][0]['mobile_background_image_url']);
        }
        foreach (['center', 'top', 'bottom', 'left', 'right'] as $position) foreach (['dark', 'light'] as $tone) {
            $result = $normalizer->normalize($this->document(['mobile_background_position' => $position, 'background_overlay_tone' => $tone, 'mobile_background_overlay_tone' => $tone, 'mobile_background_overlay' => 90]), [], []);
            self::assertSame($result, $normalizer->normalize($result, [], []));
        }
    }

    public function testClearMobileImageAndForgedUrlWithoutIdCannotPersistUrl(): void
    {
        foreach ([['mobile_background_image_id' => '', 'mobile_background_image_url' => 'https://forged.test/photo'], ['mobile_background_image_url' => 'javascript:alert(1)']] as $fields) {
            $section = (new LayoutDocumentNormalizer())->normalize($this->document($fields), [], [])['sections'][0];
            self::assertSame('', $section['mobile_background_image_id']); self::assertSame('', $section['mobile_background_image_url']);
        }
    }

    #[DataProvider('invalidFields')]
    public function testInvalidMobileMediaAndOverlaySettingsAreRejected(array $fields): void
    {
        $this->expectException(InvalidTenantInput::class);
        (new LayoutDocumentNormalizer())->normalize($this->document($fields), [], []);
    }

    public static function invalidFields(): iterable
    {
        foreach (['foreign-store', 'https://external.test/image.jpg', null, [], 1] as $id) yield [['mobile_background_image_id' => $id]];
        foreach ([-1, 91, '0', false, null] as $overlay) yield [['mobile_background_overlay' => $overlay]];
        foreach (['background_overlay_tone', 'mobile_background_overlay_tone'] as $field) foreach (['auto', '#fff', 'light;display:none', null] as $tone) yield [[$field => $tone]];
        foreach (['middle', 'top;display:none', null] as $position) yield [['mobile_background_position' => $position]];
    }

    private function document(array $fields = []): array
    {
        $section = ['id' => 'section-one', 'rows' => [['id' => 'row-one', 'columns' => [['id' => 'column-one', 'span' => 12, 'elements' => []]]]]] + $fields;
        return ['version' => 1, 'sections' => [$section]];
    }
}
