<?php

declare(strict_types=1);

namespace App\Tests\Tenant\Presentation\Http;

use App\Tenant\Application\Exception\AppearanceConflict;
use App\Tenant\Application\Service\AppearanceVersion;
use App\Tenant\Presentation\Http\AppearanceEditSession;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;

final class AppearanceEditSessionTest extends TestCase
{
    public function testAutosaveKeepsTheEntryDraftAndTracksOnlyItsOwnRevisions(): void
    {
        $session = new Session(new MockArraySessionStorage());
        $edits = new AppearanceEditSession();
        $theme = ['hero_title' => 'Published', 'appearance_draft' => ['hero_title' => 'Manual draft']];
        $token = $edits->begin($session, 'store', 'tenant', $theme);
        $other = $edits->begin($session, 'store', 'tenant', $theme);
        $edits->saved($session, $token, 'new-version', 'auto-1');
        $record = $edits->get($session, $token, 'store', 'tenant');
        self::assertSame($theme['appearance_draft'], $record['draft']);
        self::assertSame('new-version', $record['version']);
        self::assertSame(['auto-1'], $record['revisions']);
        self::assertTrue($record['autosaved']);
        self::assertFalse($edits->get($session, $other, 'store', 'tenant')['autosaved']);
        self::assertSame(AppearanceVersion::token($theme), $edits->get($session, $other, 'store', 'tenant')['version']);
    }

    public function testForeignScopeAndUnknownTokensAreRejected(): void
    {
        $session = new Session(new MockArraySessionStorage());
        $edits = new AppearanceEditSession();
        $token = $edits->begin($session, 'store', 'tenant', []);
        foreach ([[$token, 'other', 'tenant'], [$token, 'store', 'other'], ['missing', 'store', 'tenant']] as $scope) {
            try { $edits->get($session, ...$scope); self::fail('Foreign token accepted'); }
            catch (AppearanceConflict) { self::assertTrue(true); }
        }
    }

    public function testManualSaveEndsOnlyThatEditingSession(): void
    {
        $session = new Session(new MockArraySessionStorage());
        $edits = new AppearanceEditSession();
        $token = $edits->begin($session, 'store', 'tenant', []);
        $other = $edits->begin($session, 'store', 'tenant', []);
        $edits->forget($session, $token);
        self::assertNull($edits->get($session, $other, 'store', 'tenant')['draft']);
        $this->expectException(AppearanceConflict::class);
        $edits->get($session, $token, 'store', 'tenant');
    }

    public function testTabRecordsAreBounded(): void
    {
        $session = new Session(new MockArraySessionStorage());
        $edits = new AppearanceEditSession();
        $first = $edits->begin($session, 'store', 'tenant', []);
        for ($i = 0; $i < 8; ++$i) $last = $edits->begin($session, 'store', 'tenant', []);
        self::assertFalse($edits->get($session, $last, 'store', 'tenant')['autosaved']);
        $this->expectException(AppearanceConflict::class);
        $edits->get($session, $first, 'store', 'tenant');
    }
}
