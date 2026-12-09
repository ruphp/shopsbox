<?php

declare(strict_types=1);

namespace App\Tests\Storefront\Application\UseCase;

use App\Storefront\Application\Service\FavoriteSelection;
use PHPUnit\Framework\TestCase;

final class FavoriteSelectionTest extends TestCase
{
    private function id(int $n): string { return sprintf('00000000-0000-7000-8000-%012d', $n); }

    public function testMalformedSessionAndDuplicatesAreBounded(): void
    {
        self::assertSame([], FavoriteSelection::normalize('broken'));
        self::assertSame([$this->id(1)], FavoriteSelection::normalize([$this->id(1), [], 'bad', $this->id(1)]));
        self::assertCount(50, FavoriteSelection::normalize(array_map($this->id(...), range(1, 100))));
    }

    public function testExplicitAddAndRemoveAreIdempotent(): void
    {
        $ids = FavoriteSelection::change([], $this->id(1), true);
        self::assertSame($ids, FavoriteSelection::change($ids, $this->id(1), true));
        self::assertSame([], FavoriteSelection::change($ids, $this->id(1), false));
        self::assertSame([], FavoriteSelection::change([], $this->id(1), false));
    }

    public function testFullSelectionStillAllowsExistingAndRemoval(): void
    {
        $ids = array_map($this->id(...), range(1, 50));
        self::assertSame($ids, FavoriteSelection::change($ids, $this->id(1), true));
        self::assertCount(49, FavoriteSelection::change($ids, $this->id(1), false));
        $this->expectException(\LengthException::class);
        FavoriteSelection::change($ids, $this->id(51), true);
    }

    public function testInvalidIdCannotEnterTheSelection(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        FavoriteSelection::change([], 'not-a-product', true);
    }
}
