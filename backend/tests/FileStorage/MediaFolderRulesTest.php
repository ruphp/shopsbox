<?php

declare(strict_types=1);

namespace App\Tests\FileStorage;

use App\FileStorage\Application\MediaFolderRules;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class MediaFolderRulesTest extends TestCase
{
    public function testNamesAreNormalizedAndTypesAreBounded(): void
    {
        self::assertSame('summer-2026', MediaFolderRules::name(' Summer-2026 '));
        self::assertSame('a', MediaFolderRules::name('a'));
        self::assertSame(str_repeat('a', 48), MediaFolderRules::name(str_repeat('a', 48)));
        foreach (['image', 'video', 'document'] as $type) self::assertSame($type, MediaFolderRules::type($type));
    }
    #[DataProvider('invalidNames')]
    public function testInvalidNamesAreRejected(string $name): void { $this->expectException(\InvalidArgumentException::class); MediaFolderRules::name($name); }
    public static function invalidNames(): iterable
    {
        foreach (['', '1photo', 'фото', 'my folder', 'my.folder', '.hidden', '../photo', 'a/b', 'a\\b', '-photo', 'photo-', 'my_folder', "a\0b", str_repeat('a', 49)] as $name) yield [$name];
    }
    public function testSystemAssetsAreNotFolderTypes(): void { $this->expectException(\InvalidArgumentException::class); MediaFolderRules::type('icons'); }
}
