<?php
declare(strict_types=1);
namespace App\Commerce\Leads;

use App\Storefront\Application\Dto\StorefrontStoreView;
use App\Tenant\Application\Contracts\MerchantPagesRepository;
use App\Tenant\Domain\MerchantPageDraft;
use Doctrine\DBAL\Connection;

final readonly class LeadForms
{
    public function __construct(private Connection $db, private MerchantPagesRepository $pages) {}

    public function reference(string $elementId, string $pageSlug=''): string
    {
        return $pageSlug==='' ? 'theme:'.$elementId : 'page:'.$pageSlug.':'.$elementId;
    }

    public function resolve(StorefrontStoreView $store, string $ref): array
    {
        $parts=explode(':',$ref);
        if ($ref==='widget:contact') {
            $settings=$store->themeSettings['storefront_tools']['feedback'] ?? [];
            if (!is_array($settings)) throw new \DomainException('Виджет связи недоступен.');
            $definition=ContactWidgetSettings::normalize($settings);
            if (!$definition['enabled']) throw new \DomainException('Виджет связи недоступен.');
            return $definition;
        } elseif (count($parts)===2 && $parts[0]==='theme') {
            $document=$store->themeSettings['layout_document'] ?? [];
            $enabled=$store->themeSettings['sections'] ?? [];
            $document['sections']=array_values(array_filter($document['sections'] ?? [],static fn(array $section): bool=>in_array('layout:'.$section['id'],$enabled,true)));
            $id=$parts[1];
        } elseif (count($parts)===3 && $parts[0]==='page' && preg_match('/^[a-z][a-z0-9-]{0,63}$/D',$parts[1])) {
            $page=$this->pages->published($store->id,$parts[1]);
            if ($page===null) throw new \DomainException('Форма больше недоступна.');
            $document=$page['layout'] ?? [];
            $id=$parts[2];
        } else throw new \DomainException('Форма не найдена.');
        foreach ($document['sections'] ?? [] as $section) {
            if (($section['enabled'] ?? true)!==true) continue;
            foreach ($section['rows'] ?? [] as $row) foreach ($row['columns'] ?? [] as $column) foreach ($column['elements'] ?? [] as $element) {
                if (($element['id'] ?? '')===$id && in_array($element['type'] ?? '',['form','quiz'],true)) {
                    $definition=($element['type']==='quiz' ? QuizDefinition::normalize($element) : LeadFormDefinition::normalize($element));
                    if (!$definition['enabled']) break 3;
                    return $definition;
                }
            }
        }
        throw new \DomainException('Форма больше недоступна.');
    }

    public function documents(StorefrontStoreView $store, array $definition, bool $host): ?array
    {
        $documents=[];
        foreach (['privacy_slug','consent_slug'] as $key) {
            $slug=$definition[$key];
            if ($slug==='') return null;
            $page=$this->pages->published($store->id,$slug);
            if ($page===null || trim($page['body'] ?? '')==='') return null;
            $documents[$key]=['title'=>$page['title'],'body'=>$page['body'],'path'=>MerchantPageDraft::publicPath($slug,$store->slug,$host)];
        }
        return $documents;
    }

    public function snapshot(StorefrontStoreView $store, string $ref, bool $host): array
    {
        // Reload the published definition; browser fields never decide which form or documents are active.
        $row=$this->db->fetchAssociative("SELECT theme_settings FROM stores WHERE id=? AND status='active' AND publication_status='published'",[$store->id]);
        if (!$row) throw new \DomainException('Магазин недоступен.');
        $theme=is_string($row['theme_settings']) ? json_decode($row['theme_settings'],true,32,JSON_THROW_ON_ERROR) : $row['theme_settings'];
        $current=new StorefrontStoreView($store->id,$store->tenantId,$store->name,$store->slug,$store->domain,$theme ?? []);
        $definition=$this->resolve($current,$ref);
        $documents=$this->documents($current,$definition,$host);
        if ($documents===null) throw new \DomainException('Форма временно недоступна. Свяжитесь с магазином другим способом.');
        return ['definition'=>$definition,'documents'=>$documents];
    }
}
