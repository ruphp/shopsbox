<?php
declare(strict_types=1);
namespace App\Tests\Commerce;
use App\Commerce\Leads\{ContactWidgetSettings,LeadForms};
use App\Storefront\Application\Dto\StorefrontStoreView;
use App\Tenant\Application\Contracts\MerchantPagesRepository;
use Doctrine\DBAL\DriverManager;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ContactWidgetSettingsTest extends TestCase
{
    public function testWidgetIsOptInAndHasNoExternalIntegration(): void
    {
        $settings=ContactWidgetSettings::normalize([]);
        self::assertFalse($settings['enabled']);self::assertSame('popup',$settings['display']);
        self::assertSame('right',$settings['position']);self::assertArrayNotHasKey('bot_token',$settings);
        $settings=ContactWidgetSettings::normalize(['enabled'=>'1','show_phone'=>'0','show_email'=>'1','kind'=>'callback','position'=>'left']);
        self::assertTrue($settings['enabled']);self::assertFalse($settings['show_phone']);self::assertTrue($settings['show_email']);
        self::assertSame('callback',$settings['kind']);self::assertSame('left',$settings['position']);
    }
    #[DataProvider('invalidSettings')]
    public function testRejectsUntrustedWidgetSettings(array $input): void
    {
        $this->expectException(\DomainException::class);ContactWidgetSettings::normalize($input);
    }
    public static function invalidSettings(): iterable
    {
        yield [['enabled'=>'yes']];yield [['position'=>'top']];yield [['show_email'=>[]]];
        yield [['privacy_slug'=>'https://other.test']];yield [['consent_slug'=>'privacy']];
    }
    public function testWidgetMustBeEnabledInTheCurrentStore(): void
    {
        $forms=new LeadForms(DriverManager::getConnection(['driver'=>'pdo_sqlite','memory'=>true]),$this->createStub(MerchantPagesRepository::class));
        $store=new StorefrontStoreView('a','tenant-a','A','a','a.test',['storefront_tools'=>['feedback'=>['enabled'=>true,'title'=>'A contact']]]);
        self::assertSame('A contact',$forms->resolve($store,'widget:contact')['title']);
        $this->expectException(\DomainException::class);
        $forms->resolve(new StorefrontStoreView('b','tenant-b','B','b','b.test'),'widget:contact');
    }
}
