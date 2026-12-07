<?php
declare(strict_types=1);
namespace App\Commerce\Http;
use App\Commerce\Buyer\BuyerAccounts;
use App\Commerce\OwnerContext;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\Routing\Attribute\Route;
use Twig\Environment;
final readonly class BuyerSettingsController
{
    public function __construct(private OwnerContext $owner,private BuyerAccounts $buyers,private Environment $twig) {}
    #[Route('/owner/buyers',name:'owner_buyers',methods:['GET','POST'])]
    public function index(Request $request): Response
    {
        if ($request->isMethod('POST')) return $this->settings($request);
        if (!$request->getSession()->get('shopsbox_auth_email')) return new RedirectResponse('/auth/login');
        $settings=$this->owner->require($request);
        return new Response($this->twig->render('commerce/buyer-settings.html.twig',['settings'=>$settings,'buyers'=>$this->buyers->buyers($settings->storeId)]),200,['Cache-Control'=>'private, no-store','X-Robots-Tag'=>'noindex, nofollow']);
    }

    #[Route('/owner/buyers/settings',name:'owner_buyer_settings',methods:['GET','POST'])]
    public function settings(Request $request): Response
    {
        if (!$request->getSession()->get('shopsbox_auth_email')) return new RedirectResponse('/auth/login');
        $settings=$this->owner->require($request);
        if ($request->isMethod('POST')) {
            try {
                if ($request->request->has('checkout_mode')) {
                    [$account,$guest]=match($request->request->getString('checkout_mode')) {
                        'guest'=>[false,true], 'optional'=>[true,true], 'required'=>[true,false],
                        default=>throw new \DomainException('Выберите способ оформления заказа.'),
                    };
                } else {
                    $account=$request->request->getBoolean('account_enabled');$guest=$request->request->getBoolean('guest_allowed');
                }
                $this->buyers->saveSettings($settings->storeId,$account,$guest);
                $request->getSession()->getFlashBag()->add('commerce_success','Настройки сохранены.');
            }
            catch (\DomainException $e) { $request->getSession()->getFlashBag()->add('commerce_error',$e->getMessage()); }
            return new RedirectResponse('/owner/buyers/settings',303);
        }
        return new Response($this->twig->render('commerce/buyer-policy.html.twig',['settings'=>$settings,'policy'=>$this->buyers->settings($settings->storeId)]),200,['Cache-Control'=>'private, no-store','X-Robots-Tag'=>'noindex, nofollow']);
    }
}
