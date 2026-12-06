<?php
declare(strict_types=1);
namespace App\Tests\Catalog\Application\UseCase;
use App\Catalog\Application\Contracts\{ProductRepository,CategoryRepository,EntityFlusher,UuidGenerator};
use App\Catalog\Application\Dto\{CreateProductInput,UpdateProductInput,ProductView};
use App\Catalog\Application\Exception\InvalidProductInput;
use App\Catalog\Application\UseCase\{CreateProductUseCase,UpdateProductUseCase};
use PHPUnit\Framework\TestCase;
final class ProductArticleUseCaseTest extends TestCase
{
    private const STORE='22222222-2222-4222-8222-222222222222';
    private const PRODUCT='33333333-3333-4333-8333-333333333333';
    private function view(string $sku): ProductView
    {
        return new ProductView(self::PRODUCT,'11111111-1111-4111-8111-111111111111',self::STORE,null,'Товар','tovar',null,'draft','2026-12-06','2026-12-06',sku:$sku);
    }
    public function testCreateWithoutArticleGeneratesOneWithoutVariants(): void
    {
        $products=$this->createMock(ProductRepository::class);$categories=$this->createStub(CategoryRepository::class);$flush=$this->createMock(EntityFlusher::class);$ids=$this->createStub(UuidGenerator::class);
        $ids->method('generate')->willReturn(self::PRODUCT);
        $products->expects(self::once())->method('nextSku')->with(self::STORE)->willReturn('100001');
        $products->expects(self::once())->method('existsByStoreAndSku')->with(self::STORE,'100001')->willReturn(false);
        $products->expects(self::once())->method('persist')->willReturnCallback(fn(...$args)=>$this->view($args[10]));
        $flush->expects(self::once())->method('flush');
        $view=(new CreateProductUseCase($products,$categories,$flush,$ids))->execute(new CreateProductInput('11111111-1111-4111-8111-111111111111',self::STORE,'Товар','tovar',null,null));
        self::assertSame('100001',$view->sku);
    }
    public function testDuplicateManualArticleDoesNotCreateProduct(): void
    {
        $products=$this->createMock(ProductRepository::class);$products->method('existsByStoreAndSku')->willReturn(true);$products->expects(self::never())->method('persist');
        $flush=$this->createMock(EntityFlusher::class);$flush->expects(self::never())->method('flush');
        $this->expectException(InvalidProductInput::class);
        (new CreateProductUseCase($products,$this->createStub(CategoryRepository::class),$flush,$this->createStub(UuidGenerator::class)))->execute(new CreateProductInput('11111111-1111-4111-8111-111111111111',self::STORE,'Товар','tovar',null,null,sku:'CHAY-250'));
    }
    public function testLegacyUpdateWithoutArticlePreservesIt(): void
    {
        $products=$this->createMock(ProductRepository::class);
        $products->expects(self::never())->method('existsByStoreAndSku');
        $products->expects(self::never())->method('nextSku');
        $products->expects(self::once())->method('update')->with(self::STORE,self::PRODUCT,null,'Товар','tovar',null,'100.00',null,null)->willReturn($this->view('KEEP-ARTICLE'));
        $flush=$this->createMock(EntityFlusher::class);$flush->expects(self::once())->method('flush');
        $view=(new UpdateProductUseCase($products,$this->createStub(CategoryRepository::class),$flush))->execute(new UpdateProductInput(self::STORE,self::PRODUCT,'Товар','tovar',null,null,'100'));
        self::assertSame('KEEP-ARTICLE',$view->sku);
    }
    public function testDuplicateArticleDoesNotUpdateProduct(): void
    {
        $products=$this->createMock(ProductRepository::class);$products->method('existsByStoreAndSku')->willReturn(true);$products->expects(self::never())->method('update');
        $flush=$this->createMock(EntityFlusher::class);$flush->expects(self::never())->method('flush');
        $this->expectException(InvalidProductInput::class);
        (new UpdateProductUseCase($products,$this->createStub(CategoryRepository::class),$flush))->execute(new UpdateProductInput(self::STORE,self::PRODUCT,'Товар','tovar',null,null,sku:'CHAY-250'));
    }
}
