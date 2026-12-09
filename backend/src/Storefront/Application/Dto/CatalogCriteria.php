<?php
declare(strict_types=1);
namespace App\Storefront\Application\Dto;

final readonly class CatalogCriteria
{
    public const SORTS=['newest'=>'Сначала новые','price_asc'=>'Сначала дешевле','price_desc'=>'Сначала дороже','name'=>'По названию'];
    public function __construct(public string $search='',public ?int $minimum=null,public ?int $maximum=null,public bool $available=false,public string $sort='newest')
    {
        if(!mb_check_encoding($search,'UTF-8') || mb_strlen($search)>100 || preg_match('/[\x00-\x1f\x7f]/',$search) || !isset(self::SORTS[$sort]) || ($minimum!==null && ($minimum<0 || $minimum>999999999999)) || ($maximum!==null && ($maximum<0 || $maximum>999999999999)) || ($minimum!==null && $maximum!==null && $minimum>$maximum)) throw new \InvalidArgumentException('Проверьте запрос и диапазон цены.');
    }
    public static function fromArray(array $input): self
    {
        $q=$input['q'] ?? '';$sort=$input['sort'] ?? 'newest';$available=$input['available'] ?? '0';
        if(!is_string($q) || !mb_check_encoding($q,'UTF-8') || mb_strlen($q)>100 || preg_match('/[\x00-\x1f\x7f]/',$q) || !is_string($sort) || !in_array($available,['0','1'],true)) throw new \InvalidArgumentException('Некорректные параметры каталога.');
        return new self(trim($q),self::price($input['min'] ?? ''),self::price($input['max'] ?? ''),$available==='1',$sort);
    }
    private static function price(mixed $value): ?int
    {
        if($value==='')return null;
        if(!is_string($value) || !preg_match('/^([0-9]{1,10})(?:[.,]([0-9]{1,2}))?$/D',$value,$m))throw new \InvalidArgumentException('Проверьте диапазон цены.');
        return (int)$m[1]*100+(int)str_pad($m[2] ?? '',2,'0');
    }
    public function allowed(array $settings): self
    {
        return new self(($settings['search_enabled'] ?? false)===true ? $this->search : '',($settings['filters_enabled'] ?? false)===true ? $this->minimum : null,($settings['filters_enabled'] ?? false)===true ? $this->maximum : null,($settings['filters_enabled'] ?? false)===true && $this->available,($settings['sort_enabled'] ?? false)===true ? $this->sort : 'newest');
    }
    public function minimumInput(): string {return self::decimal($this->minimum);}
    public function maximumInput(): string {return self::decimal($this->maximum);}
    private static function decimal(?int $minor): string {return $minor===null ? '' : intdiv($minor,100).'.'.str_pad((string)($minor%100),2,'0',STR_PAD_LEFT);}
    public function parameters(): array
    {
        $result=[];if($this->search!=='')$result['q']=$this->search;if($this->minimum!==null)$result['min']=$this->minimumInput();if($this->maximum!==null)$result['max']=$this->maximumInput();if($this->available)$result['available']='1';if($this->sort!=='newest')$result['sort']=$this->sort;return $result;
    }
    public function queryString(int $page=1): string {$params=$this->parameters();if($page>1)$params['page']=$page;return $params ? '?'.http_build_query($params,'','&',PHP_QUERY_RFC3986) : '';}
    public function isDefault(): bool {return $this->parameters()===[];}
    public function filtersActive(): bool {return $this->search!=='' || $this->minimum!==null || $this->maximum!==null || $this->available;}
}
