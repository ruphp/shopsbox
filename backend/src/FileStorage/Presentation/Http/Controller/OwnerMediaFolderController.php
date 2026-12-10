<?php

declare(strict_types=1);

namespace App\FileStorage\Presentation\Http\Controller;

use App\FileStorage\Application\Contracts\MediaFolderRepository;
use App\FileStorage\Application\MediaFolderRules;
use App\Tenant\Application\Exception\StoreSettingsAccessDenied;
use App\Tenant\Application\UseCase\ShowStoreSettingsUseCase;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Csrf\CsrfToken;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;

final readonly class OwnerMediaFolderController
{
    public function __construct(private ShowStoreSettingsUseCase $stores, private MediaFolderRepository $folders, private CsrfTokenManagerInterface $tokens) {}

    #[Route('/owner/media/folders', name: 'owner_media_folder_create', methods: ['POST'], defaults: ['operation' => 'create'])]
    #[Route('/owner/media/folders/{id}', name: 'owner_media_folder_manage', methods: ['POST'], defaults: ['operation' => 'manage'])]
    #[Route('/owner/media/{fileId}/folder', name: 'owner_media_folder_move', methods: ['POST'], defaults: ['operation' => 'move'])]
    public function handle(Request $request, string $operation, ?string $id = null, ?string $fileId = null): Response
    {
        $json = str_contains($request->headers->get('Accept', ''), 'application/json');
        $email = $request->getSession()->get('shopsbox_auth_email');
        if (!is_string($email) || $email === '') return $json ? $this->json(['error' => 'Сессия завершена. Войдите снова.'], 401) : new RedirectResponse('/auth/login', 303);
        try { $store = $this->stores->execute($email); }
        catch (StoreSettingsAccessDenied) { return $json ? $this->json(['error' => 'Медиатека магазина недоступна.'], 403) : new Response('Медиатека магазина недоступна.', 403); }
        if ($json && $request->headers->get('X-ShopsBox-Store') !== $store->storeId) return $this->json(['error' => 'Магазин изменился. Обновите редактор.'], 409);
        if (!$this->tokens->isTokenValid(new CsrfToken('owner_media', $request->request->getString('_token')))) return $json ? $this->json(['error' => 'Обновите страницу перед изменением папок.'], 403) : new Response('Обновите страницу перед изменением папок.', 403);
        $type = 'image'; $selected = '';
        try {
            $type = MediaFolderRules::type($request->request->getString('type', 'image'));
            if ($request->request->getString('parent_id') !== '') throw new \InvalidArgumentException('Вложенные папки не поддерживаются.');
            if ($operation === 'create') {
                $folder = $this->folders->create($store->storeId, $store->tenantId, $type, $request->request->getString('name')); $selected = $folder['id'];
                $message = 'Папка создана.';
            } elseif ($operation === 'manage') {
                $folder = $this->folders->find($store->storeId, $store->tenantId, (string) $id);
                if (!$folder || $folder['media_type'] !== $type) throw new \InvalidArgumentException('Папка недоступна.');
                $selected = $folder['id']; $revision = $request->request->getString('revision');
                if ($request->request->getString('action') === 'rename') { $this->folders->rename($store->storeId, $store->tenantId, $selected, $revision, $request->request->getString('name')); $message = 'Папка переименована.'; }
                elseif ($request->request->getString('action') === 'delete') { $this->folders->delete($store->storeId, $store->tenantId, $selected, $revision); $selected = 'none'; $message = 'Папка удалена. Файлы остались в медиатеке без папки.'; }
                else throw new \InvalidArgumentException('Неизвестное действие с папкой.');
            } else {
                $this->folders->move($store->storeId, $store->tenantId, (string) $fileId, $request->request->getString('folder_id'), $type);
                $return = $request->request->getString('return_folder');
                if ($return === 'none' || ($return !== '' && ($this->folders->find($store->storeId, $store->tenantId, $return)['media_type'] ?? '') === $type)) $selected = $return;
                $message = 'Файл перемещён. Его адрес не изменился.';
            }
            if ($json) return $this->json(['folder' => $operation === 'create' ? $folder : null, 'folders' => $this->folders->listing($store->storeId, $store->tenantId, $type)], $operation === 'create' ? 201 : 200);
            $request->getSession()->getFlashBag()->add('media_folder_success', $message);
        } catch (\InvalidArgumentException $error) { if ($json) return $this->json(['error' => $error->getMessage()], 422); $request->getSession()->getFlashBag()->add('media_folder_error', $error->getMessage()); }
        return new RedirectResponse('/owner/media?'.http_build_query(['type' => $type, 'folder' => $selected]), 303);
    }

    private function json(array $data, int $status): JsonResponse
    {
        return new JsonResponse($data, $status, ['Cache-Control' => 'private, no-store', 'X-Robots-Tag' => 'noindex, nofollow, noarchive']);
    }
}
