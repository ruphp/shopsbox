<?php

declare(strict_types=1);

namespace App\FileStorage\Presentation\Http\Controller;

use App\FileStorage\Application\SystemMediaCatalog;
use App\FileStorage\Application\Contracts\MediaFolderRepository;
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
        private MediaFolderRepository $folders,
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
                $folderId = $request->request->getString('folder_id');
                if ($folderId !== '' && !\Symfony\Component\Uid\Uuid::isValid($folderId)) throw new InvalidArgumentException('Папка изображений недоступна.');
                if ($folderId !== '' && ($this->folders->find($settings->storeId, $settings->tenantId, $folderId)['media_type'] ?? '') !== 'image') throw new InvalidArgumentException('Папка изображений недоступна.');
                $item = $this->uploadMediaFile->execute($email, $file->getClientOriginalName(), (string) $file->getMimeType(), $file->getSize(), is_string($contents) ? $contents : '');
                if ($folderId !== '') {
                    try { $this->folders->move($settings->storeId, $settings->tenantId, $item->id, $folderId, 'image'); }
                    catch (InvalidArgumentException) { $folderId = ''; }
                }
                return $this->pickerResponse(['item' => $this->pickerItem($item) + ['folder_id' => $folderId ?: null]], 201);
            }
            $library = $this->listMediaLibrary->execute($email, 'image');
            $system = $this->systemMediaCatalog->browserCatalog();
            $systemIndex = array_column($system['items'], null, 'id');
            $folders = $this->folders->listing($settings->storeId, $settings->tenantId, 'image');
            $demoProducts = $settings->themeSettings['starter_product_ids'] ?? [];
            foreach ($folders as &$folder) $folder['demo'] = in_array($folder['product_id'] ?? null, $demoProducts, true);
            unset($folder);
            $items = array_map(function(StoreMediaFileView $file) use ($systemIndex): array { $item=$this->pickerItem($file);$original=$systemIndex[$item['system_reference'] ?? $file->id] ?? [];return $item+['folder_id'=>$file->folderId,'system_category'=>$original['system_category'] ?? 'images','system_folder'=>$original['system_folder'] ?? null]; }, array_merge($library->files,$this->systemMediaCatalog->bannerImages()));
            return $this->pickerResponse(['items'=>array_merge($items,$system['items']),'folders'=>$folders,'system_folders'=>$system['folders']]);
        } catch (StoreSettingsAccessDenied) { return $this->pickerResponse(['error' => 'Медиатека магазина недоступна.'], 403); }
        catch (InvalidArgumentException $error) { return $this->pickerResponse(['error' => $error->getMessage()], 422); }
        catch (\RuntimeException) { return $this->pickerResponse(['error' => 'Хранилище недоступно. Проверьте медиатеку перед повторной загрузкой.'], 503); }
    }

    private function pickerItem(StoreMediaFileView $file): array
    {
        $shared = str_starts_with($file->id, 'system-') || str_starts_with($file->key, 'system-kit/') || str_starts_with($file->key, 'system-starter/');
        $reference = null;
        if (preg_match('~^system-kit/[^/]+/([a-z0-9-]+)/([a-z0-9-]+\.webp)$~D', $file->key, $matches)) $reference='system-kit:'.$matches[1].':'.$matches[2];
        return ['id' => $file->id, 'url' => $file->publicUrl, 'label' => $file->originalName ?: $file->key, 'size' => $file->size, 'source' => $shared ? 'shared' : 'uploads', 'system_reference'=>$reference, 'legacy'=>str_starts_with($file->id, 'system-banner:')];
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
            $settings = $this->showStoreSettings->execute($email);
            $folderId = $request->request->getString('folder_id');
            if ($folderId !== '' && ($this->folders->find($settings->storeId, $settings->tenantId, $folderId)['media_type'] ?? '') !== 'image') throw new InvalidArgumentException('Папка недоступна.');
            $contents = file_get_contents($file->getPathname());
            $uploaded = $this->uploadMediaFile->execute($email, $file->getClientOriginalName(), (string) $file->getMimeType(), $file->getSize(), is_string($contents) ? $contents : '');
            if ($folderId !== '') {
                try { $this->folders->move($settings->storeId, $settings->tenantId, $uploaded->id, $folderId, 'image'); }
                catch (InvalidArgumentException) { $folderId = ''; }
            }
        } catch (InvalidArgumentException) { return new RedirectResponse('/owner/media?error=file'); }
        catch (StoreSettingsAccessDenied) { return new Response('Медиатека магазина недоступна.', 403); }
        return new RedirectResponse('/owner/media?'.http_build_query(['notice' => 'uploaded', 'type' => $folderId !== '' ? 'image' : '', 'folder' => $folderId]));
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
        $legacy = ['banners'=>'shared:banners','icons'=>'shared:icons','avatars'=>'shared:people'];
        if (isset($legacy[$request->query->getString('type')])) return new RedirectResponse('/owner/media?'.http_build_query(['type'=>'system','path'=>$legacy[$request->query->getString('type')]]));
        $ownerEmail = $this->ownerEmail($request);
        if ($ownerEmail === null) {
            return new RedirectResponse('/auth/login');
        }

        try {
            $settings = $this->showStoreSettings->execute($ownerEmail);
            $library = $this->listMediaLibrary->execute($ownerEmail, $request->query->getString('type'));
            $system = $this->systemMediaCatalog->browserCatalog();
            $systemPath = $request->query->getString('path','shared:root');
            $systemFolder = array_column($system['folders'],null,'id')[$systemPath] ?? null;
            if ($request->query->getString('type') === 'system' && !$systemFolder) return new Response('Папка не найдена.',404);
            $type = $request->query->getString('type'); $folders = []; $currentFolder = null; $folder = '';
            $privateFiles = array_values(array_filter($library->files, fn(StoreMediaFileView $file):bool=>$this->pickerItem($file)['source']==='uploads'));
            if (in_array($type, ['', 'image', 'document', 'video'], true)) {
                $folderType=$type ?: 'image';
                $folders = $this->folders->listing($settings->storeId, $settings->tenantId, $folderType); $folder = $request->query->getString('folder');
                $demoProducts=$settings->themeSettings['starter_product_ids'] ?? [];
                $privateFolders=array_unique(array_filter(array_map(static fn(StoreMediaFileView $file)=>$file->folderId,$privateFiles)));
                $folders=array_values(array_filter($folders,static fn(array $row):bool=>!in_array($row['product_id'] ?? null,$demoProducts,true)||in_array($row['id'],$privateFolders,true)));
                if ($folder !== '' && $folder !== 'none') {
                    $currentFolder = $this->folders->find($settings->storeId, $settings->tenantId, $folder);
                    if (!$currentFolder || $currentFolder['media_type'] !== $folderType) return new Response('Папка не найдена.', 404);
                }
            }
            $visibleFiles = array_values(array_filter($privateFiles, static fn(StoreMediaFileView $file):bool=>($folder===''||$folder==='none')?$file->folderId===null:$file->folderId===$folder));
            $foldersByType = [];
            foreach (['image', 'video', 'document'] as $kind) $foldersByType[$kind] = $kind === $type ? $folders : $this->folders->listing($settings->storeId, $settings->tenantId, $kind);
        } catch (StoreSettingsAccessDenied $exception) {
            return new Response($exception->getMessage(), Response::HTTP_FORBIDDEN);
        }

        return new Response($this->twig->render('tenant/media_library.html.twig', [
            'settings' => $settings,
            'library' => $library,
            'currentType' => $request->query->getString('type'),
            'systemMediaGroups' => $this->systemMediaCatalog->groups(),
            'systemBrowser'=>$system,'systemPath'=>$systemPath,'systemFolder'=>$systemFolder,
            'folders' => $folders, 'currentFolder' => $currentFolder, 'folderFilter' => $folder, 'visibleFiles' => $visibleFiles,
            'foldersByType' => $foldersByType, 'visibleTotalSize' => array_sum(array_map(static fn (StoreMediaFileView $file): int => $file->size, $visibleFiles)),
        ]));
    }

    private function ownerEmail(Request $request): ?string
    {
        $email = $request->getSession()->get('shopsbox_auth_email');

        return is_string($email) && $email !== '' ? $email : null;
    }
}
