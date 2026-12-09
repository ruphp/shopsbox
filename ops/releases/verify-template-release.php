<?php
declare(strict_types=1);
$root = $argv[1] ?? '/var/www/shopsbox/backend';
require $root.'/vendor/autoload.php';
(new Symfony\Component\Dotenv\Dotenv())->bootEnv($root.'/.env');
$environment = $argv[2] ?? 'prod';
if ($environment !== 'prod' && getenv('SHOPSBOX_LEADS_QA') !== '1') throw new RuntimeException('Isolated QA required');
$kernel = new App\Kernel($environment, false); $kernel->boot();
$db = $kernel->getContainer()->get('doctrine')->getConnection();
$db->beginTransaction(); $db->executeStatement('SET TRANSACTION READ ONLY');
try {
    foreach (['/','/templates','/templates/demo/flowers--botanical','/templates/demo/gifts--workshop','/templates/demo/gifts--daylight/products','/templates/demo/gifts--daylight/products/nabor-upakovki-lenta'] as $path) {
        $request = Symfony\Component\HttpFoundation\Request::create('https://shopsbox.ru'.$path);
        $request->setSession(new Symfony\Component\HttpFoundation\Session\Session(new Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage()));
        $response = $kernel->handle($request); $kernel->terminate($request, $response);
        if ($response->getStatusCode() !== 200) throw new RuntimeException('Public render failed: '.$path);
        if (str_starts_with($path, '/templates/demo/') && (str_contains($response->getContent(), 'sitewidget.ru') || str_contains($response->getContent(), 'yandex.ru/ads/') || $response->headers->get('X-Robots-Tag') !== 'noindex, nofollow')) throw new RuntimeException('Demo isolation failed');
    }
    $owners = $db->fetchFirstColumn("SELECT DISTINCT u.email FROM users u JOIN user_roles a ON a.user_id=u.id AND a.tenant_id=u.tenant_id JOIN roles r ON r.id=a.role_id JOIN stores s ON s.id=a.store_id AND s.tenant_id=a.tenant_id WHERE u.status='active' AND r.code='store_owner' AND r.scope='store' ORDER BY u.email LIMIT 20");
    foreach ($owners as $email) {
        foreach (['/owner','/owner/products','/owner/store/appearance','/owner/inquiries','/owner/coupons'] as $path) {
            $request = Symfony\Component\HttpFoundation\Request::create('https://shopsbox.ru'.$path);
            $session = new Symfony\Component\HttpFoundation\Session\Session(new Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage());
            $session->set('shopsbox_auth_email', $email); $request->setSession($session);
            $response = $kernel->handle($request); $kernel->terminate($request, $response);
            if ($response->getStatusCode() !== 200) throw new RuntimeException('Owner render failed: '.$path.' status '.$response->getStatusCode());
        }
    }
    if ($environment === 'prod') foreach (['store_inquiries','store_inquiry_limits','store_coupons','coupon_redemptions'] as $table) if ((int) $db->fetchOne('SELECT count(*) FROM '.$table) !== 0) throw new RuntimeException('Unexpected newly created business data');
    echo 'PASS public demos and '.count($owners)." actual owner contexts under READ ONLY transaction; no orders/inquiries created\n";
} finally { $db->rollBack(); }
