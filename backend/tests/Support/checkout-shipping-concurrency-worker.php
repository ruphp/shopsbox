<?php

declare(strict_types=1);

use App\Kernel;
use App\Sales\Application\Dto\CartLineInput;
use App\Sales\Application\Dto\CheckoutInput;
use App\Sales\Application\UseCase\CheckoutUseCase;
use Symfony\Component\Dotenv\Dotenv;

$root = dirname(__DIR__, 2);
require $root . '/vendor/autoload.php';
(new Dotenv())->bootEnv($root . '/.env');
if (($_SERVER['APP_ENV'] ?? '') !== 'test') throw new RuntimeException('Test environment required.');
$kernel = new Kernel('test', false);
$kernel->boot();
$db = $kernel->getContainer()->get('doctrine')->getConnection();
if ($db->getDatabase() !== 'shopsbox_workflow_test') throw new RuntimeException('Isolated shipping database required.');
$data = json_decode(base64_decode($argv[1] ?? '', true), true, flags: JSON_THROW_ON_ERROR);
$useCase = $kernel->getContainer()->get('test.service_container')->get(CheckoutUseCase::class);
$order = $useCase->execute(new CheckoutInput($data['slug'], [new CartLineInput($data['product'], $data['variant'], 2)],
    'Покупатель QA', 'buyer@example.test', '+79990000000', null, $data['checkoutKey'], $data['signature'], 'apiship', '', $data['offerId'], $data['sessionHash']));
echo json_encode(['id' => $order->id, 'total' => $order->totalMinor], JSON_THROW_ON_ERROR) . PHP_EOL;
