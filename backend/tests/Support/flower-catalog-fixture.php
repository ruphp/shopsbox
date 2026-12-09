<?php

declare(strict_types=1);

use App\Kernel;
use App\Catalog\Domain\{ProductStatus, ProductPricingMode};
use App\Catalog\Infrastructure\Persistence\Doctrine\Entity\{Product, ProductImage, ProductAttribute, ProductVariant, ProductOptionGroup, ProductOptionValue, ProductVariantOptionValue, Category};
use App\Tenant\Infrastructure\Persistence\Doctrine\Entity\{Tenant, Store, User, Role, UserRoleAssignment};
use App\Tenant\Application\Service\StoreStylePresets;
use App\FileStorage\Infrastructure\Persistence\Doctrine\Entity\MediaFile;
use App\FileStorage\Infrastructure\Persistence\Doctrine\Repository\DoctrineMediaFolderRepository;
use Symfony\Component\Dotenv\Dotenv;
use Symfony\Component\Uid\Uuid;

$root = dirname(__DIR__, 2);
require $root.'/vendor/autoload.php';
(new Dotenv())->bootEnv($root.'/.env');
if (getenv('SHOPSBOX_LEADS_QA') !== '1' || ($_SERVER['APP_ENV'] ?? '') !== 'dev') throw new RuntimeException('Dedicated local flower demo environment required');
$kernel = new Kernel('dev', false); $kernel->boot();
$em = $kernel->getContainer()->get('doctrine')->getManager(); $db = $em->getConnection();
$id = static fn (): string => Uuid::v7()->toRfc4122();
$slug = 'flowers-'.bin2hex(random_bytes(4)); $email = $slug.'@example.test';
$tenant = new Tenant($id(), 'Flower demo', 'active', $email);
$store = new Store($id(), $tenant, 'Мастерская цветов', $slug, $slug.'.shopsbox.local', 'active', 'RUB', 'Asia/Yekaterinburg');
$store->approvePublication(null);
$owner = new User($id(), $tenant, $email, 'Demo owner', 'active', false);
$owner->setPasswordHash(password_hash('Workflow-local-2026!', PASSWORD_BCRYPT, ['cost' => 4]));
$role = $em->getRepository(Role::class)->findOneBy(['code' => 'store_owner', 'scope' => 'store']);
if (!$role) { $role = new Role($id(), 'store_owner', 'Владелец', 'store', []); $em->persist($role); }
$category = new Category($id(), $tenant, $store, 'Букеты', 'bukety');
foreach ([$tenant, $store, $owner, new UserRoleAssignment($id(), $owner, $role, $tenant, $store), $category] as $entity) $em->persist($entity);
$em->flush();
$data = json_decode(file_get_contents($root.'/resources/storefront-kits/flowers/catalog.json'), true, 32, JSON_THROW_ON_ERROR);
$folders = new DoctrineMediaFolderRepository($db); $result = [];
foreach ($data['products'] as $item) {
    $product = new Product($id(), $tenant, $store, $category, $item['name'], $item['slug'], $item['description'], ProductStatus::ACTIVE, $item['price'], $item['variants'] ? ProductPricingMode::INDIVIDUAL : ProductPricingMode::SIMPLE);
    $product->changeSku($item['sku']); $product->approvePublication(null); $em->persist($product);
    $media = [];
    foreach ($item['images'] as $position => $name) {
        if (!preg_match('/^[a-z-]+\.webp$/D', $name)) throw new RuntimeException('Invalid demo asset');
        $url = '/assets/demo/flowers/'.$name;
        $file = new MediaFile($id(), $store, 'system-flower-demo/'.$store->id().'/'.$name, $url, $name, 'image/webp', 0);
        $image = new ProductImage($id(), $product, $file); $image->changePosition($position);
        if ($position === 0) $image->makePrimary();
        $em->persist($file); $em->persist($image); $media[$name] = $file->id();
    }
    $position = 0;
    foreach ($item['attributes'] as $name => $value) $em->persist(new ProductAttribute($id(), $tenant, $store, $product, 'attr-'.$position, $name, $value, $position++));
    $variants = [];
    if ($item['variants']) {
        $group = new ProductOptionGroup($id(), $tenant, $store, $product, 'color', $item['option'], 0); $em->persist($group);
        foreach ($item['variants'] as $position => $variantData) {
            $value = new ProductOptionValue($id(), $tenant, $store, $group, $variantData['code'], $variantData['name'], $position);
            $variant = new ProductVariant($id(), $tenant, $store, $product, $variantData['name'], $variantData['sku'], '0.00', true);
            $variant->setPrice($variantData['price']);
            $variant->updateGallery(['media_ids' => array_map(static fn (string $name): string => $media[$name], $variantData['images'])]);
            foreach ([$value, $variant, new ProductVariantOptionValue($id(), $variant, $value)] as $entity) $em->persist($entity);
            $variants[$variantData['code']] = $variant->id();
        }
    }
    $em->flush();
    $folder = $folders->forProduct($store->id(), $tenant->id(), $product->id());
    foreach ($media as $mediaId) $folders->move($store->id(), $tenant->id(), $mediaId, $folder['id'], 'image');
    $result[$item['slug']] = ['id' => $product->id(), 'variants' => $variants];
}
$theme = StoreStylePresets::initialTheme('Мастерская цветов', 'sage');
$theme['configured'] = true;
$theme['sections'] = ['featured'];
$theme['featured_title'] = 'Букеты для ваших людей';
$theme['product_blocks'] = [['id' => 'featured', 'title' => 'Букеты для ваших людей', 'source' => 'latest', 'columns' => 3, 'limit' => 6, 'layout' => 'grid', 'show_description' => true]];
$theme['commerce_templates']['catalog'] = ['columns' => 3, 'mobile_columns' => 1, 'image_fit' => 'contain', 'image_ratio' => 'square', 'search_enabled' => true, 'filters_enabled' => true, 'sort_enabled' => true, 'favorites_enabled' => true];
$store->updateThemeSettings($theme); $em->flush();
echo json_encode(['store' => $store->id(), 'slug' => $slug, 'email' => $email, 'products' => $result], JSON_THROW_ON_ERROR).PHP_EOL;
