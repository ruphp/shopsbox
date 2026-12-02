<?php

declare(strict_types=1);

use App\Catalog\Domain\ProductStatus;
use App\Catalog\Infrastructure\Persistence\Doctrine\Entity\Product;
use App\Catalog\Infrastructure\Persistence\Doctrine\Entity\ProductVariant;
use App\Kernel;
use App\Sales\Domain\DeliverySettings;
use App\Sales\Infrastructure\Persistence\Doctrine\Repository\DoctrineDeliverySettingsRepository;
use App\Tenant\Infrastructure\Persistence\Doctrine\Entity\Role;
use App\Tenant\Infrastructure\Persistence\Doctrine\Entity\Store;
use App\Tenant\Infrastructure\Persistence\Doctrine\Entity\Tenant;
use App\Tenant\Infrastructure\Persistence\Doctrine\Entity\User;
use App\Tenant\Infrastructure\Persistence\Doctrine\Entity\UserRoleAssignment;
use Symfony\Component\Dotenv\Dotenv;
use Symfony\Component\Uid\Uuid;

$root = dirname(__DIR__, 2);
require $root . '/vendor/autoload.php';
(new Dotenv())->bootEnv($root . '/.env');
if (($_SERVER['APP_ENV'] ?? '') !== 'dev' || (!str_contains($_SERVER['DATABASE_URL'] ?? '', '/shopsbox_workflow?') && !str_contains($_SERVER['DATABASE_URL'] ?? '', '/shopsbox_workflow_test?'))) {
    throw new RuntimeException('This fixture requires the isolated shopsbox_workflow development database.');
}
$kernel = new Kernel('dev', false);
$kernel->boot();
$em = $kernel->getContainer()->get('doctrine')->getManager();
$role = $em->getRepository(Role::class)->findOneBy(['code' => 'store_owner', 'scope' => 'store']);
$tag = bin2hex(random_bytes(3));
$id = static fn (): string => Uuid::v7()->toRfc4122();
$result = [];
foreach (['a', 'b'] as $letter) {
    $email = 'checkout-' . $tag . '-' . $letter . '@example.test';
    $tenant = new Tenant($id(), 'Checkout QA', 'active', $email);
    $slug = 'checkout-' . $tag . '-' . $letter;
    $store = new Store($id(), $tenant, 'Магазин QA', $slug, $slug . '.shopsbox.local', 'active', 'RUB', 'Asia/Yekaterinburg');
    $store->approvePublication(null);
    $user = new User($id(), $tenant, $email, 'QA owner', 'active', false);
    $user->setPasswordHash(password_hash('Workflow-local-2026!', PASSWORD_BCRYPT, ['cost' => 4]));
    $product = new Product($id(), $tenant, $store, null, 'Тестовый товар', 'test-product', 'Проверка заказа', ProductStatus::ACTIVE, '1000.00');
    $product->approvePublication(null);
    $variant = new ProductVariant($id(), $tenant, $store, $product, 'Большой', 'QA-' . $tag . '-' . $letter, '200.00', true);
    foreach ([$tenant, $store, $user, new UserRoleAssignment($id(), $user, $role, $tenant, $store), $product, $variant] as $entity) {
        $em->persist($entity);
    }
    $result[$letter] = ['email' => $email, 'actor' => $user->id(), 'tenant' => $tenant->id(), 'store' => $store->id(), 'slug' => $slug, 'product' => $product->id(), 'variant' => $variant->id()];
}
$em->flush();
$settings = new DoctrineDeliverySettingsRepository($em->getConnection());
foreach ($result as $owner) {
    $settings->saveForOwner($owner['email'], $owner['store'], new DeliverySettings(
        true, 'Пермь, тестовый пункт 1', '10:00-19:00', 'Вход со двора',
        true, 'Пермь, центральный район', 35000, 300000, true, 'Уточним способ и стоимость по телефону',
    ));
}
if ($settings->findForOwner($result['a']['email'], $result['b']['store']) !== null
    || $settings->saveForOwner($result['a']['email'], $result['b']['store'], new DeliverySettings())) {
    throw new RuntimeException('Cross-store delivery settings access was not rejected.');
}
echo json_encode($result, JSON_THROW_ON_ERROR) . PHP_EOL;
