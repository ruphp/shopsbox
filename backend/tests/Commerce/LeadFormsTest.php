<?php
declare(strict_types=1);
namespace App\Tests\Commerce;
use App\Commerce\Leads\{LeadForms,InquiryService};
use App\Storefront\Application\Dto\StorefrontStoreView;
use App\Tenant\Application\Contracts\MerchantPagesRepository;
use Doctrine\DBAL\DriverManager;
use PHPUnit\Framework\TestCase;

final class LeadFormsTest extends TestCase
{
    private function store(array $sections=['layout:section-form'],bool $enabled=true): StorefrontStoreView
    {
        return new StorefrontStoreView('store-a','tenant-a','A','a','a.test',['sections'=>$sections,'layout_document'=>['sections'=>[['id'=>'section-form','rows'=>[['columns'=>[['elements'=>[['id'=>'element-form','type'=>'form','title'=>'Contact','enabled'=>$enabled,'consent_slug'=>'consent']]]]]]]]]]);
    }
    public function testFormReferencesAreNamespacedAndDocumentsStoreScoped(): void
    {
        $pages=$this->createStub(MerchantPagesRepository::class);
        $pages->method('published')->willReturnCallback(static fn(string $store,string $slug): ?array=>$store==='store-a' ? ['title'=>$slug,'body'=>'Published body'] : null);
        $forms=new LeadForms(DriverManager::getConnection(['driver'=>'pdo_sqlite','memory'=>true]),$pages);
        self::assertSame('theme:element-form',$forms->reference('element-form'));
        self::assertSame('page:contact-us:element-form',$forms->reference('element-form','contact-us'));
        $definition=$forms->resolve($this->store(),'theme:element-form');
        self::assertSame('inquiry',$definition['kind']);
        self::assertSame('/pages/consent',$forms->documents($this->store(),$definition,true)['consent_slug']['path']);
        self::assertSame('/s/a/privacy',$forms->documents($this->store(),$definition,false)['privacy_slug']['path']);
        $other=new StorefrontStoreView('store-b','tenant-b','B','b','b.test');
        self::assertNull($forms->documents($other,$definition,true));
    }
    public function testDisabledSectionCannotBeSubmitted(): void
    {
        $forms=new LeadForms(DriverManager::getConnection(['driver'=>'pdo_sqlite','memory'=>true]),$this->createStub(MerchantPagesRepository::class));
        $this->expectException(\DomainException::class);
        $forms->resolve($this->store([]),'theme:element-form');
    }
    public function testDisabledElementCannotBeSubmitted(): void
    {
        $forms=new LeadForms(DriverManager::getConnection(['driver'=>'pdo_sqlite','memory'=>true]),$this->createStub(MerchantPagesRepository::class));
        $this->expectException(\DomainException::class);
        $forms->resolve($this->store(['layout:section-form'],false),'theme:element-form');
    }
    public function testUnpublishedPageCannotBeSubmitted(): void
    {
        $forms=new LeadForms(DriverManager::getConnection(['driver'=>'pdo_sqlite','memory'=>true]),$this->createStub(MerchantPagesRepository::class));
        $this->expectException(\DomainException::class);
        $forms->resolve($this->store(),'page:missing:element-form');
    }
    public function testPublishedCustomPageResolvesItsOwnForm(): void
    {
        $pages=$this->createStub(MerchantPagesRepository::class);
        $pages->method('published')->willReturnCallback(fn(string $store,string $slug): ?array=>$store==='store-a' && $slug==='contact-us' ? ['layout'=>$this->store()->themeSettings['layout_document']] : null);
        $forms=new LeadForms(DriverManager::getConnection(['driver'=>'pdo_sqlite','memory'=>true]),$pages);
        self::assertSame('Contact',$forms->resolve($this->store(),'page:contact-us:element-form')['title']);
    }
    public function testOwnerListingAndStatusCannotCrossStores(): void
    {
        $db=DriverManager::getConnection(['driver'=>'pdo_sqlite','memory'=>true]);
        $db->executeStatement('CREATE TABLE store_inquiries(id TEXT,store_id TEXT,kind TEXT,title TEXT,customer_name TEXT,contact TEXT,message TEXT,preferred_time TEXT,source_path TEXT,status TEXT,created_at TEXT,updated_at TEXT,answers_snapshot TEXT)');
        $id='019e0000-0000-7000-8000-000000000001';
        foreach (['store-a','store-b'] as $store) $db->insert('store_inquiries',['id'=>$store==='store-a' ? $id : '019e0000-0000-7000-8000-000000000002','store_id'=>$store,'kind'=>'question','title'=>$store,'customer_name'=>'Name','contact'=>$store.'@example.test','message'=>'Text','status'=>'new','created_at'=>'2026-12-08 10:00:00']);
        $service=new InquiryService($db,new LeadForms($db,$this->createStub(MerchantPagesRepository::class)));
        self::assertSame(1,$service->page('store-a','all',100)['count']);
        self::assertSame('store-a',$service->page('store-a','all',1)['items'][0]['title']);
        self::assertFalse($service->status('store-b',$id,'closed'));
        self::assertTrue($service->status('store-a',$id,'closed'));
        self::assertSame(0,$service->page('store-a','new',1)['count']);
        self::assertSame(1,$service->page('store-b','new',1)['count']);
    }
}
