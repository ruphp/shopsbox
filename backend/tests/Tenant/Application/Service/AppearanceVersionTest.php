<?php

declare(strict_types=1);

namespace App\Tests\Tenant\Application\Service;

use App\Tenant\Application\Service\AppearanceVersion;
use PHPUnit\Framework\TestCase;

final class AppearanceVersionTest extends TestCase
{
    public function testObjectKeyOrderDoesNotChangeTheVersion(): void
    {
        self::assertSame(AppearanceVersion::token(['b' => ['c' => 1, 'd' => 2], 'a' => 1]), AppearanceVersion::token(['a' => 1, 'b' => ['d' => 2, 'c' => 1]]));
    }
    public function testListOrderAndDraftContentChangeTheVersion(): void
    {
        self::assertNotSame(AppearanceVersion::token(['sections' => ['a', 'b']]), AppearanceVersion::token(['sections' => ['b', 'a']]));
        self::assertNotSame(AppearanceVersion::token(['hero_title' => 'A']), AppearanceVersion::token(['hero_title' => 'A', 'appearance_draft' => ['hero_title' => 'B']]));
    }
}
