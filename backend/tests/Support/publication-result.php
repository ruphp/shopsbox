<?php
declare(strict_types=1);
require dirname(__DIR__, 2).'/vendor/autoload.php';
(new Symfony\Component\Dotenv\Dotenv())->bootEnv(dirname(__DIR__, 2).'/.env');
if (($_SERVER['APP_ENV'] ?? '') !== 'dev' || !str_contains($_SERVER['DATABASE_URL'] ?? '', '/shopsbox_workflow?')) throw new RuntimeException('Isolated database required');
$kernel = new App\Kernel('dev', false);$kernel->boot();
$db = $kernel->getContainer()->get('doctrine')->getConnection();
$row = $db->fetchAssociative("SELECT publication_status,publication_owner_name,public_subdomain FROM stores WHERE id=? AND slug LIKE 'checkout-%'", [$argv[1]]);
if (!$row || $row['publication_status'] !== 'pending_review') throw new RuntimeException('Pending request missing');
$count = $db->fetchOne("SELECT COUNT(*) FROM moderation_notifications WHERE item_id=? AND item_type='store'", [$argv[1]]);
echo json_encode(['request' => $row, 'notifications' => (int) $count], JSON_THROW_ON_ERROR);
