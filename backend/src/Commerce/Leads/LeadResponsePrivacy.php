<?php
declare(strict_types=1);
namespace App\Commerce\Leads;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
#[AsEventListener]
final class LeadResponsePrivacy
{
    public function __invoke(ResponseEvent $event): void
    {
        if ($event->getRequest()->attributes->get('store_lead_form_rendered') || $event->getRequest()->attributes->get('store_dynamic_pricing')) {
            $event->getResponse()->headers->set('Cache-Control','private, no-store');
            $event->getResponse()->setVary('Cookie',false);
        }
    }
}
