<?php
declare(strict_types=1);
namespace App\Tests\Tenant\Application\Service;
use App\Tenant\Application\Dto\StoreSettingsView;
use PHPUnit\Framework\TestCase;
final class StorePreviewDomainTest extends TestCase
{
    public function testRequestedDomainIsShownBeforeApprovalWithoutChangingInternalSlug(): void
    {
        $settings=new StoreSettingsView('t','s','Tea','ivan-tea','ivan-tea.shopsbox.ru','draft','RUB','UTC',null,null,null,publicSubdomain:'tea',publicationStatus:'pending_review');
        self::assertSame('tea.shopsbox.ru',$settings->previewDomain());
        self::assertSame('ivan-tea',$settings->slug);
        self::assertSame('ivan-tea.shopsbox.ru',$settings->domain);
        self::assertNull($settings->publicStorefrontUrl());
    }
    public function testMissingRequestedDomainUsesPersistedDomain(): void
    {
        $settings=new StoreSettingsView('t','s','Tea','tea','shop.example.test','draft','RUB','UTC',null,null,null);
        self::assertSame('shop.example.test',$settings->previewDomain());
    }
    public function testPublicUrlUsesRequestedSubdomainAndNeverTechnicalSlug(): void
    {
        $settings=new StoreSettingsView('t','s','Tea','ivan-tea','ivan-tea.shopsbox.ru','active','RUB','UTC',null,null,null,publicSubdomain:'tea',publicationStatus:'published');
        self::assertSame('https://tea.shopsbox.ru/',$settings->publicStorefrontUrl());
    }
}
