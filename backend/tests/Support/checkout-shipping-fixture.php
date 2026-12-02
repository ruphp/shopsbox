<?php

declare(strict_types=1);

use App\Sales\Domain\ShippingMode;
use App\Sales\Infrastructure\Persistence\Doctrine\Repository\DoctrineShippingConnectionRepository;
use App\Sales\Infrastructure\Security\SodiumCredentialCipher;

ob_start();
require __DIR__ . '/checkout-fixture.php';
$fixture = json_decode(ob_get_clean(), true, flags: JSON_THROW_ON_ERROR);
$repository = new DoctrineShippingConnectionRepository($em->getConnection());
$cipher = new SodiumCredentialCipher($_SERVER['COMMERCE_CREDENTIAL_KEY_FILE'] ?? getenv('COMMERCE_CREDENTIAL_KEY_FILE'));
foreach ($fixture as $owner) {
    $encrypted = $cipher->encrypt('qa-checkout-only-live-token', 'shopsbox:shipping:apiship:' . $owner['store'] . ':live');
    $repository->saveVerified($owner['email'], $owner['store'], ShippingMode::Live, $encrypted, [['provider' => 'cdek', 'id' => '1']], '');
}
echo json_encode($fixture, JSON_THROW_ON_ERROR) . PHP_EOL;
