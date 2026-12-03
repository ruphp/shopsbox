<?php

declare(strict_types=1);

namespace App\Tests\Tenant\Application\Service;

use App\Tenant\Application\Exception\InvalidTenantInput;
use App\Tenant\Application\Service\StoreDesignTokens;
use PHPUnit\Framework\TestCase;

final class StoreDesignTokensTest extends TestCase
{
    public function testNormalizesOverridesAndKeepsZero(): void
    {
        self::assertSame(['card_radius' => 0, 'text_color' => '#abcdef', 'section_space' => 64, 'card_shadow' => 'small'], (new StoreDesignTokens())->normalize(['card_radius' => '0', 'text_color' => '#ABCDEF', 'section_space' => '64', 'card_shadow' => 'small', 'text_size' => '']));
    }

    public function testAllFieldLimitsAndDefaults(): void
    {
        $service = new StoreDesignTokens();
        foreach (StoreDesignTokens::GROUPS as $fields) foreach ($fields as $key => $field) {
            if (is_int($field[1])) {
                self::assertSame([$key => $field[1]], $service->normalize([$key => $field[1]]));
                self::assertSame([$key => $field[2]], $service->normalize([$key => $field[2]]));
                try { $service->normalize([$key => $field[2] + 1]); self::fail('Limit accepted'); } catch (InvalidTenantInput $error) { self::assertSame('design_tokens', $error->field); }
            }
        }
    }

    public function testRejectsCssAndUnknownValues(): void
    {
        foreach ([['unknown' => 5], ['text_color' => 'red;display:none'], ['text_size' => '16px'], ['text_size' => 16.5], ['text_size' => []], ['card_shadow' => 'url(https://evil.test)']] as $input) {
            try { (new StoreDesignTokens())->normalize($input); self::fail('Invalid style accepted'); } catch (InvalidTenantInput $error) { self::assertSame('design_tokens', $error->field); }
        }
    }
}
