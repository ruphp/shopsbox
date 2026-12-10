<?php
declare(strict_types=1);
namespace App\Tests\Tenant\Application\Service;

use App\Tenant\Application\Service\StorefrontKitCatalog;
use PHPUnit\Framework\TestCase;

final class KitExamplePagesTest extends TestCase
{
    public function testEveryRegisteredThemeHasDistinctValidExamplePages(): void
    {
        foreach (array_keys(StorefrontKitCatalog::THEMES) as $theme) {
            $pages = StorefrontKitCatalog::pages($theme);
            self::assertCount(2, $pages, $theme);
            self::assertCount(2, array_unique(array_column($pages, 'slug')));
            foreach ($pages as $page) {
                self::assertNotEmpty($page['title']);
                self::assertGreaterThan(150, mb_strlen($page['body']));
            }
        }
        self::assertSame('Как выбрать букет', StorefrontKitCatalog::pages('flowers')[1]['title']);
        self::assertSame('Как выбрать подарок', StorefrontKitCatalog::pages('gifts')[1]['title']);
        self::assertSame('Как подобрать уход', StorefrontKitCatalog::pages('cosmetics')[1]['title']);
    }
}
