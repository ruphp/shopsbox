<?php

declare(strict_types=1);

namespace App\System\Presentation\Http\Controller;

use App\System\Application\Service\OwnerHelpEvent;
use App\System\Application\Service\OwnerHelpPages;
use App\System\Application\Service\OwnerHelpProgress;
use App\System\Infrastructure\OwnerHelpHistoryFailure;
use App\System\Infrastructure\OwnerHelpIdentity;
use App\System\Infrastructure\SiteWidgetHelpHistory;
use App\Tenant\Application\Exception\StoreSettingsAccessDenied;
use App\Tenant\Application\UseCase\ShowStoreSettingsUseCase;
use InvalidArgumentException;
use JsonException;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Csrf\CsrfToken;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;

final readonly class OwnerHelpHistoryController
{
    public function __construct(private ShowStoreSettingsUseCase $settings, private OwnerHelpIdentity $identity, private OwnerHelpPages $pages, private SiteWidgetHelpHistory $history, private OwnerHelpEvent $events, private OwnerHelpProgress $progress, private CsrfTokenManagerInterface $csrf)
    {
    }

    #[Route('/owner/help/progress', name: 'owner_help_progress', methods: ['GET'])]
    public function read(Request $request): JsonResponse
    {
        $identity = $this->actor($request); if ($identity instanceof JsonResponse) return $identity;
        $query = $request->query->all();
        if (array_keys($query) !== ['pathname'] || !is_string($query['pathname']) || !isset(OwnerHelpPages::TARGETS[$query['pathname']])) return $this->response(['error' => 'Этот раздел истории недоступен.'], 400);
        try { return $this->response($this->history->read($query['pathname'], $identity)); }
        catch (\RuntimeException) { return $this->response(['error' => 'История помощи временно недоступна.'], 503); }
    }

    #[Route('/owner/help/events', name: 'owner_help_events', methods: ['POST'])]
    public function record(Request $request): JsonResponse
    {
        $identity = $this->actor($request); if ($identity instanceof JsonResponse) return $identity;
        if (!$this->csrf->isTokenValid(new CsrfToken('owner-help-events', $request->headers->get('X-CSRF-Token', '')))) return $this->response(['error' => 'Обновите страницу перед сохранением истории.'], 403);
        $context = $request->headers->get('X-ShopsBox-Help-Context', '');
        if (!hash_equals($this->progress->contextKey($this->pages->publicKey(), $identity), $context)) return $this->response(['error' => 'Учётная запись изменилась. Обновите страницу.', 'code' => 'context_changed'], 409);
        if ($request->query->count() !== 0 || $request->getContentTypeFormat() !== 'json') return $this->response(['error' => 'Неверный формат события помощи.'], 400);
        try { return $this->response($this->history->record($this->events->parse($request->getContent()), $identity)); }
        catch (InvalidArgumentException|JsonException) { return $this->response(['error' => 'Неверное событие помощи.'], 400); }
        catch (OwnerHelpHistoryFailure $failure) { return $this->response(['error' => $failure->status === 409 ? 'История обновилась. Загрузите её заново.' : 'Не удалось сохранить историю помощи.', 'code' => $failure->status === 409 ? 'conflict' : 'unavailable'], $failure->status); }
        catch (\RuntimeException) { return $this->response(['error' => 'Не удалось сохранить историю помощи.'], 503); }
    }

    private function actor(Request $request): array|JsonResponse
    {
        $email = $request->hasSession() ? $request->getSession()->get('shopsbox_auth_email') : null;
        if (!is_string($email) || $email === '') return $this->response(['error' => 'Войдите в кабинет, чтобы открыть историю помощи.'], 401);
        try { $settings = $this->settings->execute($email); }
        catch (StoreSettingsAccessDenied) { return $this->response(['error' => 'История доступна владельцу магазина.'], 403); }
        $identity = $this->identity->resolve($email, $settings);
        if ($identity === null) return $this->response(['error' => 'Учётная запись магазина недоступна.'], 403);
        if (!$this->pages->historyEnabled()) return $this->response(['error' => 'История помощи пока не подключена.'], 404);
        return $identity;
    }

    private function response(array $data, int $status = 200): JsonResponse
    {
        $response = new JsonResponse($data, $status, ['Cache-Control' => 'private, no-store, max-age=0', 'X-Robots-Tag' => 'noindex, nofollow, noarchive', 'Referrer-Policy' => 'no-referrer', 'Vary' => 'Cookie', 'X-Content-Type-Options' => 'nosniff']);
        $response->setEncodingOptions(JsonResponse::DEFAULT_ENCODING_OPTIONS | JSON_UNESCAPED_UNICODE);
        return $response;
    }
}
