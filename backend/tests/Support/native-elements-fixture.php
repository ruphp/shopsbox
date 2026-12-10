<?php

declare(strict_types=1);

ob_start();
require __DIR__.'/landing-builder-fixture.php';
$account = json_decode(ob_get_clean(), true, flags: JSON_THROW_ON_ERROR);
$connection = $em->getConnection();
$contacts = [
    'phone' => '+7 (900) 555-24-24',
    'email' => 'native-roundtrip-public@example.test',
    'address' => 'Native QA public address 24',
];
$updated = $connection->executeStatement(
    'UPDATE stores SET contact_phone=:phone,contact_email=:email,contact_city=:city,contact_address=:address WHERE id=:id AND tenant_id=:tenant AND contact_phone IS NULL AND contact_email IS NULL',
    $contacts + ['city' => 'QA City', 'id' => $account['store'], 'tenant' => $account['tenant']],
);
if ($updated !== 1) throw new RuntimeException('Expected only the fresh isolated landing fixture store.');
$image = $connection->fetchAssociative(
    'SELECT id,original_name FROM media_files WHERE store_id=:store AND public_url=:url LIMIT 1',
    ['store' => $account['store'], 'url' => '/assets/demo/starter-kit-1.jpg'],
);
if (!$image) throw new RuntimeException('The isolated fixture image is missing.');
echo json_encode(['nativeElements' => $account + [
    'purpose' => 'native-elements-roundtrip',
    'testStore' => true,
    'imageId' => $image['id'],
    'imageLabel' => $image['original_name'],
    'publicContacts' => $contacts,
    'privateMarkers' => [$account['email'], 'QA owner'],
]], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT).PHP_EOL;
