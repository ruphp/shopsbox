<?php

declare(strict_types=1);

namespace App\Tests\System\Presentation\Http\Controller;

use App\System\Application\Service\OwnerHelpCatalog;
use App\System\Application\Service\OwnerHelpEvent;
use App\System\Application\Service\OwnerHelpPages;
use App\System\Application\Service\OwnerHelpProgress;
use App\System\Infrastructure\OwnerHelpIdentity;
use App\System\Infrastructure\SiteWidgetHelpCatalog;
use App\System\Infrastructure\SiteWidgetHelpHistory;
use App\System\Presentation\Http\Controller\OwnerHelpHistoryController;
use App\Tenant\Application\Contracts\StoreRepository;
use App\Tenant\Application\UseCase\ShowStoreSettingsUseCase;
use App\Tests\System\Application\Service\OwnerHelpEventTest;
use App\Tests\System\Application\Service\OwnerHelpProgressTest;
use App\Tests\System\Infrastructure\OwnerHelpIdentityTest;
use Doctrine\DBAL\Connection;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;

final class OwnerHelpHistoryControllerTest extends TestCase
{
    public function testGuestAndMissingOwnerRoleNeverResolveHistory(): void
    {
        $controller = $this->controller(false);
        self::assertSame(401, $controller->read(Request::create('/owner/help/progress?pathname=/owner'))->getStatusCode());
        self::assertSame(403, $controller->read($this->request())->getStatusCode());
    }

    public function testCsrfAndStaleActorGuardsRunBeforeParsingOrSendingEvents(): void
    {
        $request = $this->request('POST'); $request->headers->set('X-CSRF-Token', 'bad');
        self::assertSame(403, $this->controller(true, false)->record($request)->getStatusCode());
        $request->headers->set('X-CSRF-Token', 'valid'); $request->headers->set('X-ShopsBox-Help-Context', str_repeat('a', 64));
        $response = $this->controller(true)->record($request);
        self::assertSame(409, $response->getStatusCode()); self::assertSame('context_changed', json_decode($response->getContent(), true)['code']);
        self::assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
        self::assertSame('no-referrer', $response->headers->get('Referrer-Policy'));
    }

    public function testCallerCannotChooseActorContextOrUpstreamParameters(): void
    {
        $controller = $this->controller(true);
        $event = OwnerHelpEventTest::event(); $event['userId'] = OwnerHelpProgressTest::STORE;
        self::assertSame(400, $controller->record($this->request('POST', $event))->getStatusCode());
        $event = OwnerHelpEventTest::event(); $event['storeId'] = OwnerHelpProgressTest::USER;
        self::assertSame(400, $controller->record($this->request('POST', $event))->getStatusCode());
        foreach (['pathname=/owner&userId=private', 'pathname=/owner?private', 'publicKey=14&pathname=/owner', 'pathname%5B%5D=/owner'] as $query) {
            $request = $this->request(); $request->query->replace([]); parse_str($query, $data); $request->query->replace($data);
            self::assertSame(400, $controller->read($request)->getStatusCode());
        }
    }

    public function testUnavailableCredentialReturnsExplicitErrorWithoutLocalSuccess(): void
    {
        $response = $this->controller(true)->read($this->request());
        self::assertSame(503, $response->getStatusCode());
        self::assertArrayNotHasKey('tours', json_decode($response->getContent(), true));
        self::assertStringNotContainsString('missing-test-file', $response->getContent());
    }

    private function controller(bool $owner, bool $csrfValid = true): OwnerHelpHistoryController
    {
        $stores = $this->createStub(StoreRepository::class); $stores->method('findSettingsByOwnerEmail')->willReturn($owner ? OwnerHelpIdentityTest::settings() : null);
        $connection = $this->createStub(Connection::class); $connection->method('fetchOne')->willReturn(OwnerHelpProgressTest::USER);
        $csrf = $this->createStub(CsrfTokenManagerInterface::class); $csrf->method('isTokenValid')->willReturn($csrfValid);
        $http = new MockHttpClient(static function (): never { self::fail('Rejected requests cannot contact provider.'); });
        $pages = new OwnerHelpPages(14, 0, true);
        $history = new SiteWidgetHelpHistory($http, $pages, new OwnerHelpProgress(), new SiteWidgetHelpCatalog($http, $pages, new OwnerHelpCatalog()), '/missing-test-file');
        return new OwnerHelpHistoryController(new ShowStoreSettingsUseCase($stores), new OwnerHelpIdentity($connection), $pages, $history, new OwnerHelpEvent(), new OwnerHelpProgress(), $csrf);
    }

    private function request(string $method = 'GET', ?array $event = null): Request
    {
        $request = Request::create($method === 'GET' ? '/owner/help/progress?pathname=/owner' : '/owner/help/events', $method, server: ['CONTENT_TYPE' => 'application/json'], content: json_encode($event ?? OwnerHelpEventTest::event()));
        $request->setSession(new Session(new MockArraySessionStorage())); $request->getSession()->set('shopsbox_auth_email', 'owner@example.test');
        $request->headers->set('X-CSRF-Token', 'valid'); $request->headers->set('X-ShopsBox-Help-Context', (new OwnerHelpProgress())->contextKey(14, OwnerHelpProgressTest::identity()));
        return $request;
    }
}
