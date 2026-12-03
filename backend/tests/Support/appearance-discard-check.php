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
$check = static function (bool $ok, string $message): void { if (!$ok) throw new RuntimeException($message); };
$published = $current();
$repository->save($a['store'], $a['tenant'], AppearanceVersion::token($published), ['hero_title' => 'Manual baseline'], 'draft');
$baseline = $current()['appearance_draft'];
$history = $repository->list($a['store'], $a['tenant']);
$ids = [];
for ($i = 0; $i < 35; ++$i) $ids[] = $repository->autosave($a['store'], $a['tenant'], AppearanceVersion::token($current()), ['hero_title' => 'Recovery '.$i]);
$check($repository->list($a['store'], $a['tenant']) === $history, 'Autosaves evicted manual history');
$check($repository->find($a['store'], $a['tenant'], $ids[34]) === null, 'Recovery snapshot can be opened as saved history');
try { $repository->discardDraft($a['store'], $b['tenant'], AppearanceVersion::token($current()), $baseline, $ids); throw new RuntimeException('Foreign discard accepted'); } catch (AppearanceConflict) {}
$repository->discardDraft($a['store'], $a['tenant'], AppearanceVersion::token($current()), $baseline, $ids);
$restored = $current(); unset($restored['appearance_draft']);
$check(AppearanceVersion::token($restored) === AppearanceVersion::token($published), 'Discard changed published theme');
$check($current()['appearance_draft'] === $baseline, 'Earlier manual draft not restored');
$check((int) $db->fetchOne("SELECT count(*) FROM store_appearance_revisions WHERE store_id=:store AND action='autosave'", ['store' => $a['store']]) === 0, 'Discard left session recovery data');
$id = $repository->autosave($a['store'], $a['tenant'], AppearanceVersion::token($current()), ['hero_title' => 'Tab one']);
$version = AppearanceVersion::token($current());
$repository->save($a['store'], $a['tenant'], $version, ['hero_title' => 'Other tab published'], 'publish');
try { $repository->discardDraft($a['store'], $a['tenant'], $version, $baseline, [$id]); throw new RuntimeException('Stale discard accepted'); } catch (AppearanceConflict) {}
$check($current() === ['hero_title' => 'Other tab published'], 'Discard overwrote other tab');
$id = $repository->autosave($a['store'], $a['tenant'], AppearanceVersion::token($current()), ['hero_title' => 'Unsaved draft']);
$repository->discardDraft($a['store'], $a['tenant'], AppearanceVersion::token($current()), null, [$id]);
$check(!isset($current()['appearance_draft']), 'Discard created a draft where none existed');
$repository->autosave($a['store'], $a['tenant'], AppearanceVersion::token($current()), ['hero_title' => 'Explicitly kept']);
$repository->save($a['store'], $a['tenant'], AppearanceVersion::token($current()), ['hero_title' => 'Explicitly kept'], 'draft');
$check($repository->list($a['store'], $a['tenant'])[0]['action'] === 'draft', 'Explicit save after autosave missing from history');
echo "PASS session discard: manual baseline retained, recovery removed, published theme untouched, tenant isolation, stale rollback blocked, separate retention\n";
