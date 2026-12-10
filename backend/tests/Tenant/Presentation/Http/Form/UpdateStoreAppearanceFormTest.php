<?php

declare(strict_types=1);

namespace App\Tests\Tenant\Presentation\Http\Form;

use App\Tenant\Presentation\Http\Form\UpdateStoreAppearanceForm;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;

final class UpdateStoreAppearanceFormTest extends TestCase
{
    public function testMissingCompositionRemainsNullAndDefersHeroOrderToSavedLayout(): void
    {
        $input = (new UpdateStoreAppearanceForm())->fromRequest($this->request(), 'owner@example.test');
        self::assertNull($input->homeLayout);
        self::assertNull($input->heroPresentation);
        self::assertSame(['categories', 'hero', 'content'], $input->sections);
    }

    public function testClassicCompositionKeepsHeroFirst(): void
    {
        $input = (new UpdateStoreAppearanceForm())->fromRequest($this->request(['home_layout' => 'classic', 'hero_presentation' => 'slider']), 'owner@example.test');
        self::assertSame('classic', $input->homeLayout);
        self::assertSame('slider', $input->heroPresentation);
        self::assertSame(['hero', 'categories', 'content'], $input->sections);
    }

    public function testNewCompositionsPreserveSubmittedOrder(): void
    {
        foreach (['catalog', 'promotional', 'brand', 'collections', 'story'] as $layout) {
            $input = (new UpdateStoreAppearanceForm())->fromRequest($this->request(['home_layout' => $layout, 'hero_presentation' => 'mosaic']), 'owner@example.test');
            self::assertSame($layout, $input->homeLayout);
            self::assertSame('mosaic', $input->heroPresentation);
            self::assertSame(['categories', 'hero', 'content'], $input->sections);
        }
    }

    public function testExplicitBlankValuesAreNotTreatedAsCachedMissingFields(): void
    {
        $input = (new UpdateStoreAppearanceForm())->fromRequest($this->request(['home_layout' => '', 'hero_presentation' => '']), 'owner@example.test');
        self::assertSame('', $input->homeLayout);
        self::assertSame('', $input->heroPresentation);
    }

    private function request(array $composition = []): Request
    {
        return new Request([], array_merge([
            'enabled_sections' => ['hero', 'content', 'categories'],
            'section_positions' => ['hero' => 2, 'content' => 3, 'categories' => 1],
        ], $composition));
    }
}
