<?php

declare(strict_types=1);

namespace App\Tests\Tenant\Application\Service;

use App\FileStorage\Application\SystemMediaCatalog;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class KitDemoReviewPairsTest extends TestCase
{
    #[DataProvider('curatedPairs')]
    public function testDemoReviewsKeepTheirCuratedPortraits(string $theme, array $expected): void
    {
        $root = dirname(__DIR__, 4);
        $kit = json_decode(file_get_contents($root.'/resources/storefront-kits/'.$theme.'/kit.json'), true, 32, JSON_THROW_ON_ERROR);
        $actual = array_map(static fn (array $review): array => [$review['author'], $review['avatar']], $kit['reviews']);
        self::assertSame(array_map(static fn (array $pair): array => array_slice($pair, 0, 2), $expected), $actual);

        $avatars = array_column((new SystemMediaCatalog())->reviewAvatars(), null, 'key');
        foreach ($expected as [$author, $avatarId, $catalogLabel]) {
            self::assertArrayHasKey($avatarId, $avatars, $theme.': '.$author);
            self::assertSame($catalogLabel, $avatars[$avatarId]['label'], $theme.': '.$author);
            self::assertFileExists($root.'/public'.$avatars[$avatarId]['url']);
        }
    }

    // Explicit editorial fixtures, never a gender or portrait inference rule for merchant names.
    public static function curatedPairs(): iterable
    {
        yield 'flowers' => ['flowers', [
            ['Анна', 'person-1', 'Женщина, 30 лет'],
            ['Михаил', 'person-2', 'Мужчина, 35 лет'],
            ['Елена', 'person-3', 'Женщина, 55 лет'],
        ]];
        yield 'gifts' => ['gifts', [
            ['Мария', 'person-4', 'Женщина, 28 лет'],
            ['Алексей', 'person-5', 'Мужчина, 45 лет'],
            ['Ольга', 'person-6', 'Женщина, 38 лет'],
        ]];
        yield 'cosmetics' => ['cosmetics', [
            ['Дарья', 'person-4', 'Женщина, 28 лет'],
            ['Наталья', 'person-8', 'Женщина, 60 лет'],
            ['Ирина', 'person-10', 'Женщина, 45 лет'],
        ]];
    }
}
