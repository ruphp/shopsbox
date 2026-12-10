<?php

declare(strict_types=1);

namespace App\Tests\Tenant\Application\UseCase;

use App\FileStorage\Application\Contracts\StoreMediaLibraryRepository;
use App\FileStorage\Application\Dto\StoreMediaFileView;
use App\Tenant\Application\Contracts\EntityFlusher;
use App\Tenant\Application\Contracts\StoreRepository;
use App\Tenant\Application\Dto\StoreSettingsView;
use App\Tenant\Application\Dto\UpdateStoreAppearanceInput;
use App\Tenant\Application\Exception\InvalidTenantInput;
use App\Tenant\Application\UseCase\UpdateStoreAppearanceUseCase;
use PHPUnit\Framework\TestCase;

final class UpdateStoreAppearanceUseCaseTest extends TestCase
{
    public function testLegacyHomeCompositionDefaultsAndHeroFirstRemainUnchanged(): void
    {
        $repository = $this->createStub(StoreRepository::class);
        $repository->method('findSettingsByOwnerEmail')->willReturn($this->settings());
        $media = $this->createStub(StoreMediaLibraryRepository::class);
        $media->method('listByStore')->willReturn([]);
        $case = new UpdateStoreAppearanceUseCase($repository, $this->createStub(EntityFlusher::class), $media);

        foreach ([null, 'classic'] as $homeLayout) {
            $preview = $case->preview(new UpdateStoreAppearanceInput(
                'owner@example.test', 'classic', '#0077b6', 'Hero', '', ['content', 'hero', 'categories'], homeLayout: $homeLayout,
            ));
            self::assertSame('classic', $preview->theme['home_layout']);
            self::assertSame('slider', $preview->theme['hero_presentation']);
            self::assertSame(['hero', 'content', 'categories'], $preview->theme['sections']);
        }
    }

    public function testNewHomeCompositionsPreserveHeroPositionAndKeepItMandatory(): void
    {
        $repository = $this->createStub(StoreRepository::class);
        $repository->method('findSettingsByOwnerEmail')->willReturn($this->settings());
        $media = $this->createStub(StoreMediaLibraryRepository::class);
        $media->method('listByStore')->willReturn([]);
        $case = new UpdateStoreAppearanceUseCase($repository, $this->createStub(EntityFlusher::class), $media);

        foreach (['catalog', 'promotional', 'brand', 'collections', 'story'] as $homeLayout) {
            $preview = $case->preview(new UpdateStoreAppearanceInput(
                'owner@example.test', 'classic', '#0077b6', 'Hero', '', ['categories', 'hero', 'content', 'hero'],
                homeLayout: $homeLayout, heroPresentation: 'mosaic',
            ));
            self::assertSame($homeLayout, $preview->theme['home_layout']);
            self::assertSame('mosaic', $preview->theme['hero_presentation']);
            self::assertSame(['categories', 'hero', 'content'], $preview->theme['sections']);
            $missingHero = $case->preview(new UpdateStoreAppearanceInput(
                'owner@example.test', 'classic', '#0077b6', 'Hero', '', ['content'], homeLayout: $homeLayout,
            ));
            self::assertSame(['hero', 'content'], $missingHero->theme['sections']);
        }
    }

    public function testCachedHomeCompositionPayloadPreservesPublishedAndDraftValues(): void
    {
        foreach ([
            ['home_layout' => 'brand', 'hero_presentation' => 'mosaic'],
            ['home_layout' => 'catalog', 'hero_presentation' => 'slider', 'appearance_draft' => ['home_layout' => 'brand', 'hero_presentation' => 'mosaic']],
        ] as $theme) {
            $repository = $this->createStub(StoreRepository::class);
            $repository->method('findSettingsByOwnerEmail')->willReturn($this->settings($theme));
            $media = $this->createStub(StoreMediaLibraryRepository::class);
            $media->method('listByStore')->willReturn([]);
            $case = new UpdateStoreAppearanceUseCase($repository, $this->createStub(EntityFlusher::class), $media);
            $input = (new \App\Tenant\Presentation\Http\Form\UpdateStoreAppearanceForm())->fromRequest(
                new \Symfony\Component\HttpFoundation\Request([], [
                    'enabled_sections' => ['hero', 'content'], 'section_positions' => ['hero' => 2, 'content' => 1],
                ]), 'owner@example.test',
            );
            $preview = $case->preview($input);
            self::assertSame('brand', $preview->theme['home_layout']);
            self::assertSame('mosaic', $preview->theme['hero_presentation']);
            self::assertSame(['content', 'hero'], $preview->theme['sections']);

            $reset = $case->preview(new UpdateStoreAppearanceInput(
                'owner@example.test', 'classic', '#0077b6', 'Hero', '', ['content', 'hero'], homeLayout: 'classic', heroPresentation: 'slider',
            ));
            self::assertSame('classic', $reset->theme['home_layout']);
            self::assertSame('slider', $reset->theme['hero_presentation']);
            self::assertSame(['hero', 'content'], $reset->theme['sections']);
        }
    }

    public function testFreeCompositionCanHideTheBannerAndStartWithNoEnabledSections(): void
    {
        $case = $this->appearanceCase();
        foreach ([[], ['content'], ['content', 'hero']] as $sections) {
            $preview = $case->preview(new UpdateStoreAppearanceInput(
                'owner@example.test', 'classic', '#0077b6', 'Saved banner', 'Saved description', $sections,
                heroSlides: [['title'=>'Saved banner', 'text'=>'Saved description', 'button_label'=>'Browse', 'button_url'=>'/products', 'mobile_layout'=>'background', 'overlay'=>0]], homeLayout: 'free',
            ));
            self::assertSame('free', $preview->theme['home_layout']);
            self::assertSame($sections, $preview->theme['sections']);
            self::assertSame('Saved banner', $preview->theme['hero_title']);
            self::assertSame('Saved description', $preview->theme['hero_text']);
            self::assertSame('/products', $preview->theme['hero_slides'][0]['button_url']);
            self::assertSame('background', $preview->theme['hero_slides'][0]['mobile_layout']);
            self::assertSame(0, $preview->theme['hero_slides'][0]['overlay']);
        }
    }

    public function testFreeCompositionCountsH1OnlyInEnabledHomeSections(): void
    {
        $case = $this->appearanceCase();
        $document = $this->headingDocument([
            ['id'=>'section-one', 'levels'=>[1, 2]],
            ['id'=>'section-two', 'levels'=>[1]],
        ]);
        foreach ([[], ['layout:section-one'], ['layout:section-two'], ['hero']] as $sections) {
            $preview = $case->preview(new UpdateStoreAppearanceInput(
                'owner@example.test', 'classic', '#0077b6', 'Saved banner', '', $sections,
                layoutDocument: $document, homeLayout: 'free',
            ));
            self::assertSame($sections, $preview->theme['sections']);
            self::assertSame(1, $preview->theme['layout_document']['sections'][0]['rows'][0]['columns'][0]['elements'][0]['level']);
            self::assertSame(1, $preview->theme['layout_document']['sections'][1]['rows'][0]['columns'][0]['elements'][0]['level']);
        }
    }

    public function testOtherCompositionsStillRejectAnEmptySectionList(): void
    {
        $case = $this->appearanceCase();
        foreach ([null, 'classic', 'catalog', 'promotional', 'brand', 'collections', 'story'] as $homeLayout) {
            try {
                $case->preview(new UpdateStoreAppearanceInput(
                    'owner@example.test', 'classic', '#0077b6', 'Banner', '', [], homeLayout: $homeLayout,
                ));
                self::fail('Empty composition accepted without free opt-in');
            } catch (InvalidTenantInput $error) {
                self::assertSame('sections', $error->field);
            }
        }
    }

    public function testFreeCompositionRejectsMultipleVisibleH1BeforeAnyWrite(): void
    {
        $repository = $this->createMock(StoreRepository::class);
        $repository->method('findSettingsByOwnerEmail')->willReturn($this->settings());
        $repository->expects(self::never())->method('updateSettingsForOwnerEmail');
        $media = $this->createStub(StoreMediaLibraryRepository::class);
        $media->method('listByStore')->willReturn([]);
        $flusher = $this->createMock(EntityFlusher::class);
        $flusher->expects(self::never())->method('flush');
        $versions = $this->createMock(\App\Tenant\Application\Contracts\AppearanceRevisionRepository::class);
        $versions->expects(self::never())->method('save');
        $case = new UpdateStoreAppearanceUseCase($repository, $flusher, $media, $versions);
        foreach ([
            [['hero', 'layout:section-one'], [['id'=>'section-one', 'levels'=>[1]]]],
            [['layout:section-one'], [['id'=>'section-one', 'levels'=>[1, 1]]]],
            [['layout:section-one', 'layout:section-two'], [['id'=>'section-one', 'levels'=>[1]], ['id'=>'section-two', 'levels'=>[1]]]],
        ] as [$sections, $definitions]) {
            try {
                $case->execute(new UpdateStoreAppearanceInput(
                    'owner@example.test', 'classic', '#0077b6', 'Banner', '', $sections,
                    action: 'publish', layoutDocument: $this->headingDocument($definitions), appearanceVersion: 'expected-version', homeLayout: 'free',
                ));
                self::fail('Multiple visible home H1 accepted');
            } catch (InvalidTenantInput $error) {
                self::assertSame('layout_document', $error->field);
            }
        }
    }

    public function testNativeH1RequiresFreeLayoutAndCannotLeakToOtherSurfaces(): void
    {
        $case = $this->appearanceCase();
        foreach (['classic', 'catalog', 'promotional', 'brand', 'collections', 'story'] as $homeLayout) {
            try {
                $case->preview(new UpdateStoreAppearanceInput(
                    'owner@example.test', 'classic', '#0077b6', 'Banner', '', ['layout:section-one'],
                    layoutDocument: $this->headingDocument([['id'=>'section-one', 'levels'=>[1]]]), homeLayout: $homeLayout,
                ));
                self::fail('Native H1 accepted outside free composition');
            } catch (InvalidTenantInput $error) {
                self::assertSame('layout_document', $error->field);
            }
        }
        foreach (['catalog', 'product'] as $surface) {
            try {
                $case->preview(new UpdateStoreAppearanceInput(
                    'owner@example.test', 'classic', '#0077b6', 'Banner', '', ['layout:section-one'],
                    layoutDocument: $this->headingDocument([['id'=>'section-one', 'surface'=>$surface, 'levels'=>[1]]]), homeLayout: 'free',
                ));
                self::fail('Native H1 accepted on a non-home surface');
            } catch (InvalidTenantInput $error) {
                self::assertSame('layout_document', $error->field);
            }
        }
    }

    public function testCachedPayloadPreservesFreeCompositionAndItsHiddenBanner(): void
    {
        $document = $this->headingDocument([['id'=>'section-one', 'levels'=>[1]]]);
        foreach ([
            ['home_layout'=>'free', 'sections'=>['layout:section-one'], 'layout_document'=>$document],
            ['home_layout'=>'classic', 'appearance_draft'=>['home_layout'=>'free', 'sections'=>['layout:section-one'], 'layout_document'=>$document]],
        ] as $theme) {
            $case = $this->appearanceCase($theme);
            $input = (new \App\Tenant\Presentation\Http\Form\UpdateStoreAppearanceForm())->fromRequest(
                new \Symfony\Component\HttpFoundation\Request([], ['enabled_sections'=>['layout:section-one'], 'layout_document'=>json_encode($document, JSON_THROW_ON_ERROR)]),
                'owner@example.test',
            );
            $preview = $case->preview($input);
            self::assertSame('free', $preview->theme['home_layout']);
            self::assertSame(['layout:section-one'], $preview->theme['sections']);
            self::assertSame(1, $preview->theme['layout_document']['sections'][0]['rows'][0]['columns'][0]['elements'][0]['level']);
            try {
                $case->preview(new UpdateStoreAppearanceInput('owner@example.test', 'classic', '#0077b6', 'Banner', '', [], homeLayout: 'free'));
                self::fail('Cached payload silently discarded native sections');
            } catch (InvalidTenantInput $error) {
                self::assertSame('layout_document', $error->field);
            }
        }
    }

    public function testFreeCompositionUsesTheExistingVersionedSavePath(): void
    {
        $settings = $this->settings(['home_layout'=>'classic']);
        $repository = $this->createMock(StoreRepository::class);
        $repository->method('findSettingsByOwnerEmail')->willReturn($settings);
        $repository->expects(self::never())->method('updateSettingsForOwnerEmail');
        $media = $this->createStub(StoreMediaLibraryRepository::class);
        $media->method('listByStore')->willReturn([]);
        $flusher = $this->createMock(EntityFlusher::class);
        $flusher->expects(self::never())->method('flush');
        $versions = $this->createMock(\App\Tenant\Application\Contracts\AppearanceRevisionRepository::class);
        $versions->expects(self::once())->method('save')->with('store-id', 'tenant-id', 'expected-version', self::callback(static function (array $theme): bool {
            self::assertSame('free', $theme['home_layout']);
            self::assertSame(['layout:section-one'], $theme['sections']);
            self::assertSame('Saved banner', $theme['hero_title']);
            self::assertSame(1, $theme['layout_document']['sections'][0]['rows'][0]['columns'][0]['elements'][0]['level']);
            return true;
        }), 'publish');
        $case = new UpdateStoreAppearanceUseCase($repository, $flusher, $media, $versions);
        self::assertSame($settings, $case->execute(new UpdateStoreAppearanceInput(
            'owner@example.test', 'classic', '#0077b6', 'Saved banner', '', ['layout:section-one'], action: 'publish',
            layoutDocument: $this->headingDocument([['id'=>'section-one', 'levels'=>[1]]]), appearanceVersion: 'expected-version', homeLayout: 'free',
        )));
    }

    public function testForgedCompositionValuesAreRejectedBeforeSaving(): void
    {
        $repository = $this->createMock(StoreRepository::class);
        $repository->method('findSettingsByOwnerEmail')->willReturn($this->settings());
        $repository->expects(self::never())->method('updateSettingsForOwnerEmail');
        $media = $this->createStub(StoreMediaLibraryRepository::class);
        $media->method('listByStore')->willReturn([]);
        $case = new UpdateStoreAppearanceUseCase($repository, $this->createStub(EntityFlusher::class), $media);
        foreach (['home_layout', 'hero_presentation'] as $field) {
            foreach (['', 'arbitrary', '<script>', 'Free', 'free '] as $value) {
                $input = (new \App\Tenant\Presentation\Http\Form\UpdateStoreAppearanceForm())->fromRequest(
                    new \Symfony\Component\HttpFoundation\Request([], ['enabled_sections' => ['hero'], $field => $value]), 'owner@example.test',
                );
                try {
                    $case->execute($input);
                    self::fail('Forged composition accepted');
                } catch (InvalidTenantInput $error) {
                    self::assertSame($field, $error->field);
                }
            }
        }
    }

    public function testHomeCompositionUsesTheSamePreviewAndNativeSavePayload(): void
    {
        $settings = $this->settings();
        $repository = $this->createMock(StoreRepository::class);
        $repository->method('findSettingsByOwnerEmail')->willReturn($settings);
        $media = $this->createStub(StoreMediaLibraryRepository::class);
        $media->method('listByStore')->willReturn([]);
        $flusher = $this->createMock(EntityFlusher::class);
        $flusher->expects(self::once())->method('flush');
        $case = new UpdateStoreAppearanceUseCase($repository, $flusher, $media);
        $input = new UpdateStoreAppearanceInput(
            'owner@example.test', 'classic', '#0077b6', 'Hero', '', ['categories', 'hero', 'content'],
            homeLayout: 'collections', heroPresentation: 'mosaic',
        );
        $preview = $case->preview($input);
        $repository->expects(self::once())->method('updateSettingsForOwnerEmail')->willReturnCallback(
            static function (...$arguments) use ($preview, $settings): StoreSettingsView {
                self::assertSame($preview->theme, $arguments[14]);
                return $settings;
            },
        );
        self::assertSame($settings, $case->execute($input));
    }

    public function testTwoColumnProductBlockSurvivesAppearanceSave(): void
    {
        $repository=$this->createStub(StoreRepository::class);$repository->method('findSettingsByOwnerEmail')->willReturn($this->settings());
        $media=$this->createStub(StoreMediaLibraryRepository::class);$media->method('listByStore')->willReturn([]);
        $case=new UpdateStoreAppearanceUseCase($repository,$this->createStub(EntityFlusher::class),$media);
        $result=$case->preview(new UpdateStoreAppearanceInput('owner@example.test','classic','#0077b6','Hero','',['hero'],productBlocks:[['id'=>'featured','title'=>'Collection','source'=>'latest','columns'=>2]]));
        self::assertSame(2,$result->theme['product_blocks'][0]['columns']);
        self::assertSame(5,$result->theme['product_blocks'][0]['interval']);
        self::assertSame(1,$result->theme['product_blocks'][0]['mobile_columns']);
    }

    public function testCarouselMobileColumnsAreIndependentAndBounded(): void
    {
        $repository=$this->createStub(StoreRepository::class);$repository->method('findSettingsByOwnerEmail')->willReturn($this->settings());
        $media=$this->createStub(StoreMediaLibraryRepository::class);$media->method('listByStore')->willReturn([]);
        $case=new UpdateStoreAppearanceUseCase($repository,$this->createStub(EntityFlusher::class),$media);
        foreach([1,2,3,4,0,5] as $mobile){
            $result=$case->preview(new UpdateStoreAppearanceInput('owner@example.test','classic','#0077b6','Hero','',['hero'],productBlocks:[['id'=>'featured','title'=>'Collection','source'=>'latest','columns'=>3,'mobile_columns'=>$mobile,'layout'=>'carousel']]));
            self::assertSame(3,$result->theme['product_blocks'][0]['columns']);
            self::assertSame(in_array($mobile,[1,2,3,4],true)?$mobile:1,$result->theme['product_blocks'][0]['mobile_columns']);
        }
    }

    public function testMerchantAnalyticsPreservesCachedPayloadAndClearsExplicitly(): void
    {
        $repository=$this->createStub(StoreRepository::class);
        $repository->method('findSettingsByOwnerEmail')->willReturn($this->settings(['storefront_tools'=>['analytics'=>['counter'=>'123456','events'=>true]]]));
        $media=$this->createStub(StoreMediaLibraryRepository::class);$media->method('listByStore')->willReturn([]);
        $case=new UpdateStoreAppearanceUseCase($repository,$this->createStub(EntityFlusher::class),$media);
        $preview=fn(array $tools)=>$case->preview(new UpdateStoreAppearanceInput('owner@example.test','classic','#0077b6','Hero','',['hero'],storefrontTools:$tools))->theme['storefront_tools']['analytics'];
        self::assertSame(['counter'=>'123456','events'=>true],$preview(['icon_set'=>'cart']));
        self::assertSame(['counter'=>'','events'=>false],$preview(['analytics'=>['counter'=>'','events'=>'0']]));
        $this->expectException(InvalidTenantInput::class);$preview(['analytics'=>['counter'=>[]]]);
    }

    public function testMobileHeroMediaIsResolvedFromOwnLibraryAndCachedFieldsArePreserved(): void
    {
        $slide=['title'=>'Hero','image_id'=>'desktop','mobile_image_id'=>'mobile','mobile_layout'=>'below'];
        $repository=$this->createStub(StoreRepository::class);
        $repository->method('findSettingsByOwnerEmail')->willReturn($this->settings(['appearance_draft'=>['hero_slides'=>[$slide]]]));
        $media=$this->createStub(StoreMediaLibraryRepository::class);$media->method('listByStore')->willReturn([$this->image('desktop','/files/desktop.jpg'),$this->image('mobile','/files/mobile.jpg')]);
        $useCase=new UpdateStoreAppearanceUseCase($repository,$this->createStub(EntityFlusher::class),$media);
        $preview=fn(array $input)=>$useCase->preview(new UpdateStoreAppearanceInput('owner@example.test','classic','#0077b6','Hero','',['hero'],heroSlides:[$input]))->theme['hero_slides'][0];
        self::assertSame('/files/mobile.jpg',$preview($slide)['mobile_image_url']);
        $cached=$preview(['title'=>'Hero','image_id'=>'desktop']);self::assertSame('below',$cached['mobile_layout']);self::assertSame('mobile',$cached['mobile_image_id']);
        $clear=$preview(['title'=>'Hero','image_id'=>'desktop','mobile_image_id'=>'','mobile_layout'=>'background']);self::assertNull($clear['mobile_image_url']);self::assertSame('background',$clear['mobile_layout']);
        $changed=$preview(['title'=>'Changed','image_id'=>'desktop']);self::assertNull($changed['mobile_image_id'],'Do not carry an unrelated slide mobile image by index');
    }

    public function testMobileHeroRejectsForeignMediaAndMalformedFields(): void
    {
        $repository=$this->createStub(StoreRepository::class);$repository->method('findSettingsByOwnerEmail')->willReturn($this->settings());
        $media=$this->createStub(StoreMediaLibraryRepository::class);$media->method('listByStore')->willReturn([]);
        $useCase=new UpdateStoreAppearanceUseCase($repository,$this->createStub(EntityFlusher::class),$media);
        foreach([['title'=>'Hero','mobile_image_id'=>'foreign'],['title'=>'Hero','mobile_image_id'=>[]],['title'=>'Hero','mobile_layout'=>'unsafe'],'malformed'] as $slide){
            try{$useCase->preview(new UpdateStoreAppearanceInput('owner@example.test','classic','#0077b6','Hero','',['hero'],heroSlides:[$slide]));self::fail('Malformed hero accepted');}
            catch(InvalidTenantInput $error){self::assertSame('hero_slides',$error->field);}
        }
    }

    public function testCachedCatalogEditorPreservesSearchSettings(): void
    {
        $repository=$this->createStub(StoreRepository::class);$repository->method('findSettingsByOwnerEmail')->willReturn($this->settings(['commerce_templates'=>['catalog'=>['search_enabled'=>true,'filters_enabled'=>true,'sort_enabled'=>true]]]));
        $media=$this->createStub(StoreMediaLibraryRepository::class);$media->method('listByStore')->willReturn([]);
        $useCase=new UpdateStoreAppearanceUseCase($repository,$this->createStub(EntityFlusher::class),$media);
        $result=$useCase->preview(new UpdateStoreAppearanceInput('owner@example.test','classic','#0077b6','Hero','',['hero'],commerceTemplates:['catalog'=>['columns'=>3]]));
        self::assertTrue($result->theme['commerce_templates']['catalog']['search_enabled']);self::assertTrue($result->theme['commerce_templates']['catalog']['filters_enabled']);
    }
    public function testDeliveryProgressPreservesCachedPayloadAndSupportsExplicitDisable(): void
    {
        $repository=$this->createStub(StoreRepository::class);
        $repository->method('findSettingsByOwnerEmail')->willReturn($this->settings(['storefront_tools'=>['delivery_progress'=>true]]));
        $media=$this->createStub(StoreMediaLibraryRepository::class);$media->method('listByStore')->willReturn([]);
        $useCase=new UpdateStoreAppearanceUseCase($repository,$this->createStub(EntityFlusher::class),$media);
        $old=$useCase->preview(new UpdateStoreAppearanceInput('owner@example.test','classic','#0077b6','Hero','',['hero'],storefrontTools:['icon_set'=>'cart']));
        self::assertTrue($old->theme['storefront_tools']['delivery_progress']);
        $off=$useCase->preview(new UpdateStoreAppearanceInput('owner@example.test','classic','#0077b6','Hero','',['hero'],storefrontTools:['delivery_progress'=>'0']));
        self::assertFalse($off->theme['storefront_tools']['delivery_progress']);
        $this->expectException(InvalidTenantInput::class);
        $useCase->preview(new UpdateStoreAppearanceInput('owner@example.test','classic','#0077b6','Hero','',['hero'],storefrontTools:['delivery_progress'=>'yes']));
    }
    public function testCachedToolsPayloadPreservesWidgetAndExplicitDisableIsRespected(): void
    {
        $feedback=\App\Commerce\Leads\ContactWidgetSettings::normalize(['enabled'=>true,'consent_slug'=>'data-consent']);
        $repository=$this->createStub(StoreRepository::class);
        $repository->method('findSettingsByOwnerEmail')->willReturn($this->settings(['storefront_tools'=>['feedback'=>$feedback]]));
        $media=$this->createStub(StoreMediaLibraryRepository::class);$media->method('listByStore')->willReturn([]);
        $useCase=new UpdateStoreAppearanceUseCase($repository,$this->createStub(EntityFlusher::class),$media);
        $old=$useCase->preview(new UpdateStoreAppearanceInput('owner@example.test','classic','#0077b6','Hero','',['hero'],storefrontTools:['icon_set'=>'cart']));
        self::assertSame($feedback,$old->theme['storefront_tools']['feedback']);
        $off=$useCase->preview(new UpdateStoreAppearanceInput('owner@example.test','classic','#0077b6','Hero','',['hero'],storefrontTools:['feedback'=>array_replace($feedback,['enabled'=>'0'])]));
        self::assertFalse($off->theme['storefront_tools']['feedback']['enabled']);
    }
    public function testStorefrontToolsValidateOwnMediaAndFixedIcons(): void
    {
        $repository = $this->createMock(StoreRepository::class);
        $repository->method('findSettingsByOwnerEmail')->willReturn($this->settings());
        $repository->expects(self::never())->method('updateSettingsForOwnerEmail');
        $media = $this->createStub(StoreMediaLibraryRepository::class);
        $media->method('listByStore')->willReturn([$this->image('own-photo', '/files/own.jpg')]);
        $useCase = new UpdateStoreAppearanceUseCase($repository, $this->createStub(EntityFlusher::class), $media);
        $result = $useCase->preview(new UpdateStoreAppearanceInput('owner@example.test', 'classic', '#0077b6', 'Hero', '', ['hero'], storefrontTools: ['icon_set' => 'bag', 'placeholder_image_id' => 'own-photo']));
        self::assertSame(['icon_set' => 'bag', 'placeholder_image_id' => 'own-photo', 'placeholder_url' => '/files/own.jpg'], $result->theme['storefront_tools']);
        $reset = $useCase->preview(new UpdateStoreAppearanceInput('owner@example.test', 'classic', '#0077b6', 'Hero', '', ['hero'], storefrontTools: ['icon_set' => 'cart', 'placeholder_image_id' => '']));
        self::assertNull($reset->theme['storefront_tools']['placeholder_url']);
        $this->expectException(InvalidTenantInput::class);
        $useCase->preview(new UpdateStoreAppearanceInput('owner@example.test', 'classic', '#0077b6', 'Hero', '', ['hero'], storefrontTools: ['icon_set' => '<svg>']));
    }

    public function testStorefrontPlaceholderRejectsForeignMedia(): void
    {
        $repository = $this->createStub(StoreRepository::class);
        $repository->method('findSettingsByOwnerEmail')->willReturn($this->settings());
        $media = $this->createStub(StoreMediaLibraryRepository::class);
        $media->method('listByStore')->willReturn([]);
        $this->expectException(InvalidTenantInput::class);
        (new UpdateStoreAppearanceUseCase($repository, $this->createStub(EntityFlusher::class), $media))->preview(new UpdateStoreAppearanceInput('owner@example.test', 'classic', '#0077b6', 'Hero', '', ['hero'], storefrontTools: ['placeholder_image_id' => 'foreign']));
    }
    public function testVersionedSaveWritesOnlyAppearanceThroughRevisionRepository(): void
    {
        $settings = $this->settings();
        $repository = $this->createMock(StoreRepository::class);
        $repository->method('findSettingsByOwnerEmail')->willReturn($settings);
        $repository->expects(self::never())->method('updateSettingsForOwnerEmail');
        $flusher = $this->createMock(EntityFlusher::class);
        $flusher->expects(self::never())->method('flush');
        $media = $this->createStub(StoreMediaLibraryRepository::class);
        $media->method('listByStore')->willReturn([]);
        $versions = $this->createMock(\App\Tenant\Application\Contracts\AppearanceRevisionRepository::class);
        $versions->expects(self::once())->method('save')->with($settings->storeId, $settings->tenantId, 'expected-version', self::callback(static fn (array $theme): bool => $theme['hero_title'] === 'Versioned' && !isset($theme['appearance_draft'])), 'draft');
        $result = (new UpdateStoreAppearanceUseCase($repository, $flusher, $media, $versions))->execute(new UpdateStoreAppearanceInput('owner@example.test', 'classic', '#0077b6', 'Versioned', '', ['hero'], action: 'draft', appearanceVersion: 'expected-version'));
        self::assertSame($settings, $result);
    }

    public function testVersionIsRequiredForProductionWriterButNotReadOnlyPreview(): void
    {
        $repository = $this->createMock(StoreRepository::class);
        $repository->method('findSettingsByOwnerEmail')->willReturn($this->settings());
        $repository->expects(self::never())->method('updateSettingsForOwnerEmail');
        $media = $this->createStub(StoreMediaLibraryRepository::class);
        $media->method('listByStore')->willReturn([]);
        $versions = $this->createMock(\App\Tenant\Application\Contracts\AppearanceRevisionRepository::class);
        $versions->expects(self::never())->method('save');
        $useCase = new UpdateStoreAppearanceUseCase($repository, $this->createStub(EntityFlusher::class), $media, $versions);
        $input = new UpdateStoreAppearanceInput('owner@example.test', 'classic', '#0077b6', 'Preview', '', ['hero']);
        self::assertSame('Preview', $useCase->preview($input)->theme['hero_title']);
        $this->expectException(InvalidTenantInput::class);
        $useCase->execute($input);
    }

    public function testLayoutPreviewUsesOwnMediaAndNeverWrites(): void
    {
        $repository = $this->createMock(StoreRepository::class);
        $repository->method('findSettingsByOwnerEmail')->willReturn($this->settings());
        $repository->expects(self::never())->method('updateSettingsForOwnerEmail');
        $flusher = $this->createMock(EntityFlusher::class);
        $flusher->expects(self::never())->method('flush');
        $media = $this->createStub(StoreMediaLibraryRepository::class);
        $media->method('listByStore')->willReturn([]);
        $document = ['version' => 1, 'sections' => [['id' => 'section-one', 'rows' => [['id' => 'row-one', 'columns' => [['id' => 'column-one', 'span' => 12, 'elements' => [['id' => 'element-one', 'type' => 'heading', 'text' => 'Unsaved layout']]]]]]]]];
        $preview = (new UpdateStoreAppearanceUseCase($repository, $flusher, $media))->preview(new UpdateStoreAppearanceInput(
            'owner@example.test', 'classic', '#0077b6', 'Hero', '', ['hero', 'layout:section-one'], layoutDocument: $document,
        ));
        self::assertContains('layout:section-one', $preview->theme['sections']);
        self::assertSame('Unsaved layout', $preview->theme['layout_document']['sections'][0]['rows'][0]['columns'][0]['elements'][0]['text']);
    }

    public function testStaleClientCannotSilentlyDiscardExistingLayout(): void
    {
        $repository = $this->createMock(StoreRepository::class);
        $repository->method('findSettingsByOwnerEmail')->willReturn($this->settings(['layout_document' => ['version' => 1, 'sections' => [['id' => 'existing']]]]));
        $repository->expects(self::never())->method('updateSettingsForOwnerEmail');
        $flusher = $this->createMock(EntityFlusher::class);
        $flusher->expects(self::never())->method('flush');
        $media = $this->createStub(StoreMediaLibraryRepository::class);
        $media->method('listByStore')->willReturn([]);
        $this->expectException(InvalidTenantInput::class);
        (new UpdateStoreAppearanceUseCase($repository, $flusher, $media))->preview(new UpdateStoreAppearanceInput('owner@example.test', 'classic', '#0077b6', 'Hero', '', ['hero']));
    }

    public function testPreviewUsesPublicationValidationWithoutWritingAnything(): void
    {
        $published = ['hero_title' => 'Published', 'appearance_draft' => ['hero_title' => 'Saved draft']];
        $current = $this->settings($published);
        $repository = $this->createMock(StoreRepository::class);
        $repository->method('findSettingsByOwnerEmail')->willReturn($current);
        $repository->expects(self::never())->method('updateSettingsForOwnerEmail');
        $flusher = $this->createMock(EntityFlusher::class);
        $flusher->expects(self::never())->method('flush');
        $media = $this->createStub(StoreMediaLibraryRepository::class);
        $media->method('listByStore')->willReturn([]);
        $preview = (new UpdateStoreAppearanceUseCase($repository, $flusher, $media))->preview(new UpdateStoreAppearanceInput(
            'owner@example.test', 'accent', '#16876b', 'Unsaved', '', ['hero'], action: 'publish',
        ));
        self::assertSame($current, $preview->settings);
        self::assertSame('Unsaved', $preview->theme['hero_title']);
        self::assertSame('accent', $preview->theme['template']);
        self::assertSame($published, $current->themeSettings);
        self::assertArrayNotHasKey('appearance_draft', $preview->theme);
    }

    public function testItUpdatesOnlyAppearanceAndKeepsStoreData(): void
    {
        $current = $this->settings();
        $repository = $this->createMock(StoreRepository::class);
        $repository->expects(self::once())
            ->method('findSettingsByOwnerEmail')
            ->with('owner@example.test')
            ->willReturn($current);
        $repository->expects(self::once())
            ->method('updateSettingsForOwnerEmail')
            ->with(
                'owner@example.test',
                'Магазин',
                'Описание',
                'shop@example.test',
                '+79990000000',
                self::anything(),
                self::anything(),
                self::anything(),
                self::anything(),
                self::anything(),
                self::anything(),
                self::anything(),
                'RUB',
                'Asia/Yekaterinburg',
                self::callback(static fn (array $theme): bool => $theme === [
                    'configured' => true,
                    'template' => 'accent',
                    'home_layout' => 'classic',
                    'hero_presentation' => 'slider',
                    'primary_color' => '#16876b',
                    'accent' => 'green',
                    'font_family' => 'serif',
                    'content_width' => 'wide',
                    'page_background' => 'cool',
                    'corner_style' => 'rounded',
                    'section_spacing' => 'spacious',
                    'card_style' => 'shadow',
                    'hero_title' => 'Новая коллекция',
                    'hero_text' => 'Доставка по России',
                    'hero_eyebrow' => 'Осень 2026',
                    'hero_button_label' => 'Открыть каталог',
                    'hero_alignment' => 'center',
                    'hero_overlay' => 70,
                    'featured_title' => 'Выбор покупателей',
                    'featured_columns' => 5,
                    'featured_show_description' => false,
                    'seo_title' => 'Магазин новой коллекции',
                    'seo_description' => 'Новая коллекция с доставкой по России.',
                    'hero_slides' => [
                        [
                            'eyebrow' => 'Осень 2026',
                            'title' => 'Новая коллекция',
                            'text' => 'Доставка по России',
                            'button_label' => 'Открыть каталог',
                            'button_url' => '/products',
                            'secondary_label' => '',
                            'secondary_url' => '',
                            'alignment' => 'center',
                            'vertical_alignment' => 'bottom',
                            'content_width' => 'narrow',
                            'image_position' => 'right',
                            'height' => 'tall',
                            'text_tone' => 'light',
                            'button_style' => 'outline',
                            'content_order' => 'buttons-first',
                            'overlay' => 70,
                            'image_id' => 'hero-id',
                            'image_url' => '/media/hero.jpg',
                            'mobile_image_id' => null,
                            'mobile_image_url' => null,
                            'mobile_layout' => 'background',
                        ],
                        [
                            'eyebrow' => '',
                            'title' => 'Второй слайд',
                            'text' => '',
                            'button_label' => '',
                            'button_url' => '',
                            'secondary_label' => 'Подробнее',
                            'secondary_url' => 'https://example.test/info',
                            'alignment' => 'right',
                            'vertical_alignment' => 'center',
                            'content_width' => 'medium',
                            'image_position' => 'center',
                            'height' => 'regular',
                            'text_tone' => 'auto',
                            'button_style' => 'accent',
                            'content_order' => 'text-first',
                            'overlay' => 40,
                            'image_id' => null,
                            'image_url' => null,
                            'mobile_image_id' => null,
                            'mobile_image_url' => null,
                            'mobile_layout' => 'background',
                        ],
                    ],
                    'hero_autoplay' => false,
                    'hero_interval' => 7,
                    'featured_layout' => 'carousel',
                    'featured_limit' => 10,
                    'featured_source' => 'category',
                    'featured_category_slug' => 'new-items',
                    'featured_product_ids' => [],
                    'featured_autoplay' => true,
                    'featured_interval' => 5,
                    'product_blocks' => [[
                        'id' => 'featured',
                        'title' => 'Выбор покупателей',
                        'columns' => 5,
                        'mobile_columns' => 1,
                        'show_description' => false,
                        'layout' => 'carousel',
                        'limit' => 10,
                        'source' => 'category',
                        'category_slug' => 'new-items',
                        'product_ids' => [],
                        'autoplay' => true,
                        'interval' => 5,
                    ]],
                    'category_images' => [
                        'new-items' => ['image_id' => 'category-id', 'image_url' => '/media/category.jpg'],
                    ],
                    'benefits_title' => 'Почему мы',
                    'benefits' => [[
                        'title' => 'Быстро',
                        'text' => 'Отправим заказ завтра.',
                        'icon' => 'quality',
                        'media_source' => 'system-benefit:quality',
                        'image_id' => null,
                        'image_url' => '/assets/system-media/benefits/quality.svg',
                        'color' => '#ff3344',
                    ]],
                    'content_title' => 'Наша мастерская',
                    'content_text' => 'Делаем товары сами.',
                    'content_image_id' => 'content-id',
                    'content_image_url' => '/media/content.jpg',
                    'content_image_position' => 'right',
                    'content_button_label' => 'Подробнее',
                    'content_button_url' => '/about',
                    'reviews_title' => 'Нас рекомендуют',
                    'reviews' => [[
                        'author' => 'Анна',
                        'text' => 'Всё понравилось.',
                        'rating' => 5,
                        'avatar' => 'person-4',
                        'media_source' => 'system-review:person-4',
                        'avatar_image_id' => null,
                        'avatar_url' => '/assets/system-media/people/person-4.jpg',
                        'avatar_shape' => 'rounded',
                    ]],
                    'faq_title' => 'Вопросы о заказе',
                    'faqs' => [['question' => 'Есть доставка?', 'answer' => 'Да, по России.']],
                    'sections' => ['hero', 'contacts', 'product:featured'],
                    'logo_image_id' => 'logo-id',
                    'logo_image_url' => '/media/logo.jpg',
                    'show_store_name_with_logo' => true,
                    'hero_image_id' => 'hero-id',
                    'hero_image_url' => '/media/hero.jpg',
                    'color_scheme' => 'light',
                    'button_text_color' => '#ffffff',
                ]),
            )
            ->willReturn($current);

        $flusher = $this->createMock(EntityFlusher::class);
        $flusher->expects(self::once())->method('flush');
        $media = $this->createStub(StoreMediaLibraryRepository::class);
        $media->method('listByStore')->willReturn([
            $this->image('logo-id', '/media/logo.jpg'),
            $this->image('hero-id', '/media/hero.jpg'),
            $this->image('category-id', '/media/category.jpg'),
            $this->image('content-id', '/media/content.jpg'),
        ]);

        $result = (new UpdateStoreAppearanceUseCase($repository, $flusher, $media))->execute(
            new UpdateStoreAppearanceInput(
                ' OWNER@EXAMPLE.TEST ',
                'accent',
                '#16876B',
                ' Новая коллекция ',
                ' Доставка по России ',
                ['hero', 'contacts', 'featured', 'hero', 'unknown'],
                'logo-id',
                'hero-id',
                true,
                ' Осень 2026 ',
                ' Открыть каталог ',
                'center',
                70,
                ' Выбор покупателей ',
                5,
                false,
                ' Магазин новой коллекции ',
                ' Новая коллекция с доставкой по России. ',
                [
                    [
                        'eyebrow' => ' Осень 2026 ',
                        'title' => ' Новая коллекция ',
                        'text' => ' Доставка по России ',
                        'button_label' => ' Открыть каталог ',
                        'button_url' => ' /products ',
                        'image_id' => 'hero-id',
                        'alignment' => 'center',
                        'vertical_alignment' => 'bottom',
                        'content_width' => 'narrow',
                        'image_position' => 'right',
                        'height' => 'tall',
                        'text_tone' => 'light',
                        'button_style' => 'outline',
                        'content_order' => 'buttons-first',
                        'overlay' => 70,
                    ],
                    [
                        'title' => ' Второй слайд ',
                        'secondary_label' => ' Подробнее ',
                        'secondary_url' => ' https://example.test/info ',
                        'alignment' => 'right',
                        'overlay' => 40,
                    ],
                ],
                false,
                7,
                'carousel',
                10,
                'category',
                ' new-items ',
                [],
                ['new-items' => 'category-id'],
                ' Почему мы ',
                [['title' => ' Быстро ', 'text' => ' Отправим заказ завтра. ', 'media' => 'system-benefit:quality', 'color' => '#FF3344']],
                ' Наша мастерская ',
                ' Делаем товары сами. ',
                'content-id',
                'right',
                ' Подробнее ',
                ' /about ',
                ' Нас рекомендуют ',
                [['author' => ' Анна ', 'text' => ' Всё понравилось. ', 'rating' => 5, 'media' => 'system-review:person-4', 'avatar_shape' => 'rounded']],
                ' Вопросы о заказе ',
                [['question' => ' Есть доставка? ', 'answer' => ' Да, по России. ']],
                fontFamily: 'serif',
                contentWidth: 'wide',
                pageBackground: 'cool',
                cornerStyle: 'rounded',
                sectionSpacing: 'spacious',
                cardStyle: 'shadow',
            ),
        );

        self::assertSame($current, $result);
    }

    public function testItRejectsUnknownTemplate(): void
    {
        $repository = $this->createStub(StoreRepository::class);
        $repository->method('findSettingsByOwnerEmail')->willReturn($this->settings());
        $flusher = $this->createStub(EntityFlusher::class);
        $media = $this->createStub(StoreMediaLibraryRepository::class);

        $this->expectException(InvalidTenantInput::class);

        (new UpdateStoreAppearanceUseCase($repository, $flusher, $media))->execute(
            new UpdateStoreAppearanceInput('owner@example.test', 'unknown', '#0077b6', '', '', ['hero']),
        );
    }

    public function testItKeepsPublishedAppearanceWhenSavingDraft(): void
    {
        $publishedTheme = [
            'configured' => true,
            'template' => 'classic',
            'primary_color' => '#0077b6',
            'hero_title' => 'Опубликованный заголовок',
        ];
        $current = $this->settings($publishedTheme);
        $repository = $this->createMock(StoreRepository::class);
        $repository->method('findSettingsByOwnerEmail')->willReturn($current);
        $repository->expects(self::once())
            ->method('updateSettingsForOwnerEmail')
            ->willReturnCallback(function (...$arguments) use ($publishedTheme, $current): StoreSettingsView {
                $savedTheme = $arguments[14];
                self::assertSame($publishedTheme, array_diff_key($savedTheme, ['appearance_draft' => true]));
                self::assertSame('accent', $savedTheme['appearance_draft']['template']);
                self::assertSame('Черновик', $savedTheme['appearance_draft']['hero_title']);

                return $current;
            });
        $flusher = $this->createMock(EntityFlusher::class);
        $flusher->expects(self::once())->method('flush');
        $media = $this->createStub(StoreMediaLibraryRepository::class);
        $media->method('listByStore')->willReturn([]);

        (new UpdateStoreAppearanceUseCase($repository, $flusher, $media))->execute(
            new UpdateStoreAppearanceInput(
                ownerEmail: 'owner@example.test',
                template: 'accent',
                primaryColor: '#ff5a3c',
                heroTitle: 'Черновик',
                heroText: '',
                sections: ['hero'],
                action: 'draft',
            ),
        );
    }

    public function testItRejectsImageFromAnotherStore(): void
    {
        $repository = $this->createStub(StoreRepository::class);
        $repository->method('findSettingsByOwnerEmail')->willReturn($this->settings());
        $flusher = $this->createStub(EntityFlusher::class);
        $media = $this->createStub(StoreMediaLibraryRepository::class);
        $media->method('listByStore')->willReturn([$this->image('available-id', '/media/available.jpg')]);

        $this->expectException(InvalidTenantInput::class);

        (new UpdateStoreAppearanceUseCase($repository, $flusher, $media))->execute(
            new UpdateStoreAppearanceInput(
                'owner@example.test',
                'classic',
                '#0077b6',
                '',
                '',
                ['hero'],
                'foreign-id',
            ),
        );
    }

    /** @param array<string, mixed> $themeSettings */
    private function settings(array $themeSettings = []): StoreSettingsView
    {
        return new StoreSettingsView(
            tenantId: 'tenant-id',
            storeId: 'store-id',
            name: 'Магазин',
            slug: 'shop',
            domain: 'shop.test',
            status: 'active',
            defaultCurrency: 'RUB',
            timezone: 'Asia/Yekaterinburg',
            publicDescription: 'Описание',
            contactEmail: 'shop@example.test',
            contactPhone: '+79990000000',
            themeSettings: $themeSettings,
        );
    }

    private function image(string $id, string $url): StoreMediaFileView
    {
        return new StoreMediaFileView(
            id: $id,
            key: 'media/'.$id.'.jpg',
            publicUrl: $url,
            mimeType: 'image/jpeg',
            mediaType: 'image',
            size: 1024,
            usage: 'Товар',
            createdAt: '2026-10-12 12:00',
        );
    }

    public function testCachedChromeFormPreservesNewHeaderPresentationChoices(): void
    {
        $profile=['mobile_layout'=>'centered','tool_style'=>'plain','mobile_show_contacts'=>false,'brand_layout'=>'stacked'];
        $preview=$this->appearanceCase(['chrome'=>['header'=>$profile]])->preview(new UpdateStoreAppearanceInput(
            'owner@example.test','classic','#0077b6','Banner','',['hero'],chrome:['header'=>['brand_text'=>'Changed']],
        ));
        foreach($profile as $key=>$value)self::assertSame($value,$preview->theme['chrome']['header'][$key]);
        self::assertSame('Changed',$preview->theme['chrome']['header']['brand_text']);
    }

    private function appearanceCase(array $theme = []): UpdateStoreAppearanceUseCase
    {
        $repository = $this->createStub(StoreRepository::class);
        $repository->method('findSettingsByOwnerEmail')->willReturn($this->settings($theme));
        $media = $this->createStub(StoreMediaLibraryRepository::class);
        $media->method('listByStore')->willReturn([]);
        return new UpdateStoreAppearanceUseCase($repository, $this->createStub(EntityFlusher::class), $media);
    }

    private function headingDocument(array $definitions): array
    {
        $sections = [];
        foreach ($definitions as $definition) {
            $id = $definition['id'];
            $elements = [];
            foreach ($definition['levels'] as $index => $level) $elements[] = ['id'=>'heading-'.$id.'-'.$index, 'type'=>'heading', 'level'=>$level, 'text'=>'Native heading'];
            $sections[] = ['id'=>$id, 'surface'=>$definition['surface'] ?? 'home', 'rows'=>[['id'=>'row-'.$id, 'columns'=>[['id'=>'column-'.$id, 'span'=>12, 'elements'=>$elements]]]]];
        }
        return ['version'=>1, 'sections'=>$sections];
    }
}
