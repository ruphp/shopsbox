<?php

declare(strict_types=1);

use App\Tenant\Application\Exception\AppearanceConflict;
use App\Tenant\Application\Service\AppearanceVersion;
use App\Tenant\Infrastructure\Persistence\Doctrine\Repository\DoctrineAppearanceRevisionRepository;

ob_start(); require __DIR__.'/appearance-preview-fixture.php';
$fixture = json_decode(ob_get_clean(), true, flags: JSON_THROW_ON_ERROR);
$repository = new DoctrineAppearanceRevisionRepository($em);
$a = $fixture['a']; $b = $fixture['b'];
$current = static fn (): array => json_decode($db->fetchOne('SELECT theme_settings FROM stores WHERE id=:id', ['id' => $a['store']]), true, flags: JSON_THROW_ON_ERROR);
$check = static function (bool $value, string $message): void { if (!$value) throw new RuntimeException($message); };
$initial = $current(); $version = AppearanceVersion::token($initial);
$repository->save($a['store'], $a['tenant'], $version, ['hero_title' => 'Draft one'], 'draft');
$check($current()['hero_title'] === $initial['hero_title'], 'Autosave published');
$check($current()['appearance_draft']['hero_title'] === 'Draft one', 'Draft not saved');
$list = $repository->list($a['store'], $a['tenant']); $check(count($list) === 2, 'Baseline not recorded');
try { $repository->save($a['store'], $a['tenant'], $version, ['hero_title' => 'Stale'], 'publish'); throw new RuntimeException('Stale publish accepted'); } catch (AppearanceConflict) {}
$check($repository->find($b['store'], $b['tenant'], $list[0]['id']) === null, 'Foreign revision read');
$check($repository->find($a['store'], $b['tenant'], $list[0]['id']) === null, 'Foreign tenant read');
$check($repository->find($a['store'], $a['tenant'], 'not-a-uuid') === null, 'Invalid revision ID');
$repository->save($a['store'], $a['tenant'], AppearanceVersion::token($current()), ['hero_title' => 'Draft one'], 'draft');
$check(count($repository->list($a['store'], $a['tenant'])) === 2, 'Identical draft created a new version');
for ($i = 0; $i < 35; ++$i) $repository->save($a['store'], $a['tenant'], AppearanceVersion::token($current()), ['hero_title' => 'Draft '.$i], 'draft');
$check(count($repository->list($a['store'], $a['tenant'])) === 30, 'Retention exceeded');
$check($current()['hero_title'] === $initial['hero_title'], 'Draft history published');
$repository->save($a['store'], $a['tenant'], AppearanceVersion::token($current()), ['hero_title' => 'Published from draft'], 'publish');
$check($current()['hero_title'] === 'Published from draft' && !isset($current()['appearance_draft']), 'Explicit publication failed');
$check(count($repository->list($a['store'], $a['tenant'])) === 30, 'Publish retention exceeded');
$oldDraft = ['hero_title' => 'Published B', 'appearance_draft' => ['hero_title' => 'Existing old draft']];
$db->executeStatement('UPDATE stores SET theme_settings=CAST(:theme AS jsonb) WHERE id=:id', ['theme' => json_encode($oldDraft, JSON_THROW_ON_ERROR), 'id' => $b['store']]);
$repository->save($b['store'], $b['tenant'], AppearanceVersion::token($oldDraft), ['hero_title' => 'New draft'], 'draft');
$bItems = $repository->list($b['store'], $b['tenant']);
$check(count($bItems) === 3, 'Pre-existing draft was not retained');
$themes = array_map(static fn (array $row): array => $repository->find($b['store'], $b['tenant'], $row['id']), $bItems);
$check(in_array(['hero_title' => 'Existing old draft'], $themes, true), 'Old draft missing from history');

$before = json_decode($db->fetchOne('SELECT theme_settings FROM stores WHERE id=:id',['id'=>$b['store']]),true,flags:JSON_THROW_ON_ERROR);
$repository->autosave($b['store'],$b['tenant'],AppearanceVersion::token($before),['hero_title'=>'Autosaved before template replacement']);
$before = json_decode($db->fetchOne('SELECT theme_settings FROM stores WHERE id=:id',['id'=>$b['store']]),true,flags:JSON_THROW_ON_ERROR);
$repository->save($b['store'],$b['tenant'],AppearanceVersion::token($before),['hero_title'=>'Original template restored'],'draft');
$themes = array_map(static fn(array $row):array=>$repository->find($b['store'],$b['tenant'],$row['id']),$repository->list($b['store'],$b['tenant']));
$check(in_array(['hero_title'=>'Autosaved before template replacement'],$themes,true),'Previous autosave not promoted to visible recovery history');
$check(in_array(['hero_title'=>'Original template restored'],$themes,true),'Replacement missing from history');
echo "PASS synthetic revisions: baseline, draft-only save, stale publish guard, no-op, 30-version retention, store/tenant isolation, previous-autosave recovery and explicit publication\n";
