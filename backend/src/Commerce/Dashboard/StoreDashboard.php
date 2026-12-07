<?php
declare(strict_types=1);
namespace App\Commerce\Dashboard;

use App\Tenant\Application\Dto\StoreSettingsView;
use DateTimeImmutable;
use DateTimeZone;
use Doctrine\DBAL\Connection;

final readonly class StoreDashboard
{
    public function __construct(private Connection $db) {}

    public function snapshot(StoreSettingsView $settings, int $days): array
    {
        if (!in_array($days, [7, 30, 90], true)) $days = 7;
        $since = (new DateTimeImmutable('now', new DateTimeZone($settings->timezone)))->modify('-'.$days.' days')->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');
        $scope = ['store' => $settings->storeId, 'tenant' => $settings->tenantId];
        $orders = $this->db->fetchAssociative(<<<'SQL'
            SELECT COUNT(*) FILTER (WHERE created_at>=:since) AS period_count,
                COALESCE(SUM(total_minor) FILTER (WHERE created_at>=:since AND status<>'cancelled' AND currency=:currency),0) AS period_total_minor,
                COUNT(*) FILTER (WHERE status='new') AS new_count,
                COUNT(*) FILTER (WHERE status IN ('confirmed','processing','ready_for_pickup','shipped')) AS active_count
            FROM customer_orders WHERE store_id=:store AND tenant_id=:tenant
            SQL, $scope + ['since' => $since, 'currency' => $settings->defaultCurrency]);
        $products = $this->db->fetchAssociative(<<<'SQL'
            SELECT COUNT(*) AS total, COUNT(*) FILTER (WHERE status='active' AND publication_status='published') AS published,
                COUNT(*) FILTER (WHERE status='draft') AS drafts, COUNT(*) FILTER (WHERE status='archived') AS archived
            FROM products WHERE store_id=:store AND tenant_id=:tenant
            SQL, $scope);
        $recent = $this->db->fetchAllAssociative('SELECT id,number,status,customer_name,total_minor,currency,created_at FROM customer_orders WHERE store_id=:store AND tenant_id=:tenant ORDER BY created_at DESC,id DESC LIMIT 5', $scope);
        $unavailable = (int) $this->db->fetchOne(<<<'SQL'
            SELECT COUNT(*) FROM (
                SELECT i.id FROM stock_items i JOIN products p ON p.id=i.product_id AND p.store_id=i.store_id
                LEFT JOIN stock_balances b ON b.item_id=i.id AND b.store_id=i.store_id
                WHERE i.store_id=:store AND p.tenant_id=:tenant AND i.tracked=TRUE AND p.status='active' AND p.publication_status='published'
                AND ((i.variant_key='' AND NOT EXISTS (SELECT 1 FROM product_variants v WHERE v.product_id=p.id AND v.store_id=p.store_id AND v.active=TRUE))
                    OR EXISTS (SELECT 1 FROM product_variants v WHERE CAST(v.id AS TEXT)=i.variant_key AND v.product_id=p.id AND v.store_id=p.store_id AND v.active=TRUE))
                GROUP BY i.id HAVING COALESCE(SUM(b.on_hand-b.reserved),0)<=0
            ) unavailable
            SQL, $scope);
        $lastExchange = $this->db->fetchAssociative('SELECT status,errors FROM commerce_jobs WHERE store_id=? ORDER BY created_at DESC,id DESC LIMIT 1', [$settings->storeId]);
        return ['days' => $days, 'orders' => array_map('intval', $orders), 'products' => array_map('intval', $products), 'recentOrders' => $recent,
            'unavailable' => $unavailable, 'exchangeNeedsAttention' => $lastExchange && in_array($lastExchange['status'], ['failed', 'partial'], true)];
    }
}
