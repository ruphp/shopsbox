<?php

declare(strict_types=1);

namespace App\Tests\System\Presentation\Http\Controller;

use App\System\Application\Service\ServiceTariffs;
use App\System\Infrastructure\ServiceInformationAccess;
use App\System\Presentation\Http\Controller\ServiceInformationController;
use App\Tenant\Application\Contracts\StoreRepository;
use App\Tenant\Application\Dto\StoreSettingsView;
use App\Tenant\Application\UseCase\ShowStoreSettingsUseCase;
use Doctrine\DBAL\Connection;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use Twig\Environment;

final class ServiceInformationControllerTest extends TestCase
{
    #[DataProvider('pages')]
    public function testGuestCannotReadAnyPage(string $page): void
    {
        $connection = $this->createMock(Connection::class);
        $connection->expects(self::never())->method('fetchOne');
        $twig = $this->createMock(Environment::class);
        $twig->expects(self::never())->method('render');

        $response = $this->controller($connection, $twig)->show(Request::create('/service'), $page);

        self::assertSame(302, $response->getStatusCode());
        self::assertSame('/auth/login', $response->headers->get('Location'));
        self::assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
        self::assertSame('noindex, nofollow, noarchive', $response->headers->get('X-Robots-Tag'));
        self::assertStringNotContainsString('Private Provider', $response->getContent());
    }

    #[DataProvider('pages')]
    public function testSessionWithoutAllowedRoleCannotReadAnyPage(string $page): void
    {
        $connection = $this->createMock(Connection::class);
        $connection->expects(self::once())->method('fetchOne')->willReturn(false);
        $twig = $this->createMock(Environment::class);
        $twig->expects(self::never())->method('render');

        $response = $this->controller($connection, $twig)->show($this->request('member@example.test'), $page);

        self::assertSame(403, $response->getStatusCode());
        self::assertStringNotContainsString('Private Provider', $response->getContent());
        self::assertSame('no-referrer', $response->headers->get('Referrer-Policy'));
    }

    #[DataProvider('pages')]
    public function testAllowedOwnerCanReadEachPage(string $page): void
    {
        $connection = $this->createMock(Connection::class);
        $connection->expects(self::once())->method('fetchOne')
            ->with(self::isString(), ['email' => 'owner@example.test'])->willReturn('owner-id');
        $twig = $this->createMock(Environment::class);
        $twig->expects(self::once())->method('render')->with('service/' . $page . '.html.twig', self::callback(
            static fn (array $context): bool => $context['service']['provider_name'] === 'Private Provider'
                && $context['tariffs']['start']['price'] === '390 ₽' && $context['settings']->storeId === 'store-id',
        ))->willReturn('Authorized service page');

        $response = $this->controller($connection, $twig)->show($this->request('owner@example.test'), $page);

        self::assertSame(200, $response->getStatusCode());
        self::assertSame('Authorized service page', $response->getContent());
        self::assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
        self::assertSame('Cookie', $response->headers->get('Vary'));
    }

    public static function pages(): iterable
    {
        yield ['overview'];
        yield ['terms'];
        yield ['details'];
    }

    private function controller(Connection $connection, Environment $twig): ServiceInformationController
    {
        $stores = $this->createStub(StoreRepository::class);
        $stores->method('findSettingsByOwnerEmail')->willReturn(new StoreSettingsView('tenant-id', 'store-id', 'Store', 'store', '', 'active', 'RUB', 'Asia/Yekaterinburg', null, null, null));
        return new ServiceInformationController($twig, new ServiceInformationAccess($connection), new ServiceTariffs(), [
            'provider_name' => 'Private Provider',
        ], new ShowStoreSettingsUseCase($stores));
    }

    private function request(string $email): Request
    {
        $request = Request::create('/service');
        $session = new Session(new MockArraySessionStorage());
        $session->set('shopsbox_auth_email', $email);
        $request->setSession($session);

        return $request;
    }
}
