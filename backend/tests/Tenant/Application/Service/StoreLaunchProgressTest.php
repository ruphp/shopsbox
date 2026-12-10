<?php

declare(strict_types=1);

namespace App\Tests\Tenant\Application\Service;

use App\Tenant\Application\Dto\StoreLaunchProgress;
use App\Tenant\Application\Dto\StoreSettingsView;
use PHPUnit\Framework\TestCase;

final class StoreLaunchProgressTest extends TestCase
{
    public function testDefaultStoreHasNoCompletedSteps(): void
    {
        $progress = StoreLaunchProgress::fromSettings($this->settings(), 0);
        self::assertFalse($progress->detailsReady);
        self::assertFalse($progress->catalogReady());
        self::assertFalse($progress->appearanceReady);
        self::assertFalse($progress->publicationReady);
        self::assertSame(0, $progress->completedCount());
    }

    public function testThematicStartBeginsWithAppearanceAndDemoDoesNotCompleteSteps(): void
    {
        $theme=\App\Tenant\Application\Service\StorefrontKitBlueprint::build([],'Новый магазин','flowers','botanical');
        $theme['launch_setup']=['version'=>2,'theme'=>'flowers','style'=>'botanical','products'=>true,'content'=>true];
        $theme['starter_preset']=true;$theme['configured']=false;
        $initial=StoreLaunchProgress::fromSettings($this->settings(email:'owner@example.test',phone:'+79990000000',theme:$theme),10,0);
        self::assertTrue($initial->thematicStart);
        self::assertSame(0,$initial->completedCount());
        self::assertSame('appearance',$initial->nextStep());
        unset($theme['starter_preset']);$theme['configured']=true;
        $confirmed=StoreLaunchProgress::fromSettings($this->settings(email:'owner@example.test',phone:'+79990000000',theme:$theme),10,0);
        self::assertSame('details',$confirmed->nextStep());
        self::assertSame('/owner#launch-details',$initial->returnAfter($confirmed,'appearance'));
    }

    public function testStarterContentDoesNotCompleteAnyStepAndAppearanceComesBeforeProducts(): void
    {
        $theme = \App\Tenant\Application\Service\StoreStylePresets::initialTheme('Мой магазин', 'sage');
        $theme['starter_product_ids'] = ['sample-1', 'sample-2', 'sample-3', 'sample-4'];
        $theme['hero_text'] = 'Готовое описание';
        $theme['sections'] = ['hero', 'featured', 'benefits', 'content', 'faq'];
        $initial = StoreLaunchProgress::fromSettings($this->settings(email: 'owner@example.test', phone: '+79990000000', theme: $theme), 4, 0);
        self::assertSame(0, $initial->completedCount());
        self::assertSame('details', $initial->nextStep());
        $details = StoreLaunchProgress::fromSettings($this->settings(description: 'Своё описание', email: 'owner@example.test', phone: '+79990000000', theme: $theme), 4, 0);
        self::assertSame('appearance', $details->nextStep());
        self::assertSame('/owner#launch-appearance', $initial->returnAfter($details, 'details'));
        unset($theme['starter_preset']); $theme['configured'] = true;
        $appearance = StoreLaunchProgress::fromSettings($this->settings(description: 'Своё описание', email: 'owner@example.test', phone: '+79990000000', theme: $theme), 4, 0);
        self::assertSame('products', $appearance->nextStep());
        self::assertSame('/owner#launch-products', $details->returnAfter($appearance, 'appearance'));
    }

    public function testDetailsRequireAllThreePersistedValuesButNotLegalOrDeliveryData(): void
    {
        foreach ([null, '', 'Описание'] as $description) {
            foreach ([null, '', 'shop@example.test'] as $email) {
                foreach ([null, '', '+70000000000'] as $phone) {
                    $settings = $this->settings(description: $description, email: $email, phone: $phone);
                    self::assertSame((bool) ($description && $email && $phone), StoreLaunchProgress::fromSettings($settings, 0)->detailsReady);
                }
            }
        }
    }

    public function testOnlyPublishedActiveProductsCompleteCatalogStep(): void
    {
        self::assertFalse(StoreLaunchProgress::fromSettings($this->settings(), 1, 0)->catalogReady());
        self::assertTrue(StoreLaunchProgress::fromSettings($this->settings(), 1, 1)->catalogReady());
        self::assertSame(12, StoreLaunchProgress::fromSettings($this->settings(), 12)->productCount);
    }

    public function testAppearanceDraftDoesNotCountAsPublishedConfiguration(): void
    {
        foreach ([[], ['template' => 'classic', 'primary_color' => '#0077b6', 'sections' => ['hero', 'featured']], ['template' => '', 'primary_color' => '', 'sections' => []], ['appearance_draft' => ['configured' => true, 'template' => 'gifts', 'hero_title' => 'Draft']]] as $theme) {
            self::assertFalse(StoreLaunchProgress::fromSettings($this->settings(theme: $theme), 0)->appearanceReady);
        }
    }

    public function testOriginalRootAppearanceCriteriaRemainIndependent(): void
    {
        foreach ([['configured' => true], ['template' => 'gifts'], ['primary_color' => '#ff0000'], ['hero_title' => 'Title'], ['hero_text' => 'Text'], ['logo_image_id' => 'image'], ['hero_image_id' => 'image'], ['sections' => ['hero']]] as $theme) {
            self::assertTrue(StoreLaunchProgress::fromSettings($this->settings(theme: $theme), 0)->appearanceReady);
        }
    }

    public function testReviewSubmissionIsNotPublication(): void
    {
        foreach (['draft', 'pending_review', 'rejected', 'blocked', 'published'] as $status) {
            $progress = StoreLaunchProgress::fromSettings($this->settings(publication: $status), 0);
            self::assertSame($status === 'published', $progress->publicationReady);
            self::assertSame(in_array($status, ['pending_review', 'published'], true), $progress->publicationSubmitted);
            self::assertSame((int) $progress->publicationSubmitted, $progress->completedCount());
        }
    }

    public function testCompletedCountDoesNotForceSequentialCompletion(): void
    {
        $progress = StoreLaunchProgress::fromSettings($this->settings(theme: ['configured' => true], publication: 'published'), 1, 1);
        self::assertSame(3, $progress->completedCount());
        self::assertFalse($progress->detailsReady);
    }

    public function testContextIsStableOpaqueAndStoreScoped(): void
    {
        $first = StoreLaunchProgress::fromSettings($this->settings(), 0);
        self::assertMatchesRegularExpression('/^[a-f0-9]{64}$/', $first->contextKey);
        self::assertSame($first->contextKey, StoreLaunchProgress::fromSettings($this->settings(theme: ['configured' => true]), 10)->contextKey);
        $other = new StoreSettingsView('tenant', 'other-store', 'Shop', 'shop', 'shop.test', 'draft', 'RUB', 'UTC', null, null, null);
        self::assertNotSame($first->contextKey, StoreLaunchProgress::fromSettings($other, 0)->contextKey);
    }

    public function testDraftSaveDoesNotReturnButProductPublicationReturnsToNextPendingStep(): void
    {
        $settings = $this->settings(description: 'Description', email: 'owner@example.test', phone: '+70000000000');
        $empty = StoreLaunchProgress::fromSettings($settings, 0);
        $draft = StoreLaunchProgress::fromSettings($settings, 1);
        $published = StoreLaunchProgress::fromSettings($settings, 1, 1);
        self::assertNull($empty->returnAfter($draft, 'products'));
        self::assertSame('/owner#launch-appearance', $draft->returnAfter($published, 'products'));
        self::assertNull($published->returnAfter($published, 'products'));
    }

    public function testHistoricalCompletionDoesNotReopenSetupOrForceRedirectAfterRegression(): void
    {
        $historical = StoreLaunchProgress::fromSettings($this->settings(), 0, 0, true);
        self::assertTrue($historical->initialComplete());
        self::assertSame(0, $historical->completedCount());
        self::assertFalse($historical->catalogReady());
        self::assertNull($historical->returnAfter(StoreLaunchProgress::fromSettings($this->settings(), 1, 1, true), 'products'));
    }

    public function testLastExpectedStepReturnsToOperationalOverview(): void
    {
        $settings = $this->settings(description: 'Description', email: 'owner@example.test', phone: '+70000000000', theme: ['configured' => true], publication: 'pending_review');
        $before = StoreLaunchProgress::fromSettings($settings, 1, 0);
        $after = StoreLaunchProgress::fromSettings($settings, 1, 1, true);
        self::assertSame('/owner', $before->returnAfter($after, 'products'));
    }

    private function settings(?string $description = null, ?string $email = null, ?string $phone = null, array $theme = [], string $publication = 'draft'): StoreSettingsView
    {
        return new StoreSettingsView('tenant', 'store', 'Shop', 'shop', 'shop.test', 'draft', 'RUB', 'UTC', $description, $email, $phone, themeSettings: $theme, publicationStatus: $publication);
    }

    public function testGuidedLaunchRequiresOnlyChoiceAndPublication(): void
    {
        $theme = ['launch_setup'=>['version'=>3], 'starter_preset'=>true];
        $state = fn(array $theme, string $publication='draft')=>StoreLaunchProgress::fromSettings($this->settings(description:'Мой магазин',email:'owner@example.test',phone:'+79990000000',theme:$theme,publication:$publication),0);
        self::assertSame(2,$state($theme)->totalSteps());
        self::assertFalse($state($theme)->detailsReady);
        self::assertSame('appearance',$state($theme)->nextStep());
        $theme['launch_setup']['details_saved']=true;
        self::assertSame('appearance',$state($theme)->nextStep());
        $theme['launch_setup']+=['theme'=>'flowers','style'=>'botanical'];
        self::assertSame(1,$state($theme)->completedCount());
        self::assertSame('publication',$state($theme)->nextStep());
        self::assertTrue($state($theme,'published')->initialComplete());
        self::assertFalse($state($theme,'published')->catalogReady());
    }

    public function testAccountMetadataDoesNotAddAnotherLaunchStage(): void
    {
        $theme = ['launch_setup'=>['version'=>3,'account_saved'=>true],'starter_preset'=>true];
        $progress = StoreLaunchProgress::fromSettings($this->settings(theme:$theme),0);
        self::assertTrue($progress->detailsReady);
        self::assertSame(0,$progress->completedCount());
        self::assertSame(2,$progress->totalSteps());
        self::assertSame('appearance',$progress->nextStep());
        $theme['launch_setup']['account_saved']=false;
        self::assertFalse(StoreLaunchProgress::fromSettings($this->settings(description:'Old',email:'old@example.test',phone:'+79999999999',theme:$theme),0)->detailsReady);
    }
}
