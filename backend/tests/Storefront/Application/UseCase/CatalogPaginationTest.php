<?php

declare(strict_types=1);

namespace App\Tests\Storefront\Application\UseCase;

use App\Storefront\Application\Contracts\StorefrontProductRepository;
use App\Storefront\Application\Contracts\StorefrontStoreRepository;
use App\Storefront\Application\Dto\StorefrontStoreView;
use App\Storefront\Application\Dto\StorefrontProductListView;
use App\Storefront\Application\UseCase\ListStorefrontProductsUseCase;
use App\Storefront\Application\Exception\StorefrontPageNotFound;
use App\Storefront\Presentation\Http\CatalogPageNumber;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

final class CatalogPaginationTest extends TestCase
{
    public function testLimitedRepositoryPageAndMetadata(): void
    {
        $store = new StorefrontStoreView('store', 'tenant', 'Shop', 'shop', 'shop.test', ['commerce_templates' => ['catalog' => ['per_page' => 24]]]);
        $stores = $this->createStub(StorefrontStoreRepository::class); $stores->method('findActiveBySlug')->willReturn($store);
        $products = $this->createMock(StorefrontProductRepository::class);
        $products->method('listCategoriesByStore')->willReturn([]);
        $products->expects(self::never())->method('listActiveByStore');
        $products->expects(self::once())->method('catalogPage')->with('store', null, 3, 24)->willReturn(['products' => [], 'total' => 65]);
        $view = (new ListStorefrontProductsUseCase($stores, $products))->execute('shop', 3);
        self::assertSame(3, $view->page); self::assertSame(3, $view->pages()); self::assertSame(65, $view->total);
        self::assertSame([1, 2, 3], $view->pageNumbers());
    }

    public function testEmptyCatalogHasOnlyFirstPage(): void
    {
        $products = $this->createStub(StorefrontProductRepository::class);
        $products->method('catalogPage')->willReturn(['products' => [], 'total' => 0]);
        $products->method('listCategoriesByStore')->willReturn([]);
        $useCase = new ListStorefrontProductsUseCase($this->createStub(StorefrontStoreRepository::class), $products);
        $store = new StorefrontStoreView('store', 'tenant', 'Shop', 'shop', 'shop.test');
        self::assertSame(1, $useCase->forStore($store)->pages());
        $this->expectException(StorefrontPageNotFound::class);
        $useCase->forStore($store, page: 2);
    }

    public function testBoundedPageNumbersAndInput(): void
    {
        self::assertSame([1, 48, 49, 50, 51, 52, 100], (new StorefrontProductListView(new StorefrontStoreView('s', 't', 'Shop', 's', 's.test'), [], page: 50, total: 1200))->pageNumbers());
        self::assertSame(2, CatalogPageNumber::fromRequest(Request::create('/?page=2')));
        foreach (['0', '-1', '1.5', '1e3', 'x', '100001', '', '01'] as $invalid) {
            try { CatalogPageNumber::fromRequest(Request::create('/', parameters: ['page' => $invalid])); self::fail('Invalid page accepted'); }
            catch (NotFoundHttpException) { self::assertTrue(true); }
        }
    }
}
