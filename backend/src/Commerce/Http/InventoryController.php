<?php

declare(strict_types=1);

namespace App\Commerce\Http;

use App\Commerce\Inventory\InventoryService;
use App\Commerce\OwnerContext;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Uid\Uuid;
use Twig\Environment;

final readonly class InventoryController
{
    public function __construct(private OwnerContext $owner, private InventoryService $inventory, private Environment $twig) {}

    #[Route('/owner/inventory', name: 'owner_inventory', methods: ['GET','POST'])]
    public function index(Request $request): Response
    {
        if (!$request->getSession()->get('shopsbox_auth_email')) return new RedirectResponse('/auth/login');
        $settings=$this->owner->require($request);
        if ($request->isMethod('POST')) {
            try {
                $action=$request->request->getString('action');
                if ($action==='directory') $this->inventory->directory($settings->storeId,$request->request->getString('kind'),$request->request->getString('name'),$request->request->getString('contact'));
                elseif ($action==='directory_update') $this->inventory->updateDirectory($settings->storeId,$request->request->getString('kind'),$request->request->getString('id'),$request->request->getString('name'),$request->request->getString('contact'),$request->request->getBoolean('active'));
                elseif ($action==='tracking') $this->inventory->tracking($settings->storeId,$request->request->getString('product'),$request->request->getString('variant'),$request->request->getBoolean('tracked'));
                elseif ($action==='document') $this->inventory->post($settings->storeId,(string)$request->getSession()->get('shopsbox_auth_email'),$request->request->all());
                else throw new \DomainException('Неизвестная операция.');
                $request->getSession()->getFlashBag()->add('commerce_success','Изменения сохранены.');
            } catch (\DomainException $e) { $request->getSession()->getFlashBag()->add('commerce_error',$e->getMessage()); }
            return new RedirectResponse('/owner/inventory',303);
        }
        $page=max(1,min(10000,$request->query->getInt('page',1)));
        $rows=$this->inventory->catalogue($settings->storeId,$request->query->getString('q'),$page);
        return new Response($this->twig->render('commerce/inventory.html.twig',[
            'settings'=>$settings,'items'=>array_slice($rows,0,50),'hasNext'=>count($rows)>50,'page'=>$page,'search'=>$request->query->getString('q'),
            'directories'=>$this->inventory->directories($settings->storeId),'history'=>$this->inventory->history($settings->storeId),'requestKey'=>Uuid::v7()->toRfc4122(),
        ]),200,['Cache-Control'=>'private, no-store','X-Robots-Tag'=>'noindex, nofollow']);
    }
}
