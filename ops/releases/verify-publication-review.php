<?php
declare(strict_types=1);
require 'vendor/autoload.php';
(new Symfony\Component\Dotenv\Dotenv())->bootEnv('.env');
$kernel = new App\Kernel('prod', false);$kernel->boot();
$em = $kernel->getContainer()->get('doctrine')->getManager();$db = $em->getConnection();
$db->beginTransaction();$db->executeStatement('SET TRANSACTION READ ONLY');
try {
    foreach (['draft', 'pending_review', 'published', 'rejected', 'blocked'] as $status) {
        $settings = new App\Tenant\Application\Dto\StoreSettingsView('tenant', 'store', 'Shop', 'shop', 'shop.test', 'draft', 'RUB', 'UTC', null, null, null, publicationStatus: $status);
        $progress = App\Tenant\Application\Dto\StoreLaunchProgress::fromSettings($settings, 0);
        if ($progress->publicationReady !== ($status === 'published') || $progress->publicationSubmitted !== in_array($status, ['pending_review', 'published'], true)) throw new RuntimeException('Incorrect action/publication readiness');
    }
    $owner = $db->fetchAssociative("SELECT u.email,s.publication_status FROM users u JOIN user_roles a ON a.user_id=u.id AND a.tenant_id=u.tenant_id JOIN roles r ON r.id=a.role_id JOIN stores s ON s.id=a.store_id AND s.tenant_id=a.tenant_id WHERE u.status='active' AND r.code='store_owner' AND r.scope='store' AND u.verified_phone IS NOT NULL AND u.phone_verified_at IS NOT NULL ORDER BY (s.publication_status='pending_review') DESC,u.created_at LIMIT 1");
    if (!$owner) throw new RuntimeException('No owner available for read-only production verification');
    $session = new Symfony\Component\HttpFoundation\Session\Session(new Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage());
    $session->set('shopsbox_auth_email', $owner['email']);
    foreach (['/owner/store/publication', '/owner'] as $path) {
        $em->clear();
        $request = Symfony\Component\HttpFoundation\Request::create('https://shopsbox.ru'.$path);$request->setSession($session);
        $response = $kernel->handle($request);$kernel->terminate($request, $response);
        if ($response->getStatusCode() !== 200) throw new RuntimeException('Owner page failed read-only production rendering');
        $html = $response->getContent();
        $expected = in_array($owner['publication_status'], ['pending_review', 'published'], true) ? 'done' : 'pending';
        if (!str_contains($html, 'data-launch-publication="'.$expected.'"')) throw new RuntimeException('Incorrect current action state');
        if ($owner['publication_status'] === 'pending_review' && $path === '/owner/store/publication') {
            if (!str_contains($html, 'Заявка отправлена на проверку') || str_contains($html, 'name="public_subdomain"')) throw new RuntimeException('Pending request remains editable');
        } elseif ($owner['publication_status'] === 'pending_review' && (!str_contains($html, 'Заявка у модератора.') || !str_contains($html, 'Посмотреть заявку'))) throw new RuntimeException('Dashboard still prompts resubmission');
    }
    echo 'PASS read-only live publication form/dashboard ('.$owner['publication_status'].") and five-state readiness; no database writes\n";
} finally {$db->rollBack();}
