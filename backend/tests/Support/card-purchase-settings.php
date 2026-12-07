<?php
declare(strict_types=1);
require dirname(__DIR__,2).'/vendor/autoload.php';(new Symfony\Component\Dotenv\Dotenv())->bootEnv(dirname(__DIR__,2).'/.env');
if(($_SERVER['APP_ENV']??'')!=='dev'||!str_contains($_SERVER['DATABASE_URL']??'','/shopsbox_workflow?'))throw new RuntimeException('Isolated local workflow database required');
$kernel=new App\Kernel('dev',false);$kernel->boot();$db=$kernel->getContainer()->get('doctrine')->getManager()->getConnection();
$id=$argv[1]??'';if(!$db->fetchOne("SELECT id FROM stores WHERE id=? AND slug LIKE 'checkout-%'",[$id]))throw new RuntimeException('Local checkout fixture required');
$catalog=(new App\Tenant\Application\Service\CommerceTemplateSettings())->normalize(['catalog'=>['purchase_controls'=>$argv[2]??'compact','image_fit'=>$argv[3]??'cover','image_ratio'=>$argv[4]??'square','mobile_columns'=>2,'show_variant_picker'=>false]]);
$theme=['configured'=>true,'sections'=>['featured'],'commerce_templates'=>$catalog];
$db->executeStatement('UPDATE stores SET theme_settings=? WHERE id=?',[json_encode($theme,JSON_THROW_ON_ERROR),$id]);echo "PASS local card settings\n";
