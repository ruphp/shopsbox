<?php

declare(strict_types=1);

namespace App\Tests\Tenant\Application\UseCase;

use App\Tenant\Application\Contracts\MerchantPagesRepository;
use App\Tenant\Application\UseCase\ManageMerchantPagesUseCase;
use App\Tenant\Domain\MerchantPageDraft;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class ManageMerchantPagesUseCaseTest extends TestCase
{
    public function testFiveSuggestionsAreNotPublishedByDefault(): void
    {
        $repository = $this->createStub(MerchantPagesRepository::class);
        $repository->method('listForOwner')->willReturn([]);
        $view = $this->service($repository)->listing('owner', 'store');
        self::assertCount(5, $view['required']);
        self::assertSame(0, $view['publishedCount']);
        self::assertCount(1, $view['custom']);
        self::assertSame('cookies', $view['custom'][0]['slug']);
        self::assertTrue($view['custom'][0]['system_default']);
        self::assertSame('', $view['required'][0]['revision']);
    }

    public function testPublishedCountDoesNotClaimProviderApproval(): void
    {
        $repository = $this->createStub(MerchantPagesRepository::class);
        $repository->method('listForOwner')->willReturn([['slug' => 'contacts', 'published_title' => 'Contacts'], ['slug' => 'warranty', 'published_title' => null]]);
        $view = $this->service($repository)->listing('owner', 'store');
        self::assertSame(1, $view['publishedCount']);
        self::assertCount(2, $view['custom']);
    }

    public function testSaveNormalizesFieldsAndPropagatesScopeAndRevision(): void
    {
        $repository = $this->createMock(MerchantPagesRepository::class);
        $repository->expects(self::once())->method('write')->with('owner', 'store', self::callback(static fn (MerchantPageDraft $draft): bool => $draft->slug === 'contacts' && $draft->title === 'Contacts' && $draft->body === 'Own text'), 'revision', 'save');
        $this->service($repository)->save('owner', 'store', ['slug' => 'CONTACTS', 'title' => ' Contacts ', 'body' => ' Own text ', 'revision' => 'revision']);
    }

    public function testEmptyPublicationNeverWrites(): void
    {
        $repository = $this->createMock(MerchantPagesRepository::class);
        $repository->expects(self::never())->method('write');
        $this->expectException(InvalidArgumentException::class);
        $this->service($repository)->save('owner', 'store', ['slug' => 'contacts', 'title' => 'Contacts', 'body' => '', 'action' => 'publish']);
    }

    public function testUnknownCustomPageDoesNotCreateRecordsOnGet(): void
    {
        $repository = $this->createStub(MerchantPagesRepository::class);
        $repository->method('findForOwner')->willReturn(null);
        $useCase = $this->service($repository);
        self::assertNull($useCase->edit('owner', 'store', 'unknown'));
        self::assertSame('contacts', $useCase->edit('owner', 'store', 'contacts')['slug']);
    }

    private function service(MerchantPagesRepository $repository): ManageMerchantPagesUseCase
    {
        return new ManageMerchantPagesUseCase($repository, new \App\Tenant\Application\Service\MerchantPageLayout($this->createStub(\App\FileStorage\Application\Contracts\StoreMediaLibraryRepository::class), $this->createStub(\App\Tenant\Application\Contracts\StoreRepository::class)));
    }
}
