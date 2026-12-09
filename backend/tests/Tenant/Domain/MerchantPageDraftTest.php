<?php

declare(strict_types=1);

namespace App\Tests\Tenant\Domain;

use App\Tenant\Domain\MerchantPageDraft;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class MerchantPageDraftTest extends TestCase
{
    #[DataProvider('invalidSlugs')]
    public function testRejectsUnstableOrUnsafeSlugs(string $slug): void
    {
        $this->expectException(InvalidArgumentException::class);
        new MerchantPageDraft($slug, 'Page', 'Text');
    }

    public static function invalidSlugs(): iterable
    {
        foreach (['', '../contacts', 'CONtacts', 'my--page', 'page-', '-page', '1-page', 'privacy?x=1', 'contact<script>', str_repeat('a', 65), 'контакты'] as $slug) yield [$slug];
    }

    public function testEmptyDraftMayBeSavedButCannotBePublished(): void
    {
        $draft = new MerchantPageDraft('contacts', 'Contacts', '');
        self::assertSame('', $draft->body);
        $this->expectException(InvalidArgumentException::class);
        $draft->requirePublishable();
    }

    public function testPlainTextIsPreservedWithoutHtmlInterpretation(): void
    {
        $draft = new MerchantPageDraft('contacts', 'Contacts', '<script>alert(1)</script>');
        self::assertSame('<script>alert(1)</script>', $draft->body);
    }

    public function testRequiredAndCustomPathsAreShallowAndStoreScoped(): void
    {
        self::assertSame('/s/shop/contacts', MerchantPageDraft::publicPath('contacts', 'shop', false));
        self::assertSame('/contacts', MerchantPageDraft::publicPath('contacts', 'shop', true));
        self::assertSame('/pages/warranty', MerchantPageDraft::publicPath('warranty', 'shop', true));
        self::assertSame('/s/shop/pages/warranty', MerchantPageDraft::publicPath('warranty', 'shop', false));
        self::assertSame('/cookies', MerchantPageDraft::publicPath('cookies', 'shop', true));
    }

    public function testCookieTemplateIsReadyButPrivacyNeedsMerchantDetails(): void
    {
        $cookie = new MerchantPageDraft('cookies', 'Cookie', MerchantPageDraft::templateBody('cookies'));
        $cookie->requirePublishable();
        self::assertStringContainsString('Яндекс Метрика', $cookie->body);
        $this->expectException(InvalidArgumentException::class);
        (new MerchantPageDraft('privacy', 'Privacy', MerchantPageDraft::templateBody('privacy')))->requirePublishable();
    }

    #[DataProvider('invalidContent')]
    public function testBoundsOnEditableContent(string $title, string $body): void
    {
        $this->expectException(InvalidArgumentException::class);
        new MerchantPageDraft('contacts', $title, $body);
    }

    public static function invalidContent(): iterable
    {
        yield ['', 'Body'];
        yield [str_repeat('x', 181), 'Body'];
        yield ['Title', str_repeat('x', 60001)];
        yield ['Title', "Text\0hidden"];
    }

    public function testCustomPageCanPublishVisibleLayoutWithoutTheOldTextBody(): void
    {
        $layout = $this->layout(true);
        $draft = new MerchantPageDraft('about', 'About', '', $layout);
        $draft->requirePublishable();
        self::assertSame($layout, $draft->layout);
        $this->expectException(InvalidArgumentException::class);
        (new MerchantPageDraft('offer', 'Offer', '', $layout))->requirePublishable();
    }

    public function testHiddenLayoutDoesNotMakeAnEmptyPagePublishable(): void
    {
        $this->expectException(InvalidArgumentException::class);
        (new MerchantPageDraft('about', 'About', '', $this->layout(false)))->requirePublishable();
    }

    public function testEnabledFormMakesCustomPagePublishable(): void
    {
        $layout=$this->layout(true);
        $layout['sections'][0]['rows'][0]['columns'][0]['elements']=[['type'=>'form','title'=>'Contact us','enabled'=>true]];
        $draft=new MerchantPageDraft('request','Request','',$layout);
        $draft->requirePublishable();
        self::assertSame($layout,$draft->layout);
        $layout['sections'][0]['rows'][0]['columns'][0]['elements'][0]['enabled']=false;
        $this->expectException(InvalidArgumentException::class);
        (new MerchantPageDraft('request','Request','',$layout))->requirePublishable();
    }

    private function layout(bool $enabled): array
    {
        $column = ['elements' => [['type' => 'heading', 'text' => 'Visible heading']]];
        return ['version' => 1, 'sections' => [['enabled' => $enabled, 'rows' => [['columns' => [$column]]]]]];
    }
}
