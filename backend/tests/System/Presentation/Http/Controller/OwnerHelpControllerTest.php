<?php

declare(strict_types=1);

namespace App\Tests\System\Presentation\Http\Controller;

use App\System\Application\Service\OwnerHelpCatalog;
use App\System\Application\Service\OwnerHelpPages;
use App\System\Infrastructure\SiteWidgetHelpCatalog;
use App\System\Presentation\Http\Controller\OwnerHelpController;
use App\Tenant\Application\Contracts\StoreRepository;
use App\Tenant\Application\Dto\StoreSettingsView;
use App\Tenant\Application\UseCase\ShowStoreSettingsUseCase;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;

final class OwnerHelpControllerTest extends TestCase
{
    public function testGuestAndUnassignedOwnerNeverContactSiteWidget(): void
    {
        foreach ([false, true] as $session) {
            $stores = $this->createMock(StoreRepository::class);
            $stores->expects($session ? self::once() : self::never())->method('findSettingsByOwnerEmail')->willReturn(null);
            $http = new MockHttpClient(static function (): never { self::fail('Guest upstream request.'); });
            $request = Request::create('/owner/help/catalog?pathname=/owner');
            if ($session) { $request->setSession(new Session(new MockArraySessionStorage())); $request->getSession()->set('shopsbox_auth_email', 'member@example.test'); }
            $pages = new OwnerHelpPages(31);
            $response = (new OwnerHelpController(new ShowStoreSettingsUseCase($stores), $pages, new SiteWidgetHelpCatalog($http, $pages, new OwnerHelpCatalog())))->catalog($request);
            self::assertSame($session ? 403 : 401, $response->getStatusCode()); self::assertSame(0, $http->getRequestsCount());
            self::assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
            self::assertSame('no-referrer', $response->headers->get('Referrer-Policy')); self::assertSame('Cookie', $response->headers->get('Vary'));
        }
    }

    public function testAuthorizedReadIsScopedAndUnexpectedBrowserParametersAreRejected(): void
    {
        $stores = $this->createStub(StoreRepository::class);
        $stores->method('findSettingsByOwnerEmail')->willReturn(new StoreSettingsView('tenant-id', 'store-id', 'Store', 'store', '', 'active', 'RUB', 'Asia/Yekaterinburg', null, null, null));
        $payload = ['version' => 1, 'pathname' => '/owner', 'categories' => [], 'articles' => [], 'hints' => [], 'tours' => []];
        $http = new MockHttpClient(new MockResponse(json_encode($payload, JSON_THROW_ON_ERROR)));
        $pages = new OwnerHelpPages(31);
        $controller = new OwnerHelpController(new ShowStoreSettingsUseCase($stores), $pages, new SiteWidgetHelpCatalog($http, $pages, new OwnerHelpCatalog()));
        foreach (['pathname=/owner&publicKey=14', 'pathname=/owner&userId=secret', 'pathname%5B%5D=/owner', 'pathname=/service', 'pathname=/owner%3Fsecret%3Dx', ''] as $query) self::assertSame(400, $controller->catalog($this->request($query))->getStatusCode());
        self::assertSame(0, $http->getRequestsCount());
        $response = $controller->catalog($this->request('pathname=/owner'));
        self::assertSame(200, $response->getStatusCode()); self::assertSame($payload, json_decode($response->getContent(), true));
        self::assertSame('noindex, nofollow, noarchive', $response->headers->get('X-Robots-Tag'));
        self::assertSame(1, $http->getRequestsCount());
    }

    private function request(string $query): Request
    {
        $request = Request::create('/owner/help/catalog?'.$query);
        $request->setSession(new Session(new MockArraySessionStorage()));
        $request->getSession()->set('shopsbox_auth_email', 'owner@example.test');
        $request->headers->set('Cookie', 'private-cookie'); $request->headers->set('Authorization', 'Bearer private-token'); $request->headers->set('Referer', 'https://shopsbox.ru/owner?secret=x');
        return $request;
    }
}
