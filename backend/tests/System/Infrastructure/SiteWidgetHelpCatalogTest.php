<?php

declare(strict_types=1);

namespace App\Tests\System\Infrastructure;

use App\System\Application\Service\OwnerHelpCatalog;
use App\System\Application\Service\OwnerHelpPages;
use App\System\Infrastructure\SiteWidgetHelpCatalog;
use App\Tests\System\Application\Service\OwnerHelpCatalogTest;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

final class SiteWidgetHelpCatalogTest extends TestCase
{
    public function testFixedReadOnlyRequestContainsOnlyConfiguredKeyAndCanonicalPath(): void
    {
        $data = OwnerHelpCatalogTest::payload('/owner/products/edit');
        $client = new MockHttpClient(function (string $method, string $url, array $options) use ($data): MockResponse {
            self::assertSame('GET', $method);
            $parts = parse_url($url); parse_str($parts['query'], $query);
            self::assertSame('https', $parts['scheme']); self::assertSame('sitewidget.ru', $parts['host']); self::assertSame('/api/help/catalog', $parts['path']);
            self::assertSame(['publicKey' => '31', 'pathname' => '/owner/products/edit'], $query);
            self::assertSame(0, $options['max_redirects']); self::assertFalse($options['buffer']);
            self::assertSame(2.0, $options['timeout']); self::assertSame(4.0, $options['max_duration']);
            foreach ($options['headers'] as $header) self::assertDoesNotMatchRegularExpression('/^(Cookie|Authorization|Referer|X-Forwarded-For):/i', $header);
            return new MockResponse(json_encode($data, JSON_THROW_ON_ERROR));
        });
        self::assertSame($data, (new SiteWidgetHelpCatalog($client, new OwnerHelpPages(31), new OwnerHelpCatalog()))->fetch('/owner/products/edit'));
        self::assertSame(1, $client->getRequestsCount());
    }

    #[DataProvider('failedResponses')]
    public function testMalformedRedirectedOrOversizedResponseNeverLeaksBody(string $body, int $status): void
    {
        $client = new MockHttpClient(new MockResponse($body, ['http_code' => $status]));
        try {
            (new SiteWidgetHelpCatalog($client, new OwnerHelpPages(31), new OwnerHelpCatalog()))->fetch('/owner');
            self::fail('Response must fail closed.');
        } catch (RuntimeException $exception) {
            self::assertSame('Справка временно недоступна. Попробуйте ещё раз.', $exception->getMessage());
            self::assertNull($exception->getPrevious());
        }
    }

    public static function failedResponses(): iterable
    {
        yield ['private upstream diagnostics', 500]; yield ['private upstream diagnostics', 302];
        yield ['{"version":2}', 200]; yield [str_repeat('x', OwnerHelpCatalog::MAX_BYTES + 1), 200];
    }

    public function testDisabledOrForeignPathDoesNotPerformAnyNetworkRequest(): void
    {
        $client = new MockHttpClient(static function (): never { self::fail('No HTTP request allowed.'); });
        foreach ([[0, '/owner'], [31, '/owner?secret=x'], [31, 'https://bad.test/'], [31, '/service']] as [$key, $path]) {
            try { (new SiteWidgetHelpCatalog($client, new OwnerHelpPages($key), new OwnerHelpCatalog()))->fetch($path); self::fail('Invalid configuration accepted.'); }
            catch (RuntimeException) {}
        }
        self::assertSame(0, $client->getRequestsCount());
    }
}
