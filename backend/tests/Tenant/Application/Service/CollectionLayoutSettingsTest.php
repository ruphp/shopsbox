<?php

declare(strict_types=1);

namespace App\Tests\Tenant\Application\Service;

use App\Tenant\Application\Exception\InvalidTenantInput;
use App\Tenant\Application\Service\CollectionLayoutSettings;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class CollectionLayoutSettingsTest extends TestCase
{
    public function testDefaultGridAndIndependentResponsiveSliderSettings(): void
    {
        $normalizer = new CollectionLayoutSettings();
        self::assertSame(CollectionLayoutSettings::DEFAULTS, $normalizer->normalize([]));
        $result = $normalizer->normalize(['reviews' => ['layout' => 'carousel', 'columns' => '4', 'tablet_columns' => '3', 'mobile_columns' => '2', 'gap' => '24', 'arrows' => '0', 'autoplay' => '1', 'interval' => '7', 'unknown' => 'ignored']]);
        self::assertSame(CollectionLayoutSettings::DEFAULTS['benefits'], $result['benefits']);
        self::assertSame(['layout' => 'carousel', 'columns' => 4, 'tablet_columns' => 3, 'mobile_columns' => 2, 'gap' => 24, 'arrows' => false, 'autoplay' => true, 'interval' => 7], $result['reviews']);
    }

    #[DataProvider('invalidSettings')]
    public function testInvalidSettingsAreRejected(array $input): void
    {
        $this->expectException(InvalidTenantInput::class);
        (new CollectionLayoutSettings())->normalize($input);
    }

    public static function invalidSettings(): iterable
    {
        yield [['reviews' => 'invalid']];
        foreach (['layout' => 'html', 'columns' => 8, 'mobile_columns' => 4, 'tablet_columns' => 0, 'gap' => '16px;display:none', 'interval' => 1, 'arrows' => 'yes', 'autoplay' => []] as $key => $value) yield [['benefits' => [$key => $value]]];
    }
}
