<?php
declare(strict_types=1);
namespace App\Commerce\Http;

use App\Commerce\Leads\InquiryService;
use App\Storefront\Application\Contracts\StorefrontStoreRepository;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Csrf\CsrfToken;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;
use Twig\Environment;

final readonly class StoreInquiryController
{
    public function __construct(private StorefrontStoreRepository $stores,private InquiryService $inquiries,private CsrfTokenManagerInterface $csrf,private Environment $twig,#[Autowire('%kernel.secret%')] private string $secret) {}

    #[Route('/s/{storeSlug}/inquiries',name:'storefront_inquiry_submit',methods:['POST'])]
    #[Route('/inquiries',name:'host_storefront_inquiry_submit',host:'{storeSlug}.shopsbox.ru',methods:['POST'])]
    #[Route('/inquiries',name:'local_host_storefront_inquiry_submit',host:'{storeSlug}.shopsbox.local',methods:['POST'])]
    public function submit(Request $request,string $storeSlug): Response
    {
        $store=$this->stores->findActiveBySlug($storeSlug);
        if ($store===null) throw new NotFoundHttpException('Магазин не найден.');
        $headers=['Cache-Control'=>'private, no-store','X-Robots-Tag'=>'noindex, nofollow'];
        $status=200; $error=null;
        try {
            if (strlen($request->getContent())>16000) throw new \DomainException('Обращение слишком большое.');
            $origin=$request->headers->get('Origin');
            if (($origin!==null && $origin!==$request->getSchemeAndHttpHost()) || $request->headers->get('Sec-Fetch-Site')==='cross-site' || !$this->csrf->isTokenValid(new CsrfToken('store_inquiry_'.$store->id,$request->request->getString('_token')))) {
                $status=403; throw new \DomainException('Обновите страницу и повторите отправку.');
            }
            $session=$request->getSession();
            $visitor=$session->get('store_inquiry_visitor');
            if (!is_string($visitor)) { $visitor=bin2hex(random_bytes(32)); $session->set('store_inquiry_visitor',$visitor); }
            $actor=hash_hmac('sha256',$store->id.':'.$visitor,$this->secret);
            $this->inquiries->limit($store->id,hash_hmac('sha256',$store->id.':'.($request->getClientIp() ?? ''),$this->secret));
            $this->inquiries->submit($store,$request->request->getString('form_ref'),$request->request->getString('receipt'),$actor,$request->request->all(),$request->attributes->has('storefront_host_slug'));
        } catch (\DomainException $exception) { $error=$exception->getMessage(); if ($status===200) $status=422; }
        if ($request->isXmlHttpRequest()) return new JsonResponse(['accepted'=>$error===null,'message'=>$error ?? 'Обращение передано магазину.','receipt'=>$error===null ? bin2hex(random_bytes(16)) : null],$status,$headers);
        return new Response($this->twig->render('storefront/inquiry_result.html.twig',['store'=>$store,'error'=>$error]),$status,$headers);
    }
}
