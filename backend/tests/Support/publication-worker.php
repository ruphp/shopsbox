<?php
declare(strict_types=1);

require dirname(__DIR__, 2).'/vendor/autoload.php';
(new Symfony\Component\Dotenv\Dotenv())->bootEnv(dirname(__DIR__, 2).'/.env');
if (($_SERVER['APP_ENV'] ?? '') !== 'dev' || !str_contains($_SERVER['DATABASE_URL'] ?? '', '/shopsbox_workflow?')) {
    throw new RuntimeException('Isolated workflow development database required');
}
$kernel = new App\Kernel('dev', false);
$kernel->boot();
$em = $kernel->getContainer()->get('doctrine')->getManager();
$email = $argv[1] ?? '';
if (!preg_match('/^checkout-[a-f0-9]+-a@example\.test$/', $email)) throw new RuntimeException('Synthetic owner required');
$useCase = new App\Tenant\Application\UseCase\UpdateStorePublicationUseCase(
    new App\Tenant\Infrastructure\Persistence\Doctrine\Repository\DoctrineStoreRepository($em),
    new App\Moderation\Infrastructure\Persistence\Doctrine\Repository\DoctrineModerationNotificationRepository($em),
    new App\Tenant\Infrastructure\Adapters\DoctrineEntityFlusher($em),
    $em->getConnection(),
    $em->getRepository(App\Catalog\Infrastructure\Persistence\Doctrine\Entity\Product::class),
);
try {
    $useCase->execute(new App\Tenant\Application\Dto\UpdateStorePublicationInput($email, $argv[2], $email, '+70000000000', $argv[3], true));
    echo 'submitted';
} catch (App\Tenant\Application\Exception\InvalidTenantInput $exception) {
    if ($exception->field !== 'publication_status') throw $exception;
    echo 'pending_conflict';
}
