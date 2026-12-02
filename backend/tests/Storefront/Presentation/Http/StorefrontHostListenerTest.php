<?php

declare(strict_types=1);

namespace App\Tests\Storefront\Presentation\Http;

use App\Storefront\Presentation\Http\StorefrontHostListener;
use Doctrine\DBAL\Connection;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Event\ControllerEvent;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\HttpKernel\HttpKernelInterface;

final class StorefrontHostListenerTest extends TestCase
{
    public function testCartUsesStoreSlugWithoutLosingPublicSubdomain(): void
    {
        $connection = $this->createMock(Connection::class);
        $connection->expects(self::once())->method('fetchOne')
            ->with(self::isString(), ['subdomain' => 'public-name', 'domain' => 'public-name.shopsbox.ru'])
            ->willReturn('registration-name');
        $listener = new StorefrontHostListener($connection);
        $event = $this->event('local_host_storefront_cart');

        $listener($event);

        self::assertSame('registration-name', $event->getRequest()->attributes->get('storeSlug'));
        self::assertSame('public-name', $event->getRequest()->attributes->get('storefront_host_slug'));
    }

    public function testUnknownSubdomainCannotFallBackToPathRouting(): void
    {
        $connection = $this->createStub(Connection::class);
        $connection->method('fetchOne')->willReturn(false);
        $listener = new StorefrontHostListener($connection);

        $this->expectException(NotFoundHttpException::class);
        $listener($this->event('host_storefront_product'));
    }

    public function testOrdinaryPathDoesNotResolveHost(): void
    {
        $connection = $this->createMock(Connection::class);
        $connection->expects(self::never())->method('fetchOne');
        $listener = new StorefrontHostListener($connection);
        $event = $this->event('storefront_product');

        $listener($event);

        self::assertSame('public-name', $event->getRequest()->attributes->get('storeSlug'));
        self::assertFalse($event->getRequest()->attributes->has('storefront_host_slug'));
    }

    private function event(string $route): ControllerEvent
    {
        $request = Request::create('/');
        $request->attributes->add(['_route' => $route, 'storeSlug' => 'public-name']);

        return new ControllerEvent($this->createStub(HttpKernelInterface::class), static fn () => null, $request, HttpKernelInterface::MAIN_REQUEST);
    }
}
