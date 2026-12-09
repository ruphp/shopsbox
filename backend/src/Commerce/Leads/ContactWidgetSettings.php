<?php
declare(strict_types=1);
namespace App\Commerce\Leads;

final class ContactWidgetSettings
{
    public static function normalize(array $input): array
    {
        foreach (['enabled'=>false,'show_phone'=>true,'show_email'=>true] as $key=>$default) {
            $value=$input[$key] ?? $default;
            if (!in_array($value,[true,false,'1','0',1,0],true)) throw new \DomainException('Проверьте настройки виджета связи.');
            $input[$key]=in_array($value,[true,'1',1],true);
        }
        $position=$input['position'] ?? 'right';
        if (!in_array($position,['left','right'],true)) throw new \DomainException('Выберите сторону виджета связи.');
        $definition=LeadFormDefinition::normalize(array_replace(['trigger_label'=>'Связаться с магазином'], $input,['display'=>'popup']));
        return array_merge($definition,['position'=>$position,'show_phone'=>$input['show_phone'],'show_email'=>$input['show_email']]);
    }
}
