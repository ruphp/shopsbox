<?php

declare(strict_types=1);

use App\Kernel;
use App\Sales\Application\Dto\CartLineInput;
use App\Sales\Application\Dto\CheckoutInput;
use App\Sales\Domain\OrderStatus;
use App\Sales\Infrastructure\Persistence\Doctrine\Repository\DoctrineDeliverySettingsRepository;
use App\Sales\Infrastructure\Persistence\Doctrine\Repository\DoctrineSalesRepository;
use Symfony\Component\Dotenv\Dotenv;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use Symfony\Component\Uid\Uuid;

if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
$root = $argv[1] ?? '/var/www/shopsbox/backend';
require $root . '/vendor/autoload.php';
(new Dotenv())->bootEnv($root . '/.env');
$kernel = new Kernel($argv[2] ?? 'prod', false);
$kernel->boot();
$doctrine = $kernel->getContainer()->get('doctrine');
$em = $doctrine->getManager();
$db = $em->getConnection();
$check = static function (bool $condition, string $message): void {
    if (!$condition) throw new RuntimeException($message);
};
$owner = $db->fetchAssociative("SELECT u.email,s.id,s.slug FROM users u JOIN user_roles a ON a.user_id=u.id AND a.tenant_id=u.tenant_id JOIN roles r ON r.id=a.role_id JOIN stores s ON s.id=a.store_id AND s.tenant_id=a.tenant_id WHERE u.status='active' AND s.status='active' AND s.publication_status='published' AND r.code='store_owner' AND r.scope='store' AND EXISTS (SELECT 1 FROM products p WHERE p.store_id=s.id AND p.status='active' AND p.publication_status='published') ORDER BY u.demo DESC,u.created_at LIMIT 1");
$check($owner !== false, 'Active published store owner required');
$request = static function (string $path, ?string $email = null) use ($kernel) {
    $request = Request::create('https://shopsbox.ru' . $path);
    $session = new Session(new MockArraySessionStorage());
    if ($email !== null) $session->set('shopsbox_auth_email', $email);
    $request->setSession($session);
    $response = $kernel->handle($request);
    $kernel->terminate($request, $response);
    return $response;
};
foreach (['/owner/orders', '/owner/store/delivery', '/owner/store/delivery/parcels', '/owner/store/pages', '/service', '/service/details', '/service/terms'] as $path) {
    $check($request($path)->getStatusCode() === 302, 'Guest access not rejected: ' . $path);
    $check($request($path, 'unassigned-release-qa@example.invalid')->getStatusCode() === 403, 'Unassigned actor not rejected: ' . $path);
    $response = $request($path, $owner['email']);
    $check($response->getStatusCode() === 200, 'Owner page failed: ' . $path);
    $check(str_contains((string) $response->headers->get('Cache-Control'), 'no-store'), 'Private cache policy missing: ' . $path);
}
echo "PASS production owner/guest/role access and private service information rendering\n";
$product = $db->fetchAssociative("SELECT p.id,(SELECT v.id FROM product_variants v WHERE v.product_id=p.id AND v.active=true LIMIT 1) AS variant_id FROM products p WHERE p.store_id=:store AND p.status='active' AND p.publication_status='published' ORDER BY p.created_at LIMIT 1", ['store' => $owner['id']]);
$check($product !== false, 'Published product required');
$repository = new DoctrineSalesRepository($em, new DoctrineDeliverySettingsRepository($db));
$key = bin2hex(random_bytes(32));
$id = Uuid::v7()->toRfc4122();
$before = (int) $db->fetchOne('SELECT count(*) FROM customer_orders');
$db->beginTransaction();
try {
    $lines = [new CartLineInput($product['id'], $product['variant_id'], 1)];
    $cart = $repository->buildCart($owner['slug'], $lines);
    $check($cart !== null && count($cart->items) === 1, 'Cart did not resolve published product');
    $delivery = $cart->deliverySettings->options($cart->totalMinor)[0];
    $input = new CheckoutInput($owner['slug'], $lines, 'Release QA', 'release-qa@example.invalid', '+79990000000', 'Rolled back verification only', $key, $cart->signature(), $delivery->method, 'QA verification address, 10');
    $order = $repository->create($id, 'QA-' . Uuid::fromString($id)->toBase32(), $input, $cart);
    $check($order->totalMinor === $cart->totalMinor + ($delivery->priceMinor ?? 0), 'Incorrect snapshot total');
    $replay = $repository->create(Uuid::v7()->toRfc4122(), 'QA-replay', $input, $cart);
    $check($replay->id === $order->id, 'Duplicate checkout created an order');
    $check($repository->changeStatusForOwner($owner['email'], $owner['id'], $id, OrderStatus::New, OrderStatus::Confirmed, 'Temporary verification'), 'Status transition failed');
    $check((int) $db->fetchOne('SELECT count(*) FROM customer_order_status_changes WHERE order_id=:id', ['id' => $id]) === 1, 'Status history missing');
    $check((int) $db->fetchOne('SELECT count(*) FROM customer_orders') === $before + 1, 'Unexpected duplicate order');
} finally {
    $db->rollBack();
    $em->clear();
}
$check((int) $db->fetchOne('SELECT count(*) FROM customer_orders WHERE id=:id', ['id' => $id]) === 0, 'QA order persisted');
echo "PASS production transactional checkout snapshot, idempotent replay and status history; QA order rolled back\n";
