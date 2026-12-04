<?php

declare(strict_types=1);

use App\System\Application\Service\OwnerHelpPages;
use App\Tenant\Infrastructure\Persistence\Doctrine\Entity\User;

ob_start();
require __DIR__.'/appearance-preview-fixture.php';
$fixture = json_decode(ob_get_clean(), true, flags: JSON_THROW_ON_ERROR);
$owner = $em->getRepository(User::class)->findOneBy(['email' => $fixture['a']['email']]);
if (!$owner instanceof User) throw new RuntimeException('Synthetic owner required.');
$owner->confirmPhone('+790'.random_int(10000000, 99999999), null, 'Local help verification', 'local_fixture');
$em->flush();
echo json_encode(['fixture' => $fixture, 'targets' => OwnerHelpPages::TARGETS], JSON_THROW_ON_ERROR).PHP_EOL;
