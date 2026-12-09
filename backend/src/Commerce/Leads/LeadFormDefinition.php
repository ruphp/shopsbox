<?php
declare(strict_types=1);
namespace App\Commerce\Leads;

final class LeadFormDefinition
{
    public static function normalize(array $value): array
    {
        $kind = $value['kind'] ?? 'inquiry';
        if (!is_string($kind) || !in_array($kind, ['inquiry','question','callback'], true)) throw new \DomainException('Выберите тип формы.');
        $display=$value['display'] ?? 'inline';
        if (!is_string($display) || !in_array($display,['inline','popup'],true)) throw new \DomainException('Выберите размещение формы.');
        $result = ['kind'=>$kind,'display'=>$display];
        foreach (['title'=>120,'description'=>400,'submit_label'=>60,'trigger_label'=>60] as $key=>$max) {
            $text = $value[$key] ?? match($key) {'title'=>'Связаться с магазином','description'=>'','trigger_label'=>'Оставить заявку',default=>'Отправить'};
            if (!is_string($text) || mb_strlen($text)>$max || preg_match('/[\x00-\x08\x0b\x0c\x0e-\x1f]/', $text)) throw new \DomainException('Проверьте текст формы.');
            $result[$key] = trim($text);
        }
        if ($result['title']==='' || $result['submit_label']==='' || $result['trigger_label']==='') throw new \DomainException('Заполните заголовок и текст кнопки формы.');
        foreach (['privacy_slug','consent_slug'] as $key) {
            $slug = $value[$key] ?? ($key==='privacy_slug' ? 'privacy' : '');
            if (!is_string($slug) || ($slug!=='' && !preg_match('/^[a-z][a-z0-9-]{0,63}$/D',$slug))) throw new \DomainException('Укажите адрес страницы магазина латинскими буквами и дефисами.');
            $result[$key]=$slug;
        }
        if (!is_bool($value['enabled'] ?? true)) throw new \DomainException('Проверьте видимость формы.');
        if ($result['consent_slug']!=='' && $result['consent_slug']===$result['privacy_slug']) throw new \DomainException('Укажите отдельные страницы политики и согласия.');
        $result['enabled']=$value['enabled'] ?? true;
        return $result;
    }

    public static function submission(array $input, string $kind,bool $optionalMessage=false): array
    {
        $result=[];
        foreach (['customer_name'=>120,'contact'=>180,'message'=>3000,'preferred_time'=>120] as $key=>$limit) {
            $value=$input[$key] ?? '';
            if (!is_string($value) || mb_strlen($value)>$limit || preg_match('/[\x00-\x08\x0b\x0c\x0e-\x1f]/',$value)) throw new \DomainException('Проверьте длину и формат полей.');
            $result[$key]=trim($value);
        }
        $phone=preg_replace('/[^0-9]/','',$result['contact']);
        $isPhone=preg_match('/^[+0-9() .-]+$/D',$result['contact']) && strlen($phone)>=7 && strlen($phone)<=15;
        if (($kind==='callback' && !$isPhone) || (!$isPhone && !filter_var($result['contact'],FILTER_VALIDATE_EMAIL))) throw new \DomainException($kind==='callback' ? 'Укажите корректный телефон.' : 'Укажите телефон или email.');
        if (!$optionalMessage && $kind!=='callback' && $result['message']==='') throw new \DomainException('Напишите сообщение.');
        if ($kind!=='callback') $result['preferred_time']='';
        if (($input['consent'] ?? '')!=='1') throw new \DomainException('Подтвердите согласие на обработку данных обращения.');
        if (($input['website'] ?? '')!=='') throw new \DomainException('Не удалось отправить обращение.');
        return $result;
    }
}
