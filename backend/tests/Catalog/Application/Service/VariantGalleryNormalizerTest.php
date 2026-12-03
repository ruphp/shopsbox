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
        foreach (['shared', 'append', 'replace'] as $mode) self::assertSame(['mode' => $mode, 'include_in_general' => true, 'media_ids' => ['own']], (new VariantGalleryNormalizer())->normalize($mode, true, ['own', 'own'], [$image]));
    }

    public function testRejectsForeignMediaWrongModeAndLimit(): void
    {
        foreach ([['wrong', []], ['replace', ['foreign']], ['replace', array_fill(0, 13, 'id')], ['append', [['nested']]]] as [$mode, $ids]) {
            try { (new VariantGalleryNormalizer())->normalize($mode, false, $ids, []); self::fail('Invalid gallery accepted'); }
            catch (InvalidArgumentException $error) { self::assertNotSame('', $error->getMessage()); }
        }
    }
}
