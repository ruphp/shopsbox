<?php
declare(strict_types=1);
require 'vendor/autoload.php';(new Symfony\Component\Dotenv\Dotenv())->bootEnv('.env');
$kernel=new App\Kernel('prod',false);$kernel->boot();$em=$kernel->getContainer()->get('doctrine')->getManager();$db=$em->getConnection();
$db->beginTransaction();$db->executeStatement('SET TRANSACTION READ ONLY');
try {
    $email=$db->fetchOne("SELECT u.email FROM users u JOIN user_roles a ON a.user_id=u.id AND a.tenant_id=u.tenant_id JOIN roles r ON r.id=a.role_id JOIN stores s ON s.id=a.store_id AND s.tenant_id=a.tenant_id WHERE u.status='active' AND r.code='store_owner' AND r.scope='store' AND s.publication_review_reason IS NOT NULL AND s.publication_review_reason<>'' ORDER BY s.updated_at DESC LIMIT 1");
    if(!$email){
        $twig=new Twig\Environment(new Twig\Loader\FilesystemLoader('templates'),['autoescape'=>'html']);
        $html=$twig->render('tenant/_publication_review_result.html.twig',['settings'=>['publicationReviewReason'=>'Нет товаров']]);
        if(!str_contains($html,'<h2>Результат прошлой проверки</h2>') || !str_contains($html,'class="publication-review-result"'))throw new RuntimeException('Live template mismatch');
        echo "PASS live production template rendered with synthetic review text; no current stored rejection to inspect, no DB writes\n";
        return;
    }
    $session=new Symfony\Component\HttpFoundation\Session\Session(new Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage());$session->set('shopsbox_auth_email',$email);
    $request=Symfony\Component\HttpFoundation\Request::create('https://shopsbox.ru/owner/store/publication');$request->setSession($session);
    $response=$kernel->handle($request);$kernel->terminate($request,$response);
    if($response->getStatusCode()!==200 || !str_contains($response->getContent(),'<h2>Результат прошлой проверки</h2>') || !str_contains($response->getContent(),'class="publication-review-result"') || str_contains($response->getContent(),'Причина решения модерации:'))throw new RuntimeException('Review result SSR mismatch');
    echo "PASS production existing review result: clear previous-check heading, warning class, HTTP200; read-only transaction, no chats/decisions/data writes\n";
}finally{$db->rollBack();}
