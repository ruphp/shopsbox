<?php
declare(strict_types=1);
namespace App\Tests\Tenant\Application\Service;
use App\Tenant\Application\Service\StoreStylePresets;
use App\Tenant\Application\Service\StoreDesignTokens;
use App\Tenant\Application\Dto\StoreSettingsView;
use App\Tenant\Application\Dto\StoreLaunchProgress;
use PHPUnit\Framework\TestCase;

final class StoreStylePresetsTest extends TestCase
{
    public function testTenDistinctValidatedPresetsAndBannerAssets(): void
    {
        $all=StoreStylePresets::all();self::assertCount(10,$all);self::assertCount(10,array_unique(array_column($all,'primary_color')));
        foreach($all as $id=>$preset){self::assertSame($id,$preset['id']);self::assertSame($preset['design_tokens'],(new StoreDesignTokens())->normalize($preset['design_tokens']));$path=dirname(__DIR__,4).'/public'.$preset['banner_url'];self::assertFileExists($path);[$w,$h]=getimagesize($path);self::assertSame($w,$h*3);self::assertLessThan(250000,filesize($path));}
    }
    public function testAllAccentColorsHaveReadableWhiteButtons(): void
    {
        foreach(StoreStylePresets::all() as $preset){$c=sscanf($preset['primary_color'],'#%02x%02x%02x');$v=array_map(static function($x){$s=$x/255;return $s<=0.04045?$s/12.92:(($s+0.055)/1.055)**2.4;},$c);$l=.2126*$v[0]+.7152*$v[1]+.0722*$v[2];self::assertGreaterThanOrEqual(4.5,1.05/($l+.05),$preset['name']);}
    }
    public function testStarterAppearanceDoesNotCompleteTheAppearanceStep(): void
    {
        foreach(StoreStylePresets::all() as $id=>$preset){$theme=StoreStylePresets::initialTheme('Мой магазин',$id);self::assertTrue($theme['starter_preset']);self::assertSame($preset['banner_url'],$theme['hero_slides'][0]['image_url']);$settings=new StoreSettingsView('tenant','store','Name','name','name.shopsbox.ru','draft','RUB','UTC',null,null,null,themeSettings:$theme);self::assertFalse(StoreLaunchProgress::fromSettings($settings,0)->appearanceReady);}
    }
    public function testRandomStarterIsFromCatalogAndLongNameIsSafe(): void
    {
        $theme=StoreStylePresets::initialTheme(str_repeat('Я',180));self::assertArrayHasKey($theme['style_preset'],StoreStylePresets::all());self::assertSame(120,mb_strlen($theme['hero_title']));
    }
    public function testUnknownPresetIsRejected(): void
    {
        $this->expectException(\App\Tenant\Application\Exception\InvalidTenantInput::class);StoreStylePresets::initialTheme('Name','unknown');
    }
}
