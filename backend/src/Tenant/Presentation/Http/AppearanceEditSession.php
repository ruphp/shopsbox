<?php

declare(strict_types=1);

namespace App\Tenant\Presentation\Http;

use App\Tenant\Application\Exception\AppearanceConflict;
use App\Tenant\Application\Service\AppearanceVersion;
use Symfony\Component\HttpFoundation\Session\SessionInterface;

final class AppearanceEditSession
{
    private const KEY = 'shopsbox_appearance_edits';

    public function begin(SessionInterface $session, string $storeId, string $tenantId, array $theme): string
    {
        $edits = array_filter($session->get(self::KEY, []), static fn (array $edit): bool => $edit['created'] > time() - 21600);
        $edits = array_slice($edits, -7, null, true);
        $token = bin2hex(random_bytes(24));
        $edits[$token] = [
            'store' => $storeId, 'tenant' => $tenantId, 'created' => time(),
            'draft' => is_array($theme['appearance_draft'] ?? null) ? $theme['appearance_draft'] : null,
            'version' => AppearanceVersion::token($theme), 'revisions' => [], 'autosaved' => false,
        ];
        $session->set(self::KEY, $edits);
        return $token;
    }

    public function get(SessionInterface $session, string $token, string $storeId, string $tenantId): array
    {
        $edit = $session->get(self::KEY, [])[$token] ?? null;
        if (!is_array($edit) || $edit['store'] !== $storeId || $edit['tenant'] !== $tenantId || $edit['created'] <= time() - 21600) {
            throw new AppearanceConflict();
        }
        return $edit;
    }

    public function saved(SessionInterface $session, string $token, string $version, ?string $revisionId): void
    {
        $edits = $session->get(self::KEY, []);
        if (!isset($edits[$token])) throw new AppearanceConflict();
        $edits[$token]['version'] = $version;
        $edits[$token]['autosaved'] = true;
        if ($revisionId !== null) $edits[$token]['revisions'] = array_slice([...$edits[$token]['revisions'], $revisionId], -30);
        $session->set(self::KEY, $edits);
    }

    public function forget(SessionInterface $session, string $token): void
    {
        $edits = $session->get(self::KEY, []);
        unset($edits[$token]);
        $session->set(self::KEY, $edits);
    }
}
