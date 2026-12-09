<?php
declare(strict_types=1);

use App\Catalog\Application\Exception\InvalidProductInput;
use App\Catalog\Domain\ProductStatus;
use App\Catalog\Infrastructure\Persistence\Doctrine\Entity\Product;
use App\FileStorage\Infrastructure\Persistence\Doctrine\Repository\DoctrineStoreMediaLibraryRepository;
use Symfony\Component\Uid\Uuid;

$root = dirname(__DIR__, 2);
require $root.'/vendor/autoload.php';
(new Symfony\Component\Dotenv\Dotenv())->bootEnv($root.'/.env');
if (getenv('SHOPSBOX_LEADS_QA') !== '1' || ($_SERVER['APP_ENV'] ?? '') !== 'dev'
    || !str_contains($_SERVER['DATABASE_URL'] ?? '', '/shopsbox_workflow?')) throw new RuntimeException('Isolated kit QA only');
$kernel = new App\Kernel('dev', false); $kernel->boot();
$em = $kernel->getContainer()->get('doctrine')->getManager(); $db = $em->getConnection();
$storeId = $argv[1] ?? '';
$store = $db->fetchAssociative("SELECT id,tenant_id,slug FROM stores WHERE id=? AND slug LIKE 'kit-%'", [$storeId]);
if (!$store) throw new RuntimeException('Local kit store required');
$repo = $em->getRepository(Product::class);
$create = static function () use ($repo, $store): string {
    $id = Uuid::v7()->toRfc4122();
    return $repo->persist($id, $store['tenant_id'], $store['id'], null, 'Quota QA', 'quota-'.$id, null, ProductStatus::DRAFT, '100.00', sku: 'Q-'.$id)->id;
};
$check = static function (bool $ok, string $message): void { if (!$ok) throw new RuntimeException($message); };
if (($argv[2] ?? '') === 'worker') {
    if (!str_starts_with($store['slug'], 'kit-quota-')) throw new RuntimeException('Quota worker fixture required');
    try { $create(); echo 'created'; }
    catch (InvalidProductInput $e) { if ($e->field !== 'catalog_limit') throw $e; echo 'rejected'; }
    exit;
}
$cases = 0;
foreach ([['free', null, 49, true], ['free', null, 50, false], ['trial', null, 50, false], ['unknown', null, 50, false],
    ['start', null, 50, true], ['business', null, 50, true], ['start', '2000-01-01', 50, false], ['business', '2000-01-01', 51, false]] as [$plan, $expiry, $count, $allowed]) {
    $db->beginTransaction();
    try {
        $db->executeStatement('UPDATE stores SET plan=?,plan_expires_at=? WHERE id=?', [$plan, $expiry, $storeId]);
        $initial = $repo->countByStore($storeId);
        for ($i = $initial; $i < $count; ++$i) {
            $id = Uuid::v7()->toRfc4122();
            $db->executeStatement("INSERT INTO products(id,tenant_id,store_id,name,slug,status,price,pricing_mode,created_at,updated_at) VALUES(?,?,?, ?,?,'archived',100,'simple',CURRENT_TIMESTAMP,CURRENT_TIMESTAMP)", [$id, $store['tenant_id'], $storeId, 'Quota seed', 'quota-'.$id]);
        }
        $existing = $db->fetchOne('SELECT id FROM products WHERE store_id=? ORDER BY id LIMIT 1', [$storeId]);
        $check($repo->update($storeId, $existing, null, 'Edited at quota', 'edited-at-quota', null, '120.00') !== null, 'Existing edit blocked');
        $rejected = false;
        try { $create(); } catch (InvalidProductInput $e) { $rejected = $e->field === 'catalog_limit'; }
        $check($rejected !== $allowed, 'Incorrect creation boundary for '.$plan.' count '.$count);
        $check($repo->countByStore($storeId) === $count + ($allowed ? 1 : 0), 'Unexpected catalog write');
        ++$cases;
    } finally { $db->rollBack(); $em->clear(); }
}
$db->beginTransaction();
try {
    $media = new DoctrineStoreMediaLibraryRepository($em);
    $beforeCount = $media->countByStore($storeId); $beforeBytes = $media->totalSizeByStore($storeId);
    $id = Uuid::v7()->toRfc4122();
    $media->persist($id, $storeId, 'system-kit/'.$storeId.'/quota.webp', '/assets/demo/flowers/hero-one.webp', 'quota.webp', 'image/webp', 12345); $em->flush();
    $check($media->countByStore($storeId) === $beforeCount && $media->totalSizeByStore($storeId) === $beforeBytes, 'Shared asset consumed upload quota');
    $check($media->findByStore($storeId, $id) !== null && $media->deleteIfUnused($storeId, $id) === null, 'Shared media unavailable or deletable');
    $own = Uuid::v7()->toRfc4122();
    $media->persist($own, $storeId, 'system-kit-lookalike/'.$own, '/files/quota.webp', 'own.webp', 'image/webp', 6789); $em->flush();
    $check($media->countByStore($storeId) === $beforeCount + 1 && $media->totalSizeByStore($storeId) === $beforeBytes + 6789, 'Own file escaped quota');
} finally { $db->rollBack(); $em->clear(); }
$parallelStore = Uuid::v7()->toRfc4122();
try {
    $tenant = $em->getReference(App\Tenant\Infrastructure\Persistence\Doctrine\Entity\Tenant::class, $store['tenant_id']);
    $fixture = new App\Tenant\Infrastructure\Persistence\Doctrine\Entity\Store($parallelStore, $tenant, 'Quota concurrency QA', 'kit-quota-'.$parallelStore, 'quota-'.$parallelStore.'.shopsbox.local', 'active', 'RUB', 'Asia/Yekaterinburg');
    $em->persist($fixture); $em->flush();
    for ($i = 0; $i < 49; ++$i) {
        $id = Uuid::v7()->toRfc4122();
        $db->executeStatement("INSERT INTO products(id,tenant_id,store_id,name,slug,status,price,pricing_mode,created_at,updated_at) VALUES(?,?,?, ?,?,'draft',100,'simple',CURRENT_TIMESTAMP,CURRENT_TIMESTAMP)", [$id, $store['tenant_id'], $parallelStore, 'Parallel seed', 'quota-'.$id]);
    }
    $workers = [];
    for ($i = 0; $i < 6; ++$i) {
        $process = proc_open([PHP_BINARY, __FILE__, $parallelStore, 'worker'], [0 => ['pipe','r'], 1 => ['pipe','w'], 2 => ['pipe','w']], $pipes);
        if (!is_resource($process)) throw new RuntimeException('Cannot start quota worker');
        fclose($pipes[0]); $workers[] = [$process, $pipes];
    }
    $results = [];
    foreach ($workers as [$process, $pipes]) {
        $out = stream_get_contents($pipes[1]); $error = stream_get_contents($pipes[2]);
        fclose($pipes[1]); fclose($pipes[2]);
        $exit = proc_close($process);
        $check($exit === 0 && in_array($out, ['created','rejected'], true), 'Quota worker failed: '.$error);
        $results[] = $out;
    }
    $check(count(array_filter($results, static fn ($result) => $result === 'created')) === 1 && $repo->countByStore($parallelStore) === 50, 'Concurrent requests bypassed product quota');
} finally {
    $db->executeStatement('DELETE FROM stores WHERE id=? AND slug=?', [$parallelStore, 'kit-quota-'.$parallelStore]); $em->clear();
}
echo 'PASS '.$cases." catalog boundaries, existing edits, 6 concurrent creates (1 accepted), shared media byte/count exemption and deletion guard; fixtures rolled back or deleted\n";
