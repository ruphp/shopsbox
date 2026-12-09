<?php
declare(strict_types=1);
namespace App\Commerce\Leads;

use App\Storefront\Application\Dto\StorefrontStoreView;
use Symfony\Component\HttpFoundation\RequestStack;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

final class LeadFormsExtension extends AbstractExtension
{
    public function __construct(private readonly LeadForms $forms,private readonly RequestStack $requests) {}
    public function getFunctions(): array { return [new TwigFunction('store_lead_form', $this->context(...)),new TwigFunction('store_contact_widget',$this->widget(...))]; }
    public function context(StorefrontStoreView $store,array $element,string $pageSlug='',bool $preview=false): array
    {
        $request=$this->requests->getCurrentRequest();
        $host=$request?->attributes->has('storefront_host_slug') ?? false;
        $definition=($element['type'] ?? '')==='quiz' ? QuizDefinition::normalize($element) : LeadFormDefinition::normalize($element);
        $documents=$preview ? null : $this->forms->documents($store,$definition,$host);
        $request?->attributes->set('store_lead_form_rendered',true);
        $reference=$this->forms->reference($element['id'],$pageSlug);
        return ['definition'=>$definition,'reference'=>$reference,'dialog_id'=>'lead-'.substr(hash('sha256',$store->id.':'.$reference),0,24),
            'documents'=>$documents,'document_hash'=>$documents===null ? '' : hash('sha256',json_encode($documents,JSON_THROW_ON_ERROR)),
            'quiz_hash'=>isset($definition['questions']) ? QuizDefinition::hash($definition) : '',
            'receipt'=>bin2hex(random_bytes(16)),'preview'=>$preview,'ready'=>$documents!==null && $definition['enabled']];
    }

    public function widget(StorefrontStoreView $store,bool $preview=false): ?array
    {
        $raw=$store->themeSettings['storefront_tools']['feedback'] ?? [];
        if (!is_array($raw)) return null;
        try { $settings=ContactWidgetSettings::normalize($raw); } catch (\DomainException) { return null; }
        if (!$settings['enabled']) return null;
        $lead=$this->context($store,array_merge($settings,['id'=>'contact-widget']),'',$preview);
        $lead['reference']='widget:contact';
        $lead['dialog_id']='lead-widget-contact';
        return ['lead'=>$lead,'settings'=>$settings];
    }
}
