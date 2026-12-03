<?php

declare(strict_types=1);

use App\FileStorage\Infrastructure\Persistence\Doctrine\Repository\DoctrineMediaFolderRepository;

ob_start(); require __DIR__.'/page-layout-fixture.php'; $fixture = json_decode(ob_get_clean(), true, flags: JSON_THROW_ON_ERROR);
$db = $em->getConnection(); $folders = new DoctrineMediaFolderRepository($db); $a = $fixture['a']; $b = $fixture['b'];
$check = static function (bool $value): void { if (!$value) throw new RuntimeException('Folder check failed.'); };
$reject = static function (callable $action): void { try { $action(); } catch (InvalidArgumentException) { return; } throw new RuntimeException('Expected folder rejection.'); };
$one = $folders->create($a['store'], $a['tenant'], 'image', ' Catalog ');
$check($one['name'] === 'catalog' && $folders->find($b['store'], $b['tenant'], $one['id']) === null);
$reject(fn () => $folders->create($a['store'], $a['tenant'], 'image', 'catalog'));
$video = $folders->create($a['store'], $a['tenant'], 'video', 'catalog'); $folders->create($a['store'], $a['tenant'], 'document', 'catalog');
$before = $db->fetchAssociative('SELECT storage_key,public_url,size FROM media_files WHERE id=:id', ['id' => $a['media']]);
$folders->move($a['store'], $a['tenant'], $a['media'], $one['id'], 'image');
$check((int) $folders->listing($a['store'], $a['tenant'], 'image')[0]['file_count'] === 1);
$reject(fn () => $folders->move($a['store'], $a['tenant'], $a['media'], $video['id'], 'image'));
$reject(fn () => $folders->move($b['store'], $b['tenant'], $a['media'], '', 'image'));
$reject(fn () => $folders->move($a['store'], $a['tenant'], $b['media'], $one['id'], 'image'));
$reject(fn () => $folders->rename($b['store'], $b['tenant'], $one['id'], $one['revision'], 'other'));
$folders->rename($a['store'], $a['tenant'], $one['id'], $one['revision'], 'photos');
$reject(fn () => $folders->delete($a['store'], $a['tenant'], $one['id'], $one['revision']));
$fresh = $folders->find($a['store'], $a['tenant'], $one['id']); $folders->delete($a['store'], $a['tenant'], $one['id'], $fresh['revision']);
$check($db->fetchOne('SELECT folder_id FROM media_files WHERE id=:id', ['id' => $a['media']]) === null);
$check($db->fetchAssociative('SELECT storage_key,public_url,size FROM media_files WHERE id=:id', ['id' => $a['media']]) === $before);
$foreign = $folders->create($b['store'], $b['tenant'], 'image', 'foreign'); $protected = false;
try { $db->transactional(function () use ($db, $a, $foreign): void { $db->executeStatement('UPDATE media_files SET folder_id=:folder WHERE id=:id', ['folder' => $foreign['id'], 'id' => $a['media']]); $db->executeStatement('SET CONSTRAINTS fk_media_folder_store IMMEDIATE'); }); }
catch (\Doctrine\DBAL\Exception\ForeignKeyConstraintViolationException) { $protected = true; }
$check($protected && $db->fetchOne('SELECT folder_id FROM media_files WHERE id=:id', ['id' => $a['media']]) === null);
for ($i = 0; $i < 50; ++$i) $folders->create($a['store'], $a['tenant'], 'image', 'folder-'.$i);
$reject(fn () => $folders->create($a['store'], $a['tenant'], 'image', 'overflow'));
$check(count($folders->listing($a['store'], $a['tenant'], 'image')) === 50 && count($folders->listing($b['store'], $b['tenant'], 'image')) === 1);
echo "PASS flat folder names/types, store scope, revision/duplicate/cap guards, type-safe moves, deletion to root and unchanged file URLs/bytes metadata\n";
