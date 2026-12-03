<?php

declare(strict_types=1);

use App\Tenant\Application\Exception\SectionLibraryConflict;
use App\Tenant\Infrastructure\Persistence\Doctrine\Repository\DoctrineSectionLibraryRepository;

ob_start(); require __DIR__.'/page-layout-fixture.php';
$fixture = json_decode(ob_get_clean(), true, flags: JSON_THROW_ON_ERROR);
$library = new DoctrineSectionLibraryRepository($db); $a = $fixture['a']; $b = $fixture['b'];
$check = static function (bool $ok, string $message): void { if (!$ok) throw new RuntimeException($message); };
$column = ['id' => 'column-one', 'span' => 12, 'elements' => []];
$section = ['id' => 'section-one', 'rows' => [['id' => 'row-one', 'columns' => [$column]]]];
$first = $library->create($a['store'], $a['tenant'], 'One', $section);
$check($library->find($b['store'], $b['tenant'], $first['id']) === null, 'Foreign store read');
$check($library->find($a['store'], $b['tenant'], $first['id']) === null, 'Foreign tenant read');
$library->rename($a['store'], $a['tenant'], $first['id'], $first['revision'], 'Renamed');
try { $library->delete($a['store'], $a['tenant'], $first['id'], $first['revision']); throw new RuntimeException('Stale delete accepted'); } catch (SectionLibraryConflict) {}
try { $library->rename($b['store'], $b['tenant'], $first['id'], $first['revision'], 'Foreign'); throw new RuntimeException('Foreign write accepted'); } catch (SectionLibraryConflict) {}
for ($i = 1; $i < 50; ++$i) $library->create($a['store'], $a['tenant'], 'Item '.$i, $section);
$check(count($library->listing($a['store'], $a['tenant'])) === 50, 'Wrong cap');
try { $library->create($a['store'], $a['tenant'], 'Overflow', $section); throw new RuntimeException('Cap ignored'); } catch (InvalidArgumentException) {}
$fresh = $library->find($a['store'], $a['tenant'], $first['id']);
$library->delete($a['store'], $a['tenant'], $first['id'], $fresh['revision']);
$library->create($a['store'], $a['tenant'], 'Freed slot', $section);
$check($library->listing($b['store'], $b['tenant']) === [], 'Other store changed');
echo "PASS private library: scoped reads/writes, stale revision protection, 50-entry cap and explicit deletion\n";
