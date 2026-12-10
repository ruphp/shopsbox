<?php
declare(strict_types=1);
namespace App\Commerce\Buyer;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;
final class BuyerTwig extends AbstractExtension
{
    public function __construct(private readonly BuyerAccounts $buyers,private readonly \App\Commerce\Inventory\InventoryService $inventory,private readonly ?\Symfony\Component\HttpFoundation\RequestStack $requests = null) {}
    public function getFunctions(): array { return [new TwigFunction('buyer_header', $this->header(...)),new TwigFunction('buyer_account_enabled',fn(string $store):bool=>(bool)$this->buyers->settings($store)['account_enabled']),new TwigFunction('stock_available',fn(string $store,string $product,?string $variant=null):?int=>$this->inventory->available($store,$product,$variant))]; }
    public function header(string $store, bool $preview = false, bool $demo = false): array
    {
        $enabled = $demo || (bool) $this->buyers->settings($store)['account_enabled'];
        $request = $this->requests?->getCurrentRequest();
        $buyer = $enabled && !$preview && $request?->hasSession() ? $this->buyers->current($request, $store) : null;
        return ['enabled'=>$enabled,'signedIn'=>$buyer !== null,'name'=>trim((string) ($buyer['name'] ?? '')) ?: 'Покупатель'];
    }
}
