<?php

declare(strict_types=1);

namespace App\System\Presentation\Http\Controller;

use App\System\Application\Service\OwnerHelpPages;
use App\System\Infrastructure\SiteWidgetHelpCatalog;
use App\Tenant\Application\Exception\StoreSettingsAccessDenied;
use App\Tenant\Application\UseCase\ShowStoreSettingsUseCase;
use RuntimeException;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;

final readonly class OwnerHelpController
{
    public function __construct(private ShowStoreSettingsUseCase $settings, private OwnerHelpPages $pages, private SiteWidgetHelpCatalog $catalog)
    {
    }

    #[Route('/owner/help/catalog', name: 'owner_help_catalog', methods: ['GET'])]
    public function catalog(Request $request): JsonResponse
    {
        $email = $request->hasSession() ? $request->getSession()->get('shopsbox_auth_email') : null;
        if (!is_string($email) || $email === '') return $this->response(['error' => 'Войдите в кабинет, чтобы открыть помощь.'], 401);
        try { $this->settings->execute($email); }
        catch (StoreSettingsAccessDenied) { return $this->response(['error' => 'Помощь доступна владельцу магазина.'], 403); }
        if (!$this->pages->enabled()) return $this->response(['error' => 'Помощь пока не подключена.'], 404);
        $query = $request->query->all();
        if (array_keys($query) !== ['pathname'] || !is_string($query['pathname']) || !isset(OwnerHelpPages::TARGETS[$query['pathname']])) return $this->response(['error' => 'Этот раздел помощи недоступен.'], 400);
        try { return $this->response($this->catalog->fetch($query['pathname'])); }
        catch (RuntimeException) { return $this->response(['error' => 'Помощь временно недоступна. Повторите попытку позже.'], 503); }
    }

    private function response(array $data, int $status = 200): JsonResponse
    {
        $response = new JsonResponse($data, $status, ['Cache-Control' => 'private, no-store, max-age=0', 'X-Robots-Tag' => 'noindex, nofollow, noarchive', 'Referrer-Policy' => 'no-referrer', 'Vary' => 'Cookie', 'X-Content-Type-Options' => 'nosniff']);
        $response->setEncodingOptions(JsonResponse::DEFAULT_ENCODING_OPTIONS | JSON_UNESCAPED_UNICODE);
        return $response;
    }
}
