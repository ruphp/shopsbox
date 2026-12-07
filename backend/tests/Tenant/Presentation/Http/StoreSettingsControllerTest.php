<?php

declare(strict_types=1);

namespace App\Tests\Tenant\Presentation\Http;

use App\Tenant\Application\Contracts\EntityFlusher;
use App\Tenant\Application\Contracts\StoreRepository;
use App\Tenant\Application\Dto\StoreSettingsView;
use App\Tenant\Application\UseCase\ShowStoreSettingsUseCase;
use App\Tenant\Application\UseCase\UpdateStoreSettingsUseCase;
use App\Tenant\Application\Service\StoreLaunchFlow;
use App\Catalog\Application\Contracts\ProductRepository;
use Doctrine\DBAL\Connection;
use App\Tenant\Presentation\Http\Controller\StoreSettingsController;
use App\Tenant\Presentation\Http\Form\UpdateStoreSettingsForm;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use Twig\Environment;

final class StoreSettingsControllerTest extends TestCase
{
    #[DataProvider('referers')]
    public function testOnlySameOriginOwnerPagesAreRemembered(string $referer, string $expected): void
    {
        [$controller, $twig] = $this->controller();
        $twig->expects(self::once())->method('render')->with('tenant/store_settings.html.twig', self::callback(fn(array $data): bool => $data['returnTo'] === $expected))->willReturn('form');
        $controller->show($this->request('GET', [], ['HTTP_REFERER' => $referer]));
    }

    public static function referers(): iterable
    {
        yield ['https://shopsbox.ru/owner/products?page=2', '/owner/products'];
        yield ['https://shopsbox.ru/owner/store/appearance', '/owner/store/appearance'];
        yield ['https://evil.test/owner/products', '/owner'];
        yield ['https://shopsbox.ru:444/owner/products', '/owner'];
        yield ['https://shopsbox.ru/owner/store/settings', '/owner'];
        yield ['https://shopsbox.ru/auth/logout', '/owner'];
        yield ['', '/owner'];
    }

    public function testExplicitReturnPathWorksWithoutReferer(): void
    {
        [$controller, $twig] = $this->controller();
        $twig->expects(self::once())->method('render')->with('tenant/store_settings.html.twig', self::callback(fn(array $data): bool => $data['returnTo'] === '/owner/store/appearance'))->willReturn('form');
        $request = $this->request('GET');
        $request->query->set('return_to', '/owner/store/appearance');
        $controller->show($request);
    }

    #[DataProvider('targets')]
    public function testSuccessfulSaveRedirectsWithGet(string $target, string $expected): void
    {
        [$controller, $twig] = $this->controller();
        $twig->expects(self::never())->method('render');
        $response = $controller->update($this->request('POST', $this->form() + ['_return_to' => $target]));
        self::assertSame(303, $response->getStatusCode());
        self::assertSame($expected, $response->headers->get('Location'));
    }

    public static function targets(): iterable
    {
        yield ['/owner/products', '/owner/products'];
        yield ['/owner/store/appearance', '/owner/store/appearance'];
        yield ['https://evil.test/', '/owner'];
        yield ['//evil.test/', '/owner'];
        yield ['/owner/../auth/logout', '/owner'];
        yield ['/owner/store/settings', '/owner'];
        yield ["/owner\r\nLocation: https://evil.test", '/owner'];
    }

    public function testInvalidInnPreservesSubmittedFieldsAndReturnTarget(): void
    {
        [$controller, $twig] = $this->controller();
        $twig->expects(self::once())->method('render')->with('tenant/store_settings.html.twig', self::callback(function (array $data): bool {
            return $data['settings']->name === 'New name' && $data['settings']->sellerInn === '123'
                && $data['settings']->themeSettings === ['primary_color' => '#0077b6']
                && $data['returnTo'] === '/owner/products' && str_contains($data['error'], '10 или 12');
        }))->willReturn('form');
        $response = $controller->update($this->request('POST', array_replace($this->form(), ['name' => 'New name', 'seller_inn' => '123', '_return_to' => '/owner/products'])));
        self::assertSame(422, $response->getStatusCode());
        self::assertFalse($response->headers->has('Location'));
    }

    private function controller(): array
    {
        $view = new StoreSettingsView('tenant', 'store', 'Shop', 'shop', 'shop.test', 'active', 'RUB', 'Asia/Yekaterinburg', null, null, null, themeSettings: ['primary_color' => '#0077b6']);
        $repository = $this->createStub(StoreRepository::class);
        $repository->method('findSettingsByOwnerEmail')->willReturn($view);
        $repository->method('updateSettingsForOwnerEmail')->willReturn($view);
        $twig = $this->createMock(Environment::class);
        $db = $this->createStub(Connection::class);
        $db->method('fetchOne')->willReturn('2026-12-07 00:00:00');
        $flow = new StoreLaunchFlow(new ShowStoreSettingsUseCase($repository), $this->createStub(ProductRepository::class), $db);
        return [new StoreSettingsController($twig, new ShowStoreSettingsUseCase($repository), new UpdateStoreSettingsUseCase($repository, $this->createStub(EntityFlusher::class)), new UpdateStoreSettingsForm(), $flow), $twig];
    }

    private function request(string $method, array $data = [], array $server = []): Request
    {
        $request = Request::create('https://shopsbox.ru/owner/store/settings', $method, $data, server: $server);
        $session = new Session(new MockArraySessionStorage());
        $session->set('shopsbox_auth_email', 'owner@example.test');
        $request->setSession($session);
        return $request;
    }

    private function form(): array
    {
        return ['name' => 'Shop', 'default_currency' => 'RUB', 'timezone' => 'Asia/Yekaterinburg', 'seller_inn' => '1234567890'];
    }
}
