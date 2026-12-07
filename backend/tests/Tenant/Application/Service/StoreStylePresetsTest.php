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
    public function testFourteenDistinctValidatedPresetsAndBannerAssets(): void
    {
        $all=StoreStylePresets::all();self::assertCount(14,$all);self::assertCount(14,array_unique(array_column($all,'primary_color')));self::assertCount(4,array_filter($all,static fn($preset)=>$preset['color_scheme']==='dark'));
        foreach($all as $id=>$preset){self::assertSame($id,$preset['id']);self::assertSame($preset['design_tokens'],(new StoreDesignTokens())->normalize($preset['design_tokens']));$path=dirname(__DIR__,4).'/public'.$preset['banner_url'];self::assertFileExists($path);[$w,$h]=getimagesize($path);self::assertSame($w,$h*3);self::assertLessThan(250000,filesize($path));}
    }
    public function testAllAccentColorsHaveReadableButtonText(): void
    {
        $luminance=static function(string $color):float{$c=sscanf($color,'#%02x%02x%02x');$v=array_map(static function($x){$s=$x/255;return $s<=0.04045?$s/12.92:(($s+0.055)/1.055)**2.4;},$c);return .2126*$v[0]+.7152*$v[1]+.0722*$v[2];};
        foreach(StoreStylePresets::all() as $preset){foreach([[$preset['primary_color'],$preset['button_text_color']],[$preset['design_tokens']['page_color'],$preset['design_tokens']['text_color']],[$preset['design_tokens']['surface_color'],$preset['design_tokens']['muted_color']]] as [$background,$text]){$a=$luminance($background);$b=$luminance($text);self::assertGreaterThanOrEqual(4.5,(max($a,$b)+.05)/(min($a,$b)+.05),$preset['name']);}}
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
