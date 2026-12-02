<?php

declare(strict_types=1);

use App\Kernel;
use App\Sales\Application\Dto\CartLineInput;
use App\Sales\Application\Dto\CheckoutInput;
use App\Sales\Application\UseCase\CheckoutUseCase;
use App\Sales\Infrastructure\Adapters\DoctrineEntityFlusher;
use App\Sales\Infrastructure\Adapters\SymfonyUuidGenerator;
use App\Sales\Infrastructure\Persistence\Doctrine\Repository\DoctrineDeliverySettingsRepository;
use App\Sales\Infrastructure\Persistence\Doctrine\Repository\DoctrineSalesRepository;
use Symfony\Component\Dotenv\Dotenv;

$root = dirname(__DIR__, 2);
require $root . '/vendor/autoload.php';
(new Dotenv())->bootEnv($root . '/.env');
if (($_SERVER['APP_ENV'] ?? '') !== 'dev' || !str_contains($_SERVER['DATABASE_URL'] ?? '', '/shopsbox_workflow?')) {
    throw new RuntimeException('This worker requires the isolated shopsbox_workflow development database.');
}
$payload = json_decode(base64_decode($argv[1], true), true, flags: JSON_THROW_ON_ERROR);
$kernel = new Kernel('dev', false);
$kernel->boot();
$em = $kernel->getContainer()->get('doctrine')->getManager();
$repository = new DoctrineSalesRepository($em, new DoctrineDeliverySettingsRepository($em->getConnection()));
$lines = [new CartLineInput($payload['product'], $payload['variant'], 2)];
$cart = $repository->buildCart($payload['slug'], $lines);
$useCase = new CheckoutUseCase($repository, new DoctrineEntityFlusher($em), new SymfonyUuidGenerator());
$order = $useCase->execute(new CheckoutInput(
    $payload['slug'], $lines, 'Parallel buyer', 'buyer@example.test', '+79990000000', null,
    $payload['checkoutKey'], $cart->signature(), 'pickup', '',
));
echo json_encode(['id' => $order->id, 'number' => $order->number], JSON_THROW_ON_ERROR) . PHP_EOL;
