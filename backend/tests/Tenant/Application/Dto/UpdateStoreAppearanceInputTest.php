<?php

declare(strict_types=1);

namespace App\Tests\Tenant\Application\Dto;

use App\Tenant\Application\Dto\UpdateStoreAppearanceInput;
use PHPUnit\Framework\TestCase;

final class UpdateStoreAppearanceInputTest extends TestCase
{
    public function testLegacyPositionalInputLeavesCompositionUnspecified(): void
    {
        $input = new UpdateStoreAppearanceInput('owner@example.test', 'classic', '#0077b6', 'Hero', '', ['hero']);
        self::assertNull($input->homeLayout);
        self::assertNull($input->heroPresentation);
        self::assertNull($input->designStyle);
    }

    public function testCompositionPropertiesAreAppendedAndAcceptNamedValues(): void
    {
        $parameters = (new \ReflectionMethod(UpdateStoreAppearanceInput::class, '__construct'))->getParameters();
        self::assertSame(['homeLayout', 'heroPresentation', 'designStyle'], array_map(static fn (\ReflectionParameter $parameter): string => $parameter->getName(), array_slice($parameters, -3)));
        $input = new UpdateStoreAppearanceInput(
            'owner@example.test', 'classic', '#0077b6', 'Hero', '', ['hero'], homeLayout: 'story', heroPresentation: 'mosaic',
        );
        self::assertSame('story', $input->homeLayout);
        self::assertSame('mosaic', $input->heroPresentation);
    }
}
