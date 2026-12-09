<?php
declare(strict_types=1);
namespace App\Commerce\Promotions;
use App\Sales\Domain\CouponDiscount;
use DateTimeImmutable;
use DateTimeZone;

final class CouponRule
{
    public static function code(mixed $code): string
    {
        if(!is_string($code)) throw new \DomainException('Проверьте промокод.');
        $code=strtoupper(trim($code));
        if(!preg_match('/^[A-Z0-9][A-Z0-9_-]{0,39}$/D',$code)) throw new \DomainException('Промокод: до 40 латинских букв, цифр, дефисов и подчёркиваний.');
        return $code;
    }
    public static function decimal(mixed $value): int
    {
        if(!is_string($value) || !preg_match('/^([0-9]{1,7})(?:[.,]([0-9]{1,2}))?$/D',trim($value),$matches)) throw new \DomainException('Укажите сумму или процент с точностью до двух знаков.');
        return (int)$matches[1]*100+(int)str_pad($matches[2] ?? '',2,'0');
    }
    public static function input(array $input,string $timezone): array
    {
        $kind=$input['kind'] ?? 'percent';
        if(!in_array($kind,['percent','fixed'],true)) throw new \DomainException('Выберите тип скидки.');
        $value=self::decimal($input['value'] ?? '');$minimum=self::decimal($input['minimum'] ?? '0');
        if($value<1 || ($kind==='percent' && $value>10000)) throw new \DomainException('Процент должен быть больше нуля и не больше 100. Сумма скидки должна быть положительной.');
        $enabled=$input['enabled'] ?? '0';
        if(!in_array($enabled,['0','1',false,true],true)) throw new \DomainException('Проверьте активность промокода.');
        $starts=self::date($input['starts_at'] ?? '',$timezone);$ends=self::date($input['ends_at'] ?? '',$timezone);
        if($starts!==null && $ends!==null && $ends<=$starts) throw new \DomainException('Окончание должно быть позже начала.');
        $maximum=$input['max_orders'] ?? '';
        if(!is_string($maximum) || ($maximum!=='' && (!preg_match('/^[1-9][0-9]{0,8}$/D',$maximum)))) throw new \DomainException('Лимит заказов - положительное целое число или пустое поле.');
        return ['code'=>self::code($input['code'] ?? ''),'kind'=>$kind,'value'=>$value,'minimum_minor'=>$minimum,'enabled'=>in_array($enabled,['1',true],true),'starts_at'=>$starts,'ends_at'=>$ends,'max_orders'=>$maximum===''?null:(int)$maximum];
    }
    private static function date(mixed $value,string $timezone): ?string
    {
        if($value==='') return null;
        if(!is_string($value)) throw new \DomainException('Проверьте дату акции.');
        $date=DateTimeImmutable::createFromFormat('!Y-m-d\TH:i',$value,new DateTimeZone($timezone));
        if(!$date || $date->format('Y-m-d\TH:i')!==$value) throw new \DomainException('Проверьте дату и время акции.');
        return $date->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');
    }
    public static function discount(array $rule,int $subtotal,string $currency,?DateTimeImmutable $now=null): CouponDiscount
    {
        self::available($rule,$currency,$now);
        if($subtotal<1 || $subtotal<(int)$rule['minimum_minor']) throw new \DomainException('Не достигнута минимальная сумма товаров для промокода.');
        if($subtotal>2147483647) throw new \DomainException('Сумма корзины превышает допустимый предел.');
        $amount=$rule['kind']==='percent' ? intdiv($subtotal*(int)$rule['value']+5000,10000) : min($subtotal,(int)$rule['value']);
        if($amount<1) throw new \DomainException('Сумма покупки слишком мала для этой скидки.');
        return new CouponDiscount($rule['id'],$rule['code'],$rule['revision'],$rule['kind'],(int)$rule['value'],min($subtotal,$amount),$subtotal,$currency,(int)$rule['minimum_minor'],$rule['starts_at'],$rule['ends_at'],$rule['max_orders']===null?null:(int)$rule['max_orders']);
    }
    public static function available(array $rule,string $currency,?DateTimeImmutable $now=null): void
    {
        $now=($now ?? new DateTimeImmutable('now',new DateTimeZone('UTC')))->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');
        if(!in_array($rule['enabled'],[true,1,'1','t'],true) || ($rule['starts_at']!==null && $rule['starts_at']>$now) || ($rule['ends_at']!==null && $rule['ends_at']<=$now)) throw new \DomainException('Промокод сейчас недействителен.');
        if($rule['max_orders']!==null && (int)$rule['used_count']>=(int)$rule['max_orders']) throw new \DomainException('Лимит заказов по промокоду исчерпан.');
        if($currency!=='RUB') throw new \DomainException('Этот промокод действует для заказов в рублях.');
    }
}
