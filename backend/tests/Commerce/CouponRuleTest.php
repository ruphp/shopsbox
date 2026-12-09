<?php
declare(strict_types=1);
namespace App\Tests\Commerce;
use App\Commerce\Promotions\CouponRule;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
final class CouponRuleTest extends TestCase
{
    private function rule(array $changes=[]): array {return array_replace(['id'=>'coupon','code'=>'DEMO10','revision'=>'revision','kind'=>'percent','value'=>1000,'minimum_minor'=>0,'enabled'=>true,'starts_at'=>null,'ends_at'=>null,'max_orders'=>null,'used_count'=>0],$changes);}
    public function testIntegerRoundingAndFixedDiscountCap(): void
    {
        self::assertSame(101,CouponRule::discount($this->rule(),1005,'RUB')->amountMinor);
        self::assertSame(100,CouponRule::discount($this->rule(),1004,'RUB')->amountMinor);
        self::assertSame(1005,CouponRule::discount($this->rule(['kind'=>'fixed','value'=>5000]),1005,'RUB')->amountMinor);
        self::assertSame(2147483647,CouponRule::discount($this->rule(['value'=>10000]),2147483647,'RUB')->amountMinor);
    }
    public function testNormalizationAndTimezoneHaveNoFloatConversion(): void
    {
        $rule=CouponRule::input(['code'=>' demo10 ','kind'=>'percent','value'=>'12,34','minimum'=>'1000.01','enabled'=>'1','starts_at'=>'2026-12-10T12:30','ends_at'=>'2026-12-10T13:30','max_orders'=>'5'],'Asia/Yekaterinburg');
        self::assertSame('DEMO10',$rule['code']);self::assertSame(1234,$rule['value']);self::assertSame(100001,$rule['minimum_minor']);
        self::assertSame('2026-12-10 07:30:00',$rule['starts_at']);self::assertTrue($rule['enabled']);self::assertSame(5,$rule['max_orders']);
    }
    #[DataProvider('invalidInputs')]
    public function testInvalidRules(array $input): void
    {
        $this->expectException(\DomainException::class);CouponRule::input(array_replace(['code'=>'SALE','kind'=>'percent','value'=>'10'],$input),'UTC');
    }
    public static function invalidInputs(): iterable
    {
        foreach([['code'=>'скидка'],['code'=>'a b'],['code'=>str_repeat('x',41)],['value'=>'1e3'],['value'=>'100.01'],['value'=>'0'],['value'=>'1.001'],['minimum'=>'-1'],['kind'=>'free-shipping'],['enabled'=>'yes'],['max_orders'=>'0'],['max_orders'=>'-1'],['starts_at'=>'2026-02-30T00:00'],['starts_at'=>'2026-12-10T00:00','ends_at'=>'2026-12-09T23:59']] as $case) yield [$case];
    }
    #[DataProvider('unavailableRules')]
    public function testAvailabilityIsServerSide(array $changes,int $subtotal,string $currency): void
    {
        $this->expectException(\DomainException::class);CouponRule::discount($this->rule($changes),$subtotal,$currency,new \DateTimeImmutable('2026-12-08 12:00:00 UTC'));
    }
    public static function unavailableRules(): iterable
    {
        yield [['enabled'=>false],10000,'RUB'];yield [['starts_at'=>'2026-12-08 12:00:01'],10000,'RUB'];
        yield [['ends_at'=>'2026-12-08 12:00:00'],10000,'RUB'];yield [['max_orders'=>1,'used_count'=>1],10000,'RUB'];
        yield [['minimum_minor'=>10001],10000,'RUB'];yield [[],10000,'USD'];yield [[],0,'RUB'];yield [['value'=>1],1,'RUB'];
    }
    public function testSnapshotIsStableAndDoesNotIncludeUsageOrWallClock(): void
    {
        $a=CouponRule::discount($this->rule(),10000,'RUB');$b=CouponRule::discount($this->rule(['used_count'=>5]),10000,'RUB');
        self::assertSame($a->snapshot(),$b->snapshot());self::assertSame(1000,$a->snapshot()['amountMinor']);
    }
}
