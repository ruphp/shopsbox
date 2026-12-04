<?php

declare(strict_types=1);

namespace App\Tests\System\Infrastructure;

use App\System\Application\Service\OwnerHelpCatalog;
use App\System\Application\Service\OwnerHelpPages;
use App\System\Application\Service\OwnerHelpProgress;
use App\System\Infrastructure\OwnerHelpHistoryFailure;
use App\System\Infrastructure\SiteWidgetHelpCatalog;
use App\System\Infrastructure\SiteWidgetHelpHistory;
use App\Tests\System\Application\Service\OwnerHelpCatalogTest;
use App\Tests\System\Application\Service\OwnerHelpEventTest;
use App\Tests\System\Application\Service\OwnerHelpProgressTest;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

final class SiteWidgetHelpHistoryTest extends TestCase
{
    private string $file;
    private const TOKEN = 'aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa';

    protected function setUp(): void
    {
        $this->file = tempnam(sys_get_temp_dir(), 'shopsbox-help-test-');
        file_put_contents($this->file, self::TOKEN);
    }

    protected function tearDown(): void
    {
        if (is_file($this->file)) unlink($this->file);
    }

    public function testOnlyServerActorAndScopedCredentialReachFixedEndpoints(): void
    {
        $calls = [];
        $http = new MockHttpClient(function (string $method, string $url, array $options) use (&$calls): MockResponse {
            if ($method === 'GET') return new MockResponse(json_encode(OwnerHelpCatalogTest::payload(), JSON_THROW_ON_ERROR));
            $body = json_decode($options['body'], true, flags: JSON_THROW_ON_ERROR); $calls[] = ['url' => $url, 'body' => $body];
            self::assertSame('POST', $method); self::assertContains('Authorization: Bearer '.self::TOKEN, $options['headers']);
            self::assertSame(0, $options['max_redirects']); self::assertFalse($options['buffer']);
            foreach ($options['headers'] as $header) self::assertDoesNotMatchRegularExpression('/^(Cookie|Referer|X-Forwarded-For|X-CSRF-Token|X-ShopsBox-Help-Context):/i', $header);
            $snapshot = OwnerHelpProgressTest::snapshot();
            return new MockResponse(json_encode(str_ends_with($url, 'progress-read') ? $snapshot : ['version' => 2, 'eventId' => $body['event']['eventId'], 'progress' => $snapshot], JSON_THROW_ON_ERROR));
        });
        $history = $this->gateway($http);
        self::assertSame(OwnerHelpProgressTest::snapshot(), $history->read('/owner', OwnerHelpProgressTest::identity()));
        $event = OwnerHelpEventTest::event(); $event['revision'] = (new OwnerHelpProgress())->revision(OwnerHelpCatalogTest::payload()['tours'][0]);
        $history->record($event, OwnerHelpProgressTest::identity()); $history->record($event, OwnerHelpProgressTest::identity());
        self::assertSame('https://sitewidget.ru/api/help/progress-read', $calls[0]['url']);
        self::assertSame(['publicKey' => 14, 'profile' => 'shopsbox-owner', 'pathname' => '/owner', 'userId' => OwnerHelpProgressTest::USER, 'storeId' => OwnerHelpProgressTest::STORE], $calls[0]['body']);
        self::assertSame('https://sitewidget.ru/api/help/event', $calls[1]['url']);
        self::assertSame($calls[1], $calls[2], 'Retries must preserve event ID and payload');
        self::assertSame($event['eventId'], $calls[1]['body']['event']['eventId']);
        self::assertArrayNotHasKey('version', $calls[1]['body']['event']); self::assertArrayNotHasKey('pathname', $calls[1]['body']['event']);
    }

    public function testMissingCredentialDoesNotContactProviderOrFallbackToAnonymousHistory(): void
    {
        unlink($this->file);
        $http = new MockHttpClient(static function (): never { self::fail('Missing credential must not perform HTTP.'); });
        $this->expectException(OwnerHelpHistoryFailure::class);
        $this->gateway($http)->read('/owner', OwnerHelpProgressTest::identity());
    }

    #[DataProvider('providerFailures')]
    public function testProviderErrorsAreBoundedAndNeverDiscloseSecrets(int $status, int $expected): void
    {
        $http = new MockHttpClient(static fn (string $method): MockResponse => new MockResponse($method === 'GET' ? json_encode(OwnerHelpCatalogTest::payload()) : 'private-token-diagnostics', ['http_code' => $method === 'GET' ? 200 : $status]));
        try { $this->gateway($http)->read('/owner', OwnerHelpProgressTest::identity()); self::fail('Provider failure accepted.'); }
        catch (OwnerHelpHistoryFailure $failure) { self::assertSame($expected, $failure->status); self::assertSame('История помощи временно недоступна.', $failure->getMessage()); self::assertNull($failure->getPrevious()); }
    }

    public static function providerFailures(): iterable
    {
        yield [401, 503]; yield [403, 503]; yield [409, 409]; yield [404, 404]; yield [400, 400]; yield [500, 503]; yield [302, 503];
    }

    public function testWrongActorSnapshotAndStaleRevisionFailClosed(): void
    {
        $snapshot = OwnerHelpProgressTest::snapshot(); $snapshot['contextKey'] = str_repeat('b', 64);
        $http = new MockHttpClient(static fn (string $method): MockResponse => new MockResponse(json_encode($method === 'GET' ? OwnerHelpCatalogTest::payload() : $snapshot)));
        try { $this->gateway($http)->read('/owner', OwnerHelpProgressTest::identity()); self::fail('Other actor snapshot accepted.'); }
        catch (OwnerHelpHistoryFailure $failure) { self::assertSame(503, $failure->status); }
        $event = OwnerHelpEventTest::event();
        try { $this->gateway($http)->record($event, OwnerHelpProgressTest::identity()); self::fail('Stale revision accepted.'); }
        catch (OwnerHelpHistoryFailure $failure) { self::assertSame(409, $failure->status); }
    }

    private function gateway(MockHttpClient $http): SiteWidgetHelpHistory
    {
        $pages = new OwnerHelpPages(14, 0, true);
        return new SiteWidgetHelpHistory($http, $pages, new OwnerHelpProgress(), new SiteWidgetHelpCatalog($http, $pages, new OwnerHelpCatalog()), $this->file);
    }
}
