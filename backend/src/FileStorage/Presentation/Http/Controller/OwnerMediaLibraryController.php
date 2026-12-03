<?php

declare(strict_types=1);

namespace App\FileStorage\Presentation\Http\Controller;

use App\FileStorage\Application\SystemMediaCatalog;
use App\FileStorage\Application\UseCase\ListStoreMediaLibraryUseCase;
use App\FileStorage\Application\UseCase\UploadStoreMediaFileUseCase;
use App\FileStorage\Application\UseCase\DeleteStoreMediaFileUseCase;
use App\Tenant\Application\Exception\StoreSettingsAccessDenied;
use App\Tenant\Application\UseCase\ShowStoreSettingsUseCase;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\JsonResponse;
use App\FileStorage\Application\Dto\StoreMediaFileView;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\Routing\Attribute\Route;
use Twig\Environment;
use Symfony\Component\Security\Csrf\CsrfToken;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;
use InvalidArgumentException;

#[Route('/owner/media')]
final readonly class OwnerMediaLibraryController
{
    public function __construct(
        private Environment $twig,
        private ShowStoreSettingsUseCase $showStoreSettings,
        private ListStoreMediaLibraryUseCase $listMediaLibrary,
        private UploadStoreMediaFileUseCase $uploadMediaFile,
        private DeleteStoreMediaFileUseCase $deleteMediaFile,
        private CsrfTokenManagerInterface $csrfTokenManager,
        private SystemMediaCatalog $systemMediaCatalog,
    ) {
    }

    #[Route('/picker', name: 'owner_media_picker', methods: ['GET', 'POST'])]
    public function picker(Request $request): JsonResponse
    {
        $email = $this->ownerEmail($request);
        if ($email === null) return $this->pickerResponse(['error' => 'Сессия завершена. Войдите снова.'], 401);
        try {
            $settings = $this->showStoreSettings->execute($email);
            if ($request->headers->get('X-ShopsBox-Store') !== $settings->storeId) return $this->pickerResponse(['error' => 'Магазин изменился. Обновите редактор.'], 409);
            if ($request->isMethod('POST')) {
                if (!$this->csrfTokenManager->isTokenValid(new CsrfToken('owner_media', $request->request->getString('_token')))) return $this->pickerResponse(['error' => 'Обновите страницу перед загрузкой.'], 403);
                $file = $request->files->get('file');
                if (!$file instanceof UploadedFile || !$file->isValid()) throw new InvalidArgumentException('Выберите изображение размером до 5 МБ.');
                if ($file->getSize() <= 0 || $file->getSize() > 5_242_880) throw new InvalidArgumentException('Размер изображения должен быть от 1 байта до 5 МБ.');
                $contents = file_get_contents($file->getPathname());
                $item = $this->uploadMediaFile->execute($email, $file->getClientOriginalName(), (string) $file->getMimeType(), $file->getSize(), is_string($contents) ? $contents : '');
                return $this->pickerResponse(['item' => $this->pickerItem($item)], 201);
            }
            $library = $this->listMediaLibrary->execute($email, 'image');
            return $this->pickerResponse(['items' => array_map($this->pickerItem(...), $library->files)]);
        } catch (StoreSettingsAccessDenied) { return $this->pickerResponse(['error' => 'Медиатека магазина недоступна.'], 403); }
        catch (InvalidArgumentException $error) { return $this->pickerResponse(['error' => $error->getMessage()], 422); }
        catch (\RuntimeException) { return $this->pickerResponse(['error' => 'Хранилище недоступно. Проверьте медиатеку перед повторной загрузкой.'], 503); }
    }

    private function pickerItem(StoreMediaFileView $file): array
    {
        return ['id' => $file->id, 'url' => $file->publicUrl, 'label' => $file->originalName ?: $file->key];
    }

    private function pickerResponse(array $data, int $status = 200): JsonResponse
    {
        return new JsonResponse($data, $status, ['Cache-Control' => 'private, no-store, max-age=0', 'X-Robots-Tag' => 'noindex, nofollow, noarchive', 'Referrer-Policy' => 'no-referrer']);
    }

    #[Route('/upload', name: 'owner_media_upload', methods: ['POST'])]
    public function upload(Request $request): Response
    {
        $email = $this->ownerEmail($request);
        if ($email === null) { return new RedirectResponse('/auth/login'); }
        if (!$this->csrfTokenManager->isTokenValid(new CsrfToken('owner_media', $request->request->getString('_token')))) {
            return new RedirectResponse('/owner/media?error=stale');
        }
        $file = $request->files->get('file');
        if (!$file instanceof UploadedFile || !$file->isValid()) { return new RedirectResponse('/owner/media?error=file'); }
        try {
            $contents = file_get_contents($file->getPathname());
            $this->uploadMediaFile->execute($email, $file->getClientOriginalName(), (string) $file->getMimeType(), $file->getSize(), is_string($contents) ? $contents : '');
        } catch (InvalidArgumentException) { return new RedirectResponse('/owner/media?error=file'); }
        return new RedirectResponse('/owner/media?notice=uploaded');
    }

    #[Route('/{fileId}/delete', name: 'owner_media_delete', methods: ['POST'])]
    public function delete(Request $request, string $fileId): Response
    {
        $email = $this->ownerEmail($request);
        if ($email === null) { return new RedirectResponse('/auth/login'); }
        if (!$this->csrfTokenManager->isTokenValid(new CsrfToken('owner_media', $request->request->getString('_token')))) {
            return new RedirectResponse('/owner/media?error=stale');
        }
        return new RedirectResponse('/owner/media?'.($this->deleteMediaFile->execute($email, $fileId) ? 'notice=deleted' : 'error=used'));
    }

    #[Route('', name: 'owner_media_library', methods: ['GET'])]
    public function index(Request $request): Response
    {
        $ownerEmail = $this->ownerEmail($request);
        if ($ownerEmail === null) {
            return new RedirectResponse('/auth/login');
        }

        try {
            $settings = $this->showStoreSettings->execute($ownerEmail);
            $library = $this->listMediaLibrary->execute($ownerEmail, $request->query->getString('type'));
        } catch (StoreSettingsAccessDenied $exception) {
            return new Response($exception->getMessage(), Response::HTTP_FORBIDDEN);
        }

        return new Response($this->twig->render('tenant/media_library.html.twig', [
            'settings' => $settings,
            'library' => $library,
            'currentType' => $request->query->getString('type'),
            'systemMediaGroups' => $this->systemMediaCatalog->groups(),
        ]));
    }

    private function ownerEmail(Request $request): ?string
    {
        $email = $request->getSession()->get('shopsbox_auth_email');

        return is_string($email) && $email !== '' ? $email : null;
    }
}
