<?php

declare(strict_types=1);

namespace App\Tests\Catalog\Application\Service;

use App\Catalog\Application\Service\VariantGalleryNormalizer;
use App\FileStorage\Application\Dto\StoreMediaFileView;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class VariantGalleryNormalizerTest extends TestCase
{
    public function testModesAndDuplicatePhotos(): void
    {
        $image = new StoreMediaFileView('own', 'a.jpg', '/a.jpg', 'image/jpeg', 'image', 1, '', '2026-12-03');
        self::assertSame(['media_ids' => ['own']], (new VariantGalleryNormalizer())->normalize(['own', 'own'], [$image]));
    }

    public function testRejectsForeignMediaWrongModeAndLimit(): void
    {
        foreach ([['foreign'], array_fill(0, 13, 'id'), [['nested']]] as $ids) {
            try { (new VariantGalleryNormalizer())->normalize($ids, []); self::fail('Invalid gallery accepted'); }
            catch (InvalidArgumentException $error) { self::assertNotSame('', $error->getMessage()); }
        }
    }
}
