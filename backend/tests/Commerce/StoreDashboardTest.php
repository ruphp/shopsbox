<?php
declare(strict_types=1);
namespace App\Tests\Commerce;

use App\Commerce\Dashboard\StoreDashboard;
use App\Tenant\Application\Dto\StoreSettingsView;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use PHPUnit\Framework\TestCase;

final class StoreDashboardTest extends TestCase
{
    private Connection $db;
    protected function setUp(): void
    {
        $this->db = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        foreach ([
            'CREATE TABLE customer_orders(id TEXT,store_id TEXT,tenant_id TEXT,number TEXT,status TEXT,customer_name TEXT,total_minor INTEGER,currency TEXT,created_at TEXT)',
            'CREATE TABLE products(id TEXT,store_id TEXT,tenant_id TEXT,status TEXT,publication_status TEXT)',
            'CREATE TABLE stock_items(id TEXT,store_id TEXT,product_id TEXT,variant_key TEXT,tracked BOOLEAN)',
            'CREATE TABLE stock_balances(item_id TEXT,store_id TEXT,on_hand INTEGER,reserved INTEGER)',
            'CREATE TABLE product_variants(id TEXT,product_id TEXT,store_id TEXT,active BOOLEAN)',
            'CREATE TABLE commerce_jobs(id TEXT,store_id TEXT,status TEXT,errors TEXT,created_at TEXT)',
        ] as $sql) $this->db->executeStatement($sql);
    }

    public function testEmptyDashboardAndPeriodValidation(): void
    {
        $snapshot = $this->snapshot(999);
        self::assertSame(7, $snapshot['days']);
        self::assertSame(0, $snapshot['orders']['period_count']);
        self::assertSame(0, $snapshot['products']['published']);
        self::assertSame([], $snapshot['recentOrders']);
        self::assertSame(0, $snapshot['unavailable']);
        self::assertFalse($snapshot['exchangeNeedsAttention']);
    }

    public function testOrdersAreStoreTenantPeriodCurrencyAndStatusScoped(): void
    {
        $now = gmdate('Y-m-d H:i:s');
        foreach ([
            ['a','store','tenant','new',10000,'RUB',$now],
            ['b','store','tenant','cancelled',30000,'RUB',$now],
            ['c','store','tenant','confirmed',20000,'USD',$now],
            ['d','store','tenant','completed',40000,'RUB',gmdate('Y-m-d H:i:s', time()-20*86400)],
            ['e','other','tenant','new',999999,'RUB',$now],
            ['f','store','other','new',999999,'RUB',$now],
        ] as [$id,$store,$tenant,$status,$total,$currency,$at]) {
            $this->db->insert('customer_orders', ['id'=>$id,'store_id'=>$store,'tenant_id'=>$tenant,'number'=>$id,'status'=>$status,'customer_name'=>'Buyer','total_minor'=>$total,'currency'=>$currency,'created_at'=>$at]);
        }
        $week = $this->snapshot(7);
        self::assertSame(3, $week['orders']['period_count']);
        self::assertSame(10000, $week['orders']['period_total_minor']);
        self::assertSame(1, $week['orders']['new_count']);
        self::assertSame(1, $week['orders']['active_count']);
        self::assertCount(4, $week['recentOrders']);
        self::assertSame(50000, $this->snapshot(30)['orders']['period_total_minor']);
    }

    public function testCatalogInventoryAndExchangeExcludeOtherStoresAndInactiveVariants(): void
    {
        foreach ([['p','store','tenant','active','published'],['draft','store','tenant','draft','draft'],['arch','store','tenant','archived','published'],['foreign','other','tenant','active','published']] as [$id,$store,$tenant,$status,$publication]) {
            $this->db->insert('products', ['id'=>$id,'store_id'=>$store,'tenant_id'=>$tenant,'status'=>$status,'publication_status'=>$publication]);
        }
        foreach ([['base','p',''],['active','p','v1'],['inactive','p','v2'],['draftitem','draft','']] as [$id,$product,$variant]) {
            $this->db->insert('stock_items', ['id'=>$id,'store_id'=>'store','product_id'=>$product,'variant_key'=>$variant,'tracked'=>1]);
        }
        $this->db->insert('product_variants', ['id'=>'v1','store_id'=>'store','product_id'=>'p','active'=>1]);
        $this->db->insert('product_variants', ['id'=>'v2','store_id'=>'store','product_id'=>'p','active'=>0]);
        $this->db->insert('commerce_jobs', ['id'=>'a','store_id'=>'store','status'=>'partial','errors'=>'[]','created_at'=>'2026-01-01']);
        $this->db->insert('commerce_jobs', ['id'=>'b','store_id'=>'other','status'=>'completed','errors'=>'[]','created_at'=>'2027-01-01']);
        $snapshot = $this->snapshot(7);
        self::assertSame(['total'=>3,'published'=>1,'drafts'=>1,'archived'=>1], $snapshot['products']);
        self::assertSame(1, $snapshot['unavailable']);
        self::assertTrue($snapshot['exchangeNeedsAttention']);
        $this->db->insert('stock_balances', ['item_id'=>'active','store_id'=>'store','on_hand'=>2,'reserved'=>1]);
        self::assertSame(0, $this->snapshot(7)['unavailable']);
    }

    private function snapshot(int $days): array
    {
        return (new StoreDashboard($this->db))->snapshot(new StoreSettingsView('tenant','store','Shop','shop','shop.test','active','RUB','Asia/Yekaterinburg',null,null,null), $days);
    }
}
