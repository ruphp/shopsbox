<?php

declare(strict_types=1);

ob_start();
require __DIR__.'/checkout-fixture.php';
$owners = json_decode(ob_get_clean(), true, flags: JSON_THROW_ON_ERROR);
$db = $em->getConnection();
$db->beginTransaction();
try {
    $db->executeStatement('DELETE FROM product_variants WHERE store_id=?', [$owners['a']['store']]);
    $db->executeStatement('DELETE FROM products WHERE store_id=?', [$owners['a']['store']]);
    $db->executeStatement("UPDATE stores SET status='draft', public_description=NULL, contact_email=NULL, contact_phone=NULL, theme_settings='{}', publication_status='draft' WHERE id=?", [$owners['a']['store']]);
    $db->executeStatement('UPDATE users SET phone_verified_at=CURRENT_TIMESTAMP, verified_phone=? WHERE id=?', ['+700'.random_int(10000000, 99999999), $owners['a']['actor']]);
    $db->commit();
} catch (Throwable $exception) {
    $db->rollBack();
    throw $exception;
}
echo json_encode($owners, JSON_THROW_ON_ERROR).PHP_EOL;
