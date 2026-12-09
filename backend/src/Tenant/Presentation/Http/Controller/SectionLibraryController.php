<?php

declare(strict_types=1);

namespace App\Tenant\Presentation\Http\Controller;

use App\Tenant\Application\Contracts\SectionLibraryRepository;
use App\Tenant\Application\Exception\SectionLibraryConflict;
use App\Tenant\Application\Exception\StoreSettingsAccessDenied;
use App\Tenant\Application\Service\MerchantPageLayout;
use App\Tenant\Application\Service\SectionLibraryNormalizer;
use App\Tenant\Application\UseCase\ShowStoreSettingsUseCase;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Csrf\CsrfToken;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;

#[Route('/owner/store/section-library')]
final readonly class SectionLibraryController
{
    public function __construct(private ShowStoreSettingsUseCase $stores, private SectionLibraryRepository $library, private SectionLibraryNormalizer $normalizer, private CsrfTokenManagerInterface $tokens) {}
    #[Route('', name: 'owner_section_library', methods: ['GET', 'POST'])]
    #[Route('/{id}', name: 'owner_section_library_item', requirements: ['id' => '[a-zA-Z0-9-]+'], methods: ['GET', 'POST'])]
    public function handle(Request $request, ?string $id = null): JsonResponse
    {
        $email = $request->getSession()->get('shopsbox_auth_email');
        try {
            if (!is_string($email) || $email === '') return $this->response(['error' => 'Сессия завершена. Войдите снова.'], 401);
            $store = $this->stores->execute($email);
            if ($request->isMethod('GET') && $id === null && $request->query->get('catalog') === 'ready') return $this->response(\App\Tenant\Application\Service\LandingSectionPresets::catalog());
            if ($request->isMethod('POST')) {
                if (!$this->tokens->isTokenValid(new CsrfToken('section_library', $request->request->getString('_token')))) return $this->response(['error' => 'Обновите страницу перед продолжением.'], 403);
                $action = $request->request->getString('action', 'create');
                if ($id === null && $action === 'create') {
                    $section = MerchantPageLayout::decode($request->request->getString('section'));
                    $item = $this->library->create($store->storeId, $store->tenantId, SectionLibraryNormalizer::name($request->request->getString('name')), $this->normalizer->normalize($store, $section));
                    unset($item['section']);
                    return $this->response($item, 201);
                }
                if ($id !== null && $action === 'rename') $this->library->rename($store->storeId, $store->tenantId, $id, $request->request->getString('revision'), SectionLibraryNormalizer::name($request->request->getString('name')));
                elseif ($id !== null && $action === 'delete') $this->library->delete($store->storeId, $store->tenantId, $id, $request->request->getString('revision'));
                else throw new \InvalidArgumentException('Неизвестное действие с библиотекой секций.');
                return $this->response(['result' => $action]);
            }
            if ($id === null) return $this->response(['items' => $this->library->listing($store->storeId, $store->tenantId)]);
            $item = $this->library->find($store->storeId, $store->tenantId, $id);
            if ($item === null) return $this->response(['error' => 'Секция не найдена.'], 404);
            $item['section'] = $this->normalizer->normalize($store, $item['section']); $item['version'] = 1;
            return $this->response($item);
        } catch (StoreSettingsAccessDenied) { return $this->response(['error' => 'Библиотека магазина недоступна.'], 403); }
        catch (SectionLibraryConflict $error) { return $this->response(['error' => $error->getMessage()], 409); }
        catch (\InvalidArgumentException $error) { return $this->response(['error' => $error->getMessage()], 422); }
    }
    private function response(array $data, int $status = 200): JsonResponse { return new JsonResponse($data, $status, ['Cache-Control' => 'private, no-store, max-age=0', 'X-Robots-Tag' => 'noindex, nofollow, noarchive', 'Referrer-Policy' => 'no-referrer']); }
}
