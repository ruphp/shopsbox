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
        $view = (new ManageMerchantPagesUseCase($repository))->listing('owner', 'store');
        self::assertCount(5, $view['required']);
        self::assertSame(0, $view['publishedCount']);
        self::assertSame([], $view['custom']);
        self::assertSame('', $view['required'][0]['revision']);
    }

    public function testPublishedCountDoesNotClaimProviderApproval(): void
    {
        $repository = $this->createStub(MerchantPagesRepository::class);
        $repository->method('listForOwner')->willReturn([['slug' => 'contacts', 'published_title' => 'Contacts'], ['slug' => 'warranty', 'published_title' => null]]);
        $view = (new ManageMerchantPagesUseCase($repository))->listing('owner', 'store');
        self::assertSame(1, $view['publishedCount']);
        self::assertCount(1, $view['custom']);
    }

    public function testSaveNormalizesFieldsAndPropagatesScopeAndRevision(): void
    {
        $repository = $this->createMock(MerchantPagesRepository::class);
        $repository->expects(self::once())->method('write')->with('owner', 'store', self::callback(static fn (MerchantPageDraft $draft): bool => $draft->slug === 'contacts' && $draft->title === 'Contacts' && $draft->body === 'Own text'), 'revision', 'save');
        (new ManageMerchantPagesUseCase($repository))->save('owner', 'store', ['slug' => 'CONTACTS', 'title' => ' Contacts ', 'body' => ' Own text ', 'revision' => 'revision']);
    }

    public function testEmptyPublicationNeverWrites(): void
    {
        $repository = $this->createMock(MerchantPagesRepository::class);
        $repository->expects(self::never())->method('write');
        $this->expectException(InvalidArgumentException::class);
        (new ManageMerchantPagesUseCase($repository))->save('owner', 'store', ['slug' => 'contacts', 'title' => 'Contacts', 'body' => '', 'action' => 'publish']);
    }

    public function testUnknownCustomPageDoesNotCreateRecordsOnGet(): void
    {
        $repository = $this->createStub(MerchantPagesRepository::class);
        $repository->method('findForOwner')->willReturn(null);
        $useCase = new ManageMerchantPagesUseCase($repository);
        self::assertNull($useCase->edit('owner', 'store', 'unknown'));
        self::assertSame('contacts', $useCase->edit('owner', 'store', 'contacts')['slug']);
    }
}
