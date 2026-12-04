<?php
declare(strict_types=1);
namespace App\Commerce\Http;
use App\Commerce\Buyer\BuyerAccounts;
use App\Sales\Application\UseCase\BuildCartUseCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Csrf\CsrfToken;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;
use Twig\Environment;
final readonly class BuyerController
{
    public function __construct(private BuyerAccounts $buyers,private BuildCartUseCase $cart,private CsrfTokenManagerInterface $csrf,private Environment $twig) {}
    #[Route('/s/{storeSlug}/account',name:'storefront_buyer_account',methods:['GET','POST'])]
    #[Route('/account',name:'host_storefront_buyer_account',host:'{storeSlug}.shopsbox.ru',methods:['GET','POST'])]
    #[Route('/account',name:'local_host_storefront_buyer_account',host:'{storeSlug}.shopsbox.local',methods:['GET','POST'])]
    public function account(Request $request,string $storeSlug): Response
    {
        $store=$this->buyers->store($storeSlug);
        if (!$store || !$this->buyers->settings($store['id'])['account_enabled']) return $this->response('Кабинет покупателя недоступен.',404);
        $base=str_starts_with((string)$request->attributes->get('_route'),'storefront_') ? '/s/'.rawurlencode($storeSlug) : '';
        $buyer=$this->buyers->current($request,$store['id']); $error=null;
        if ($request->isMethod('POST')) {
            if (!$this->csrf->isTokenValid(new CsrfToken('buyer_'.$store['id'],$request->request->getString('_token')))) throw new AccessDeniedHttpException('Обновите страницу.');
            try {
                $action=$request->request->getString('action');
                if ($action==='logout') {
                    $request->getSession()->remove('shopsbox_buyer_'.$store['id']);
                    $request->getSession()->remove('shopsbox_buyer_challenge_'.$store['id']);
                    $request->getSession()->migrate(true);
                } elseif ($action==='request') $this->buyers->requestCode($request,$store,$request->request->getString('email'));
                elseif ($action==='verify') {
                    if (!$this->buyers->verify($request,$store,trim($request->request->getString('code')))) throw new \DomainException('Код неверен или срок его действия истёк.');
                } elseif ($action==='profile' && $buyer) $this->buyers->saveProfile($store['id'],$buyer['id'],$request->request->getString('name'),$request->request->getString('phone'),$request->request->getString('address'));
                else throw new \DomainException('Недоступное действие.');
                return new RedirectResponse($base.'/account',303);
            } catch (\DomainException $e) { $error=$e->getMessage(); }
        }
        $cart=$this->cart->execute($storeSlug,[]);
        if (!$cart) return $this->response('Магазин недоступен.',404);
        return $this->response($this->twig->render('commerce/buyer-account.html.twig',[
            'store'=>$cart->store,'buyer'=>$buyer,'orders'=>$buyer ? $this->buyers->orders($store['id'],$buyer['id']) : [],'accountPath'=>$base.'/account','cartPath'=>$base.'/cart','error'=>$error,
            'challenge'=>(bool)$request->getSession()->get('shopsbox_buyer_challenge_'.$store['id']),
        ]),$error ? 422 : 200);
    }
    private function response(string $body,int $status=200): Response { return new Response($body,$status,['Cache-Control'=>'private, no-store','X-Robots-Tag'=>'noindex, nofollow','Referrer-Policy'=>'no-referrer']); }
}
