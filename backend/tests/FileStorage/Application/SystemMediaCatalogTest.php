<?php

declare(strict_types=1);

namespace App\Tests\FileStorage\Application;

use App\FileStorage\Application\SystemMediaCatalog;
use App\Tenant\Application\Service\StorefrontKitCatalog;
use PHPUnit\Framework\TestCase;

final class SystemMediaCatalogTest extends TestCase
{
    public function testArchivedKitBannersRemainValidSharedMediaReferences(): void
    {
        $catalog = new SystemMediaCatalog();
        $files = [];
        foreach ($catalog->kitImages() as $file) $files[$file->id] = $file;
        $browser = array_column($catalog->browserCatalog()['items'], null, 'id');
        $styles = StorefrontKitCatalog::styles('flowers', includeArchived: true);
        foreach (['botanical', 'powder', 'gallery', 'garden', 'orchid'] as $id) {
            foreach ($styles[$id]['images'] as $image) {
                $reference = 'system-kit:flowers:'.$image;
                self::assertArrayHasKey($reference, $files);
                self::assertSame('/assets/demo/flowers/'.$image, $files[$reference]->publicUrl);
                self::assertFileExists(dirname(__DIR__, 3).'/public'.$files[$reference]->publicUrl);
                self::assertSame('shared', $browser[$reference]['source']);
                self::assertSame(0, $browser[$reference]['size']);
                self::assertSame('banners', $browser[$reference]['system_category']);
                self::assertSame('shared:banners:flowers', $browser[$reference]['system_folder']);
            }
        }
        self::assertCount(count($browser), array_unique(array_column($catalog->browserCatalog()['items'], 'id')));
    }
}
