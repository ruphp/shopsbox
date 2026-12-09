<?php
declare(strict_types=1);
require '/var/www/shopsbox/backend/vendor/autoload.php';
(new Symfony\Component\Dotenv\Dotenv())->bootEnv('/var/www/shopsbox/backend/.env');
$kernel=new App\Kernel('prod',false);$kernel->boot();
$db=$kernel->getContainer()->get('doctrine')->getConnection();
$db->beginTransaction();$db->executeStatement('SET TRANSACTION READ ONLY');
try {
    $owners=$db->fetchFirstColumn("SELECT DISTINCT u.email FROM users u JOIN user_roles a ON a.user_id=u.id AND a.tenant_id=u.tenant_id JOIN roles r ON r.id=a.role_id JOIN stores s ON s.id=a.store_id AND s.tenant_id=a.tenant_id WHERE u.status='active' AND r.code='store_owner' AND r.scope='store' ORDER BY u.email LIMIT 20");
    $rendered=0;
    foreach($owners as $email) foreach(['','?kit=cosmetics','?kit=cosmetics&kit_style=petal'] as $query){
        $request=Symfony\Component\HttpFoundation\Request::create('https://shopsbox.ru/owner/store/appearance/start'.$query);
        $session=new Symfony\Component\HttpFoundation\Session\Session(new Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage());$session->set('shopsbox_auth_email',$email);$request->setSession($session);
        $response=$kernel->handle($request);$kernel->terminate($request,$response);
        if($response->getStatusCode()===302) continue;
        if($response->getStatusCode()!==200) throw new RuntimeException('Unexpected start response');
        $html=$response->getContent();
        foreach(['Первый шаг из четырёх','5 стилей','Другие тематики','Чтобы начать с пустого сайта','data-start-empty','Показать тематику'] as $removed) if(str_contains($html,$removed)) throw new RuntimeException('Outdated start copy');
        $dom=new DOMDocument();libxml_use_internal_errors(true);$dom->loadHTML('<?xml encoding="utf-8" ?>'.$html);libxml_clear_errors();$xpath=new DOMXPath($dom);
        if($xpath->query('//nav[@aria-disabled="true"]')->length!==1 || $xpath->query('//aside//a[@href]')->length!==0 || $xpath->query('//form[@data-owner-logout]//button[@disabled]')->length!==0) throw new RuntimeException('Pending-start navigation is not locked');
        if($xpath->query('//a[@class="owner-sidebar-brand"]/img[contains(@src,"shopsbox-logo-header.png")]')->length!==1) throw new RuntimeException('Sidebar brand logo missing');
        if($xpath->query('//div[contains(@class,"owner-sidebar-footer")]//button[@data-owner-help-open]')->length>0 && $xpath->query('//a[contains(@class,"owner-storefront-link")]/following-sibling::button[@data-owner-help-open]')->length!==1) throw new RuntimeException('Footer preview/help order failed');
        if($query===''){
            if($xpath->query('//*[contains(@class,"start-theme-tile")]//img')->length!==0 || $xpath->query('//*[contains(@class,"start-theme-tile")]')->length!==3) throw new RuntimeException('Theme names layout failed');
        }else{
            $checked=$xpath->query('//input[@name="kit_style" and @checked]');
            if($checked->length!==1 || $checked->item(0)->getAttribute('value')!==($query==='?kit=cosmetics'?'dew':'petal')) throw new RuntimeException('Default or explicit style failed');
            if($xpath->query('//input[@type="checkbox"]')->length!==2 || $xpath->query('//a[@target="_blank" and contains(text(),"Посмотреть в новой вкладке")]')->length!==5) throw new RuntimeException('Demo controls or preview links failed');
        }
        ++$rendered;
    }
    $dashboards=0;
    foreach($owners as $email){
        $request=Symfony\Component\HttpFoundation\Request::create('https://shopsbox.ru/owner');$session=new Symfony\Component\HttpFoundation\Session\Session(new Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage());$session->set('shopsbox_auth_email',$email);$request->setSession($session);$response=$kernel->handle($request);$kernel->terminate($request,$response);
        if($response->getStatusCode()===302) continue;
        if($response->getStatusCode()!==200) throw new RuntimeException('Dashboard render failed');
        $dom=new DOMDocument();libxml_use_internal_errors(true);$dom->loadHTML('<?xml encoding="utf-8" ?>'.$response->getContent());libxml_clear_errors();$xpath=new DOMXPath($dom);
        if($xpath->query('//nav[@aria-disabled="true"]')->length!==0 || $xpath->query('//a[contains(@class,"owner-nav-link") and @href]')->length!==16 || $xpath->query('//a[@class="owner-sidebar-brand"]/img')->length!==1) throw new RuntimeException('Configured-store navigation regressed');
        ++$dashboards;
    }
    echo 'PASS '.count($owners).' owner contexts, '.$rendered.' locked chooser renders and '.$dashboards." unlocked dashboards under READ ONLY transaction\n";
}finally{$db->rollBack();}
