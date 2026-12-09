<?php
declare(strict_types=1);
use App\Kernel;
use App\Commerce\Promotions\CouponService;
use App\Sales\Application\Dto\{CartLineInput,CheckoutInput};
use App\Sales\Application\Exception\InvalidCheckout;
use App\Sales\Infrastructure\Persistence\Doctrine\Repository\{DoctrineSalesRepository,DoctrineDeliverySettingsRepository};
use Symfony\Component\Dotenv\Dotenv;
use Symfony\Component\Uid\Uuid;
$root=dirname(__DIR__,2);require $root.'/vendor/autoload.php';(new Dotenv())->bootEnv($root.'/.env');
if(getenv('SHOPSBOX_LEADS_QA')!=='1' || ($_SERVER['APP_ENV'] ?? '')!=='dev')throw new RuntimeException('Dedicated promotion QA only');
$payload=json_decode(base64_decode($argv[1],true),true,32,JSON_THROW_ON_ERROR);
if(!str_starts_with($payload['slug'] ?? '','promo-'))throw new RuntimeException('Local fixture required');
$kernel=new Kernel('dev',false);$kernel->boot();$em=$kernel->getContainer()->get('doctrine')->getManager();$db=$em->getConnection();$coupons=new CouponService($db);
$repository=new DoctrineSalesRepository($em,new DoctrineDeliverySettingsRepository($db),coupons:$coupons);
$lines=[new CartLineInput($payload['product'],null,1)];$cart=$repository->buildCart($payload['slug'],$lines);
if($cart===null)throw new RuntimeException('Store missing');$cart=$coupons->apply($cart,'ONCE');
if($cart->discount===null)throw new RuntimeException('Both workers must prepare a valid quote before the race');
$input=new CheckoutInput($payload['slug'],$lines,'Local race','race@example.test','+79990000000',null,$payload['key'],$cart->signature(),'pickup',couponCode:'ONCE');
while(microtime(true)*1000<$payload['startAt'])usleep(10000);
try {$id=Uuid::v7()->toRfc4122();$order=$repository->create($id,'SB-'.Uuid::fromString($id)->toBase32(),$input,$cart);echo json_encode(['accepted'=>true,'id'=>$order->id,'total'=>$order->totalMinor,'discount'=>$order->discountMinor,'prepared'=>true]);}
catch(InvalidCheckout $error){echo json_encode(['accepted'=>false,'field'=>$error->field,'prepared'=>true]);}
