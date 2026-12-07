<?php
declare(strict_types=1);
ob_start();require __DIR__.'/checkout-fixture.php';$fixture=json_decode(ob_get_clean(),true,flags:JSON_THROW_ON_ERROR);
$db=$em->getConnection();
$db->executeStatement("UPDATE stores SET publication_status='draft',public_subdomain=NULL,public_description='Local ready store',contact_email='local-only@example.test',contact_phone='+70000000000',theme_settings='{\"configured\":true}' WHERE id=?",[$fixture['a']['store']]);
$db->executeStatement('UPDATE users SET verified_phone=?,phone_verified_at=CURRENT_TIMESTAMP WHERE id=?',['+700'.random_int(10000000,99999999),$fixture['a']['actor']]);
echo json_encode($fixture['a'],JSON_THROW_ON_ERROR);
