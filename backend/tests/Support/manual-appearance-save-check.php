<?php
declare(strict_types=1);
$root=dirname(__DIR__,2);require $root.'/vendor/autoload.php';(new Symfony\Component\Dotenv\Dotenv())->bootEnv($root.'/.env');
if(getenv('SHOPSBOX_LEADS_QA')!=='1'||($_SERVER['APP_ENV']??'')!=='dev')throw new RuntimeException('Dedicated QA only');
$kernel=new App\Kernel('dev',false);$kernel->boot();$db=$kernel->getContainer()->get('doctrine')->getConnection();
$row=$db->fetchAssociative("SELECT s.theme_settings,s.publication_status,(SELECT count(*) FROM store_appearance_revisions r WHERE r.store_id=s.id) AS revisions FROM stores s WHERE s.id=? AND s.slug LIKE 'start-flowers-%'",[$argv[1]??'']);
if(!$row)throw new RuntimeException('QA store not found');$theme=json_decode($row['theme_settings'],true,64,JSON_THROW_ON_ERROR);
if(isset($theme['appearance_draft'])||$row['publication_status']!=='published'||(int)$row['revisions']!==(int)($argv[2]??-1)||($theme['chrome']['header']['brand_text']??'')!=='Сразу на сайте')throw new RuntimeException('Manual-save storage invariants failed');
echo "PASS live theme without draft or new revision snapshots; publication status unchanged\n";
