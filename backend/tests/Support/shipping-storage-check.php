<?php

declare(strict_types=1);

use App\Kernel;
use App\Sales\Application\Exception\ShippingUnavailable;
use App\Sales\Domain\ShippingMode;
use App\Sales\Infrastructure\Persistence\Doctrine\Repository\DoctrineShippingConnectionRepository;
use App\Sales\Infrastructure\Security\SodiumCredentialCipher;
use App\Tenant\Application\Exception\StoreSettingsAccessDenied;
use Symfony\Component\Dotenv\Dotenv;
use Symfony\Component\Uid\Uuid;

$root = dirname(__DIR__, 2);
require $root . '/vendor/autoload.php';
(new Dotenv())->bootEnv($root . '/.env');
if (($_SERVER['APP_ENV'] ?? '') !== 'dev' || !str_contains($_SERVER['DATABASE_URL'] ?? '', '/shopsbox_workflow?')) {
    throw new RuntimeException('Only the isolated workflow database is allowed.');
}
$fixture = json_decode(base64_decode($argv[1], true), true, flags: JSON_THROW_ON_ERROR);
$kernel = new Kernel('dev', false);
$kernel->boot();
$connection = $kernel->getContainer()->get('doctrine')->getConnection();
$repository = new DoctrineShippingConnectionRepository($connection);
$a = $fixture['a'];
$b = $fixture['b'];
$current = $repository->findForOwner($a['email'], $a['store'], ShippingMode::Test);
if ($current === null) {
    throw new RuntimeException('Expected sandbox connection is missing.');
}
try {
    $repository->findForOwner($b['email'], $a['store'], ShippingMode::Test);
    throw new RuntimeException('Foreign owner obtained access.');
} catch (StoreSettingsAccessDenied) {
}
try {
    $repository->saveVerified($a['email'], $a['store'], ShippingMode::Test, 'invalid', [], '');
    throw new RuntimeException('A stale insert overwrote a newer connection.');
} catch (ShippingUnavailable $exception) {
    if ($exception->reason !== 'connection_changed') {
        throw $exception;
    }
}
$repository->markFailed($a['email'], $a['store'], ShippingMode::Test, Uuid::v7()->toRfc4122(), 'unauthorized');
$preserved = $repository->findForOwner($a['email'], $a['store'], ShippingMode::Test);
if ($preserved->revision !== $current->revision || $preserved->status !== 'verified') {
    throw new RuntimeException('A stale failure changed a newer credential.');
}
$cipher = new SodiumCredentialCipher($_SERVER['COMMERCE_CREDENTIAL_KEY_FILE']);
$plaintext = $cipher->decrypt($current->encryptedToken(), 'shopsbox:shipping:apiship:' . $a['store'] . ':test');
if (str_contains($current->encryptedToken(), $plaintext)) {
    throw new RuntimeException('Stored credential is not encrypted.');
}
try {
    $cipher->decrypt($current->encryptedToken(), 'shopsbox:shipping:apiship:' . $b['store'] . ':test');
    throw new RuntimeException('A copied credential decrypted in another store.');
} catch (ShippingUnavailable) {
}
echo "PASS actual database owner isolation, encrypted storage, context binding and stale-write protection.\n";
