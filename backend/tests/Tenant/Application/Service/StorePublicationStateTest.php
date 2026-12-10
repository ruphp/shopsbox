<?php
declare(strict_types=1);
namespace App\Tests\Tenant\Application\Service;

use App\Tenant\Application\Exception\InvalidTenantInput;
use App\Tenant\Infrastructure\Persistence\Doctrine\Entity\Store;
use App\Tenant\Infrastructure\Persistence\Doctrine\Entity\Tenant;
use PHPUnit\Framework\TestCase;

final class StorePublicationStateTest extends TestCase
{
    public function testPendingSubmissionPreservesAllOriginalRequestFields(): void
    {
        $store = $this->store();
        $store->updatePublicationRequest('Original', 'original@example.test', '+70000000000', 'original', true);
        try {
            $store->updatePublicationRequest('Replacement', 'replacement@example.test', '+70000000001', 'replacement', false);
            self::fail('Pending request was replaced');
        } catch (InvalidTenantInput $exception) {
            self::assertSame('publication_status', $exception->field);
        }
        self::assertSame('Original', $store->publicationOwnerName());
        self::assertSame('original@example.test', $store->publicationEmail());
        self::assertSame('+70000000000', $store->publicationPhone());
        self::assertSame('original', $store->publicSubdomain());
        self::assertSame('pending_review', $store->publicationStatus());
    }

    public function testModeratorRejectionAllowsCorrectedSubmission(): void
    {
        $store = $this->store();
        $store->updatePublicationRequest('Original', 'original@example.test', '+70000000000', 'original', true);
        $store->rejectPublication(null, 'Исправьте данные');
        $store->updatePublicationRequest('Corrected', 'corrected@example.test', '+70000000001', 'corrected', true);
        self::assertSame('Corrected', $store->publicationOwnerName());
        self::assertSame('pending_review', $store->publicationStatus());
        self::assertNull($store->publicationReviewReason());
    }

    private function store(): Store
    {
        return new Store('store', new Tenant('tenant', 'Shop', 'active', 'owner@example.test'), 'Shop', 'shop', 'shop.test', 'draft', 'RUB', 'UTC');
    }

    public function testAccountFirstPublicationAcceptsNoPublicContactFields(): void
    {
        $store = $this->store();
        $store->updateThemeSettings(['launch_setup'=>['version'=>3,'account_saved'=>true,'theme'=>'flowers','style'=>'botanical']]);
        $store->updatePublicationRequest('Owner','private@example.test','+79999999999','my-shop',true);
        self::assertSame('published',$store->publicationStatus());
        self::assertNull($store->contactEmail());
        self::assertNull($store->contactPhone());
    }
}
