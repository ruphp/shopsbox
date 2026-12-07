<?php
declare(strict_types=1);
require dirname(__DIR__,2).'/vendor/autoload.php';(new Symfony\Component\Dotenv\Dotenv())->bootEnv(dirname(__DIR__,2).'/.env');
if(($_SERVER['APP_ENV']??'')!=='dev'||!str_contains($_SERVER['DATABASE_URL']??'','/shopsbox_workflow?'))throw new RuntimeException('Isolated development database required');
[$script,$store,$product,$base,$mode,$scenario]=$argv;
foreach([$store,$product,$base]as$id)if(!Symfony\Component\Uid\Uuid::isValid($id))throw new RuntimeException('Valid fixture IDs required');
if(!in_array($mode,['buttons','cards'],true)||!in_array($scenario,['variants','base','plain','discount'],true))throw new RuntimeException('Known fixture mode required');
$kernel=new App\Kernel('dev',false);$kernel->boot();$db=$kernel->getContainer()->get('doctrine')->getConnection();
$theme=json_decode($db->fetchOne('SELECT theme_settings FROM stores WHERE id=?',[$store]),true,flags:JSON_THROW_ON_ERROR);$theme['commerce_templates']['product']['variant_picker']=$mode;
$theme['commerce_templates']['catalog']['show_variant_picker']=($argv[6]??'1')==='1';
$theme['commerce_templates']['catalog']['purchase_controls']=$argv[7]??'compact';
$theme['commerce_templates']=(new App\Tenant\Application\Service\CommerceTemplateSettings())->normalize($theme['commerce_templates']);
$db->executeStatement('UPDATE stores SET theme_settings=? WHERE id=?',[json_encode($theme,JSON_THROW_ON_ERROR),$store]);
$db->executeStatement('UPDATE product_variants SET active=? WHERE store_id=? AND product_id=?',[$scenario!=='plain',$store,$product],[Doctrine\DBAL\ParameterType::BOOLEAN,Doctrine\DBAL\ParameterType::STRING,Doctrine\DBAL\ParameterType::STRING]);
$db->executeStatement('UPDATE product_variants SET active=? WHERE id=? AND store_id=?',[$scenario==='base',$base,$store],[Doctrine\DBAL\ParameterType::BOOLEAN,Doctrine\DBAL\ParameterType::STRING,Doctrine\DBAL\ParameterType::STRING]);
$db->executeStatement('UPDATE product_variants SET price=? WHERE store_id=? AND product_id=? AND name=?',[$scenario==='discount'?'0.00':'150.00',$store,$product,'Свежий']);
