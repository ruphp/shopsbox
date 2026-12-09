<?php
declare(strict_types=1);
namespace App\Commerce\Http;
use App\Commerce\Leads\InquiryService;
use App\Commerce\OwnerContext;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Twig\Environment;

final readonly class OwnerInquiriesController
{
    public function __construct(private OwnerContext $owner,private InquiryService $inquiries,private Environment $twig) {}
    #[Route('/owner/inquiries',name:'owner_inquiries',methods:['GET'])]
    public function index(Request $request): Response
    {
        if (!$request->getSession()->get('shopsbox_auth_email')) return new RedirectResponse('/auth/login');
        $settings=$this->owner->require($request);
        return new Response($this->twig->render('commerce/inquiries.html.twig',['settings'=>$settings,'listing'=>$this->inquiries->page($settings->storeId,$request->query->getString('status','all'),$request->query->getInt('page',1))]),200,['Cache-Control'=>'private, no-store','X-Robots-Tag'=>'noindex, nofollow']);
    }
    #[Route('/owner/inquiries/{id}/status',name:'owner_inquiry_status',methods:['POST'])]
    public function status(Request $request,string $id): Response
    {
        $settings=$this->owner->require($request);
        try {
            if (!$this->inquiries->status($settings->storeId,$id,$request->request->getString('status'))) throw new NotFoundHttpException('Обращение не найдено.');
            $request->getSession()->getFlashBag()->add('commerce_success','Статус обращения сохранён.');
        } catch (\DomainException $error) { $request->getSession()->getFlashBag()->add('commerce_error',$error->getMessage()); }
        return new RedirectResponse('/owner/inquiries',303);
    }
}
