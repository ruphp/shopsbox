<?php
declare(strict_types=1);
ob_start();
require __DIR__.'/checkout-fixture.php';
$fixture = json_decode(ob_get_clean(), true, flags: JSON_THROW_ON_ERROR);
$db = $em->getConnection();
$db->executeStatement("UPDATE stores SET publication_status='draft', public_subdomain=NULL WHERE id=?", [$fixture['a']['store']]);
echo json_encode($fixture['a'], JSON_THROW_ON_ERROR);
