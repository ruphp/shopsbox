<?php
declare(strict_types=1);
namespace App\Commerce\Http;
use App\Commerce\OwnerContext;
use App\Commerce\Promotions\CouponService;
use Symfony\Component\HttpFoundation\{Request,Response,RedirectResponse};
use Symfony\Component\Routing\Attribute\Route;
use Twig\Environment;

final readonly class OwnerCouponsController
{
    public function __construct(private OwnerContext $owner,private CouponService $coupons,private Environment $twig) {}
    #[Route('/owner/coupons',name:'owner_coupons',methods:['GET','POST'])]
    #[Route('/owner/coupons/{id}',name:'owner_coupon_edit',methods:['POST'])]
    public function index(Request $request,?string $id=null): Response
    {
        if($request->isMethodSafe() && !$request->getSession()->get('shopsbox_auth_email')) return new RedirectResponse('/auth/login');
        $settings=$this->owner->require($request);$error=null;$values=[];
        if($request->isMethod('POST')) {
            $values=$request->request->all('coupon');
            try {
                $this->coupons->save($settings->storeId,$settings->timezone,$values,$id);
                $request->getSession()->getFlashBag()->add('commerce_success','Промокод сохранён.');
                return new RedirectResponse('/owner/coupons?page='.max(1,$request->request->getInt('page',1)),303);
            } catch(\DomainException $failure) { $error=$failure->getMessage();$values=array_map(static fn(mixed $value):string=>is_scalar($value)?(string)$value:'',$values); }
        }
        $page=$request->isMethod('POST')?$request->request->getInt('page',1):$request->query->getInt('page',1);
        $listing=$this->coupons->page($settings->storeId,$page);
        foreach($listing['items'] as &$row) {
            $row['form']=['code'=>$row['code'],'kind'=>$row['kind'],'value'=>number_format((int)$row['value']/100,2,'.',''),'minimum'=>number_format((int)$row['minimum_minor']/100,2,'.',''),'enabled'=>in_array($row['enabled'],[true,1,'1','t'],true)?'1':'0','max_orders'=>$row['max_orders']===null?'':(string)$row['max_orders'],'revision'=>$row['revision']];
            foreach(['starts_at','ends_at'] as $key) $row['form'][$key]=$row[$key]===null?'':(new \DateTimeImmutable($row[$key],new \DateTimeZone('UTC')))->setTimezone(new \DateTimeZone($settings->timezone))->format('Y-m-d\TH:i');
            if($error!==null && $row['id']===$id) $row['form']=$values;
        }
        unset($row);
        return new Response($this->twig->render('commerce/coupons.html.twig',['settings'=>$settings,'listing'=>$listing,'error'=>$error,'failedId'=>$id,'newValues'=>$id===null && $error!==null?$values:[]]),$error===null?200:422,['Cache-Control'=>'private, no-store','X-Robots-Tag'=>'noindex, nofollow']);
    }
}
