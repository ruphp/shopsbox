<?php
declare(strict_types=1);
namespace App\Commerce\Http;
use App\Commerce\OwnerContext;
use App\Catalog\Infrastructure\Persistence\Doctrine\Entity\Product;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\{Request,Response,RedirectResponse};
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Uid\Uuid;
use Twig\Environment;

final readonly class OwnerProductMerchandisingController
{
    public function __construct(private OwnerContext $owner, private EntityManagerInterface $em, private Environment $twig) {}

    #[Route('/owner/products/{productId}/merchandising', name: 'owner_product_merchandising', methods: ['GET','POST'])]
    public function edit(Request $request, string $productId): Response
    {
        $settings = $this->owner->require($request);
        $product = Uuid::isValid($productId) ? $this->em->getRepository(Product::class)->findOneBy(['id'=>$productId, 'store'=>$settings->storeId]) : null;
        if (!$product) throw new NotFoundHttpException('Товар не найден.');
        $values = $product->merchandising(); $error = null;
        if ($request->isMethod('POST')) {
            $values = $request->request->all('merchandising');
            try {
                $normalized = \App\Catalog\Domain\ProductMerchandising::normalize($values);
                foreach ($normalized['related_ids'] as $id) {
                    if ($id === $productId || !$this->em->getRepository(Product::class)->findOneBy(['id'=>$id,'store'=>$settings->storeId])) throw new \DomainException('Выберите другие товары своего магазина.');
                }
                $product->changeMerchandising($normalized); $this->em->flush();
                return new RedirectResponse('/owner/products/'.$productId.'/merchandising?saved=1',303);
            } catch (\DomainException $failure) {
                $error = $failure->getMessage();
                foreach (['badge','previous_price'] as $field) if (!is_string($values[$field] ?? '')) $values[$field] = '';
                $values['related_ids'] = is_array($values['related_ids'] ?? null) ? array_values(array_filter($values['related_ids'],'is_string')) : [];
            }
        }
        $candidates = $this->em->createQueryBuilder()->select('p')->from(Product::class,'p')->where('p.store = :store AND p.id != :id')->setParameter('store',$settings->storeId)->setParameter('id',$productId)->orderBy('p.name','ASC')->getQuery()->getResult();
        return new Response($this->twig->render('commerce/product_merchandising.html.twig', ['settings'=>$settings,'product'=>$product,'values'=>$values,'error'=>$error,'candidates'=>$candidates]),$error ? 422 : 200,['Cache-Control'=>'private, no-store','X-Robots-Tag'=>'noindex, nofollow']);
    }
}
