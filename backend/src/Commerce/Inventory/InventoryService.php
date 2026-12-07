<?php

declare(strict_types=1);

namespace App\Commerce\Inventory;

use App\Sales\Application\Dto\CartView;
use App\Sales\Application\Exception\InvalidCheckout;
use Doctrine\DBAL\Connection;
use Symfony\Component\Uid\Uuid;

final readonly class InventoryService
{
    public function __construct(private Connection $db) {}

    public function catalogue(string $store, string $search = '', int $page = 1): array
    {
        return $this->db->fetchAllAssociative(<<<'SQL'
            SELECT p.id AS product_id, COALESCE(CAST(v.id AS text),'') AS variant_key, p.name,
                v.name AS variant_name, COALESCE(v.sku,p.sku,'') AS sku, i.id AS item_id, COALESCE(i.tracked,FALSE) AS tracked,
                COALESCE(SUM(b.on_hand),0) AS on_hand, COALESCE(SUM(b.reserved),0) AS reserved
            FROM products p LEFT JOIN product_variants v ON v.product_id=p.id AND p.pricing_mode<>'simple' AND (v.active=TRUE OR EXISTS(SELECT 1 FROM stock_items old WHERE old.store_id=p.store_id AND old.product_id=p.id AND old.variant_key=CAST(v.id AS text)))
            LEFT JOIN stock_items i ON i.store_id=p.store_id AND i.product_id=p.id AND i.variant_key=COALESCE(CAST(v.id AS text),'')
            LEFT JOIN stock_balances b ON b.item_id=i.id
            WHERE p.store_id=:store AND (p.pricing_mode='simple' OR v.id IS NOT NULL) AND (p.name ILIKE :search OR p.sku ILIKE :search OR v.sku ILIKE :search)
            GROUP BY p.id,v.id,i.id ORDER BY p.name,p.id,v.name,v.id LIMIT 51 OFFSET :offset
            SQL, ['store' => $store, 'search' => '%'.mb_substr($search, 0, 100).'%', 'offset' => (max(1, $page)-1)*50], ['offset' => \Doctrine\DBAL\ParameterType::INTEGER]);
    }

    public function directories(string $store): array
    {
        return ['warehouses' => $this->db->fetchAllAssociative('SELECT * FROM stock_warehouses WHERE store_id=? ORDER BY name', [$store]), 'suppliers' => $this->db->fetchAllAssociative('SELECT * FROM stock_suppliers WHERE store_id=? ORDER BY name', [$store])];
    }

    public function available(string $store,string $product,?string $variant): ?int
    {
        $row=$this->db->fetchAssociative('SELECT i.tracked,COALESCE(SUM(b.on_hand-b.reserved),0) AS available FROM stock_items i LEFT JOIN stock_balances b ON b.item_id=i.id WHERE i.store_id=? AND i.product_id=? AND i.variant_key=? GROUP BY i.id',[$store,$product,$variant ?? '']);
        return $row && $row['tracked'] ? (int)$row['available'] : null;
    }

    public function directory(string $store, string $kind, string $name, string $contact = ''): void
    {
        $name = trim($name);
        if ($name === '' || mb_strlen($name)>120 || mb_strlen($contact)>250) throw new \DomainException('Укажите название до 120 символов и контакт до 250 символов.');
        $table = match ($kind) { 'warehouse' => 'stock_warehouses', 'supplier' => 'stock_suppliers', default => throw new \DomainException('Неизвестный справочник.') };
        $data = ['id' => Uuid::v7()->toRfc4122(), 'store_id' => $store, 'name' => $name];
        if ($kind === 'supplier') $data['contact'] = trim($contact);
        try { $this->db->insert($table, $data); } catch (\Doctrine\DBAL\Exception\UniqueConstraintViolationException) { throw new \DomainException('Такое название уже есть.'); }
    }

    public function updateDirectory(string $store,string $kind,string $id,string $name,string $contact,bool $active): void
    {
        $name=trim($name);
        if (!Uuid::isValid($id) || $name==='' || mb_strlen($name)>120 || mb_strlen($contact)>250) throw new \DomainException('Проверьте название и контакт.');
        $table=match($kind){'warehouse'=>'stock_warehouses','supplier'=>'stock_suppliers',default=>throw new \DomainException('Неизвестный справочник.')};
        try {
            $this->db->transactional(function () use($store,$kind,$id,$name,$contact,$active,$table):void {
                if (!$this->db->fetchOne('SELECT id FROM '.$table.' WHERE store_id=? AND id=? FOR UPDATE',[$store,$id])) throw new \DomainException('Запись не найдена.');
                if ($kind==='warehouse' && !$active && $this->db->fetchOne('SELECT 1 FROM stock_balances WHERE store_id=? AND warehouse_id=? AND (on_hand>0 OR reserved>0)',[$store,$id])) throw new \DomainException('Сначала освободите остатки и резервы склада.');
                $data=['name'=>$name,'active'=>$active];if($kind==='supplier')$data['contact']=trim($contact);
                $this->db->update($table,$data,['store_id'=>$store,'id'=>$id],['active'=>\Doctrine\DBAL\ParameterType::BOOLEAN]);
            });
        } catch (\Doctrine\DBAL\Exception\UniqueConstraintViolationException) { throw new \DomainException('Такое название уже есть.'); }
    }

    public function tracking(string $store, string $product, string $variant, bool $tracked): void
    {
        if (!Uuid::isValid($product) || ($variant !== '' && !Uuid::isValid($variant))) throw new \DomainException('Товар или вариант не найден.');
        $this->db->transactional(function () use ($store, $product, $variant, $tracked): void {
            $item = $this->item($store, $product, $variant);
            if (!$tracked && (int)$this->db->fetchOne('SELECT COALESCE(SUM(reserved),0) FROM stock_balances WHERE item_id=?', [$item])>0) throw new \DomainException('Сначала завершите или отмените заказы с резервом этого товара.');
            $this->db->update('stock_items', ['tracked' => $tracked], ['id' => $item], ['tracked' => \Doctrine\DBAL\ParameterType::BOOLEAN]);
        });
    }

    public function post(string $store, string $actor, array $input): string
    {
        $kind = (string)($input['kind'] ?? '');
        $key = (string)($input['request_key'] ?? '');
        $qty = filter_var($input['quantity'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 1000000]]);
        $reason = trim((string)($input['reason'] ?? ''));
        $warehouse = (string)($input['warehouse'] ?? '');
        $destination = $kind === 'transfer' ? (string)($input['destination'] ?? '') : null;
        $product = (string)($input['product'] ?? ''); $variant = (string)($input['variant'] ?? '');
        $supplier = $kind === 'receipt' && ($input['supplier'] ?? '') !== '' ? (string)$input['supplier'] : null;
        $cost = ($input['cost'] ?? '') === '' ? null : filter_var($input['cost'], FILTER_VALIDATE_INT, ['options'=>['min_range'=>0,'max_range'=>1000000000]]);
        if (!in_array($kind, ['receipt','writeoff','transfer'], true) || !Uuid::isValid($key) || !Uuid::isValid($product) || !Uuid::isValid($warehouse) || ($variant !== '' && !Uuid::isValid($variant)) || $qty === false || $reason === '' || mb_strlen($reason)>500 || $cost === false) throw new \DomainException('Проверьте товар, склад, количество и основание операции.');
        if ($destination !== null && (!Uuid::isValid($destination) || $destination === $warehouse)) throw new \DomainException('Выберите другой склад назначения.');
        if ($supplier !== null && !Uuid::isValid($supplier)) throw new \DomainException('Поставщик не найден.');
        $fingerprint = hash('sha256', json_encode([$kind,$qty,$reason,$warehouse,$destination,$product,$variant,$supplier,$cost], JSON_THROW_ON_ERROR));
        return $this->db->transactional(function () use ($store,$actor,$key,$fingerprint,$kind,$qty,$reason,$warehouse,$destination,$product,$variant,$supplier,$cost): string {
            $this->lock($store, 'document:'.$key);
            $existing = $this->db->fetchAssociative('SELECT id,fingerprint FROM stock_documents WHERE store_id=? AND request_key=?', [$store,$key]);
            if ($existing) { if (!hash_equals($existing['fingerprint'],$fingerprint)) throw new \DomainException('Эта форма уже использована. Обновите страницу.'); return $existing['id']; }
            $item = $this->item($store,$product,$variant);
            $warehouses=array_filter([$warehouse,$destination]);sort($warehouses);
            foreach ($warehouses as $w) {
                if (!$this->db->fetchOne('SELECT id FROM stock_warehouses WHERE store_id=? AND id=? AND active=TRUE FOR UPDATE',[$store,$w])) throw new \DomainException('Склад не найден.');
            }
            if ($supplier !== null && !$this->db->fetchOne('SELECT id FROM stock_suppliers WHERE store_id=? AND id=? AND active=TRUE',[$store,$supplier])) throw new \DomainException('Поставщик не найден.');
            $this->db->update('stock_items',['tracked'=>true],['id'=>$item],['tracked'=>\Doctrine\DBAL\ParameterType::BOOLEAN]);
            $id = Uuid::v7()->toRfc4122();
            $this->db->insert('stock_documents',['id'=>$id,'store_id'=>$store,'request_key'=>$key,'kind'=>$kind,'reason'=>$reason,'supplier_id'=>$supplier,'purchase_cost_minor'=>$cost,'actor'=>$actor,'fingerprint'=>$fingerprint]);
            $this->move($store,$item,$warehouse,$kind === 'receipt' ? $qty : -$qty,0,$kind,$id);
            if ($destination !== null) $this->move($store,$item,$destination,$qty,0,$kind,$id);
            return $id;
        });
    }

    public function reserve(string $order, CartView $cart): void
    {
        if (!$this->db->isTransactionActive()) throw new \LogicException('Reservation requires the checkout transaction.');
        $lines = $cart->items;
        usort($lines, static fn($a,$b) => strcmp($a->key,$b->key));
        foreach ($lines as $line) {
            $this->lock($cart->store->id,$line->productId.':'.($line->variantId ?? ''));
            $item = $this->db->fetchOne('SELECT id FROM stock_items WHERE store_id=? AND product_id=? AND variant_key=? AND tracked=TRUE',[$cart->store->id,$line->productId,$line->variantId ?? '']);
            if (!$item) continue;
            if ($this->db->fetchOne('SELECT 1 FROM stock_reservations WHERE order_id=? AND item_id=?',[$order,$item])) continue;
            $balances = $this->db->fetchAllAssociative('SELECT * FROM stock_balances WHERE item_id=? ORDER BY warehouse_id FOR UPDATE',[$item]);
            $available = array_sum(array_map(static fn($b)=>(int)$b['on_hand']-(int)$b['reserved'],$balances));
            if ($available < $line->quantity) throw new InvalidCheckout('stock', 'Недостаточно товара «'.$line->productName.'»'.($line->variantName ? ' ('.$line->variantName.')' : '').'. Доступно: '.$available.'.');
            $remaining=$line->quantity;
            foreach ($balances as $b) {
                $take=min($remaining,(int)$b['on_hand']-(int)$b['reserved']); if ($take<=0) continue;
                $this->move($cart->store->id,$item,$b['warehouse_id'],0,$take,'reserve',null,$order);
                $this->db->insert('stock_reservations',['store_id'=>$cart->store->id,'order_id'=>$order,'item_id'=>$item,'warehouse_id'=>$b['warehouse_id'],'quantity'=>$take]);
                $remaining-=$take; if ($remaining===0) break;
            }
        }
    }

    public function settle(string $store, string $order, string $status): void
    {
        if (!in_array($status,['cancelled','shipped','completed'],true)) return;
        if (!$this->db->isTransactionActive()) throw new \LogicException('Settlement requires the order transaction.');
        $rows=$this->db->fetchAllAssociative("SELECT * FROM stock_reservations WHERE store_id=? AND order_id=? AND state='reserved' ORDER BY item_id,warehouse_id FOR UPDATE",[$store,$order]);
        foreach ($rows as $r) {
            // The same item lock is used by checkout, manual documents and fulfilment.
            $sku=$this->db->fetchAssociative('SELECT product_id,variant_key FROM stock_items WHERE id=?',[$r['item_id']]);
            $this->lock($store,$sku['product_id'].':'.$sku['variant_key']);
            $cancel=$status==='cancelled'; $q=(int)$r['quantity'];
            $this->move($store,$r['item_id'],$r['warehouse_id'],$cancel ? 0 : -$q,-$q,$cancel ? 'release' : 'consume',null,$order);
            $this->db->update('stock_reservations',['state'=>$cancel ? 'released' : 'consumed'],['order_id'=>$order,'item_id'=>$r['item_id'],'warehouse_id'=>$r['warehouse_id']]);
        }
    }

    public function history(string $store): array
    {
        return $this->db->fetchAllAssociative('SELECT m.*,p.name,v.name AS variant_name,w.name AS warehouse,d.reason,d.actor FROM stock_movements m JOIN stock_items i ON i.id=m.item_id JOIN products p ON p.id=i.product_id LEFT JOIN product_variants v ON CAST(v.id AS text)=i.variant_key JOIN stock_warehouses w ON w.id=m.warehouse_id LEFT JOIN stock_documents d ON d.id=m.document_id WHERE m.store_id=? ORDER BY m.id DESC LIMIT 100',[$store]);
    }

    public function importSnapshot(string $store,string $product,string $variant,string $warehouse,?int $onHand,?string $external,string $jobKey,string $actor): void
    {
        $this->db->transactional(function () use($store,$product,$variant,$warehouse,$onHand,$external,$jobKey,$actor):void {
            $item=$this->item($store,$product,$variant);
            if ($external!==null && $external!=='') {
                if (mb_strlen($external)>160) throw new \DomainException('Внешний Ид слишком длинный.');
                $other=$this->db->fetchOne('SELECT id FROM stock_items WHERE store_id=? AND external_id=? AND id<>?',[$store,$external,$item]);
                if ($other) throw new \DomainException('Этот внешний Ид уже связан с другим товаром.');
                $this->db->update('stock_items',['external_id'=>$external],['id'=>$item]);
            }
            if ($onHand===null) return;
            if (!$this->db->fetchOne('SELECT id FROM stock_warehouses WHERE store_id=? AND id=? AND active=TRUE FOR UPDATE',[$store,$warehouse])) throw new \DomainException('Склад не найден.');
            if ($this->db->fetchOne('SELECT id FROM stock_documents WHERE store_id=? AND request_key=?',[$store,$jobKey])) return;
            $this->db->executeStatement('INSERT INTO stock_balances(store_id,item_id,warehouse_id) VALUES (?,?,?) ON CONFLICT DO NOTHING',[$store,$item,$warehouse]);
            $balance=$this->db->fetchAssociative('SELECT on_hand,reserved FROM stock_balances WHERE item_id=? AND warehouse_id=? FOR UPDATE',[$item,$warehouse]);
            if ($onHand<(int)$balance['reserved']) throw new \DomainException('Входящий физический остаток меньше резерва заказов. Сверьте источник данных.');
            $delta=$onHand-(int)$balance['on_hand'];
            $id=Uuid::v7()->toRfc4122();
            $this->db->insert('stock_documents',['id'=>$id,'store_id'=>$store,'request_key'=>$jobKey,'kind'=>'import','reason'=>'Импорт физического остатка','actor'=>$actor,'fingerprint'=>hash('sha256',(string)$onHand)]);
            $this->db->update('stock_items',['tracked'=>true],['id'=>$item],['tracked'=>\Doctrine\DBAL\ParameterType::BOOLEAN]);
            $this->move($store,$item,$warehouse,$delta,0,'import',$id);
        });
    }

    private function item(string $store,string $product,string $variant): string
    {
        $mode=$this->db->fetchOne('SELECT pricing_mode FROM products WHERE store_id=? AND id=? FOR UPDATE',[$store,$product]);
        if (!$mode) throw new \DomainException('Товар не найден.');
        if ($mode!=='simple' && $variant==='') throw new \DomainException('Выберите конкретный вариант товара. Общая карточка не является отдельной складской позицией.');
        if ($mode==='simple' && $variant!=='') throw new \DomainException('У обычного товара нет доступных вариантов.');
        $this->lock($store,$product.':'.$variant);
        if ($variant !== '' && !$this->db->fetchOne('SELECT id FROM product_variants WHERE product_id=? AND id=?',[$product,$variant])) throw new \DomainException('Вариант не найден.');
        $id=Uuid::v7()->toRfc4122();
        $this->db->executeStatement('INSERT INTO stock_items (id,store_id,product_id,variant_key) VALUES (?,?,?,?) ON CONFLICT (store_id,product_id,variant_key) DO NOTHING',[$id,$store,$product,$variant]);
        return (string)$this->db->fetchOne('SELECT id FROM stock_items WHERE store_id=? AND product_id=? AND variant_key=?',[$store,$product,$variant]);
    }

    private function move(string $store,string $item,string $warehouse,int $onHand,int $reserved,string $kind,?string $document=null,?string $order=null): void
    {
        $this->db->executeStatement('INSERT INTO stock_balances (store_id,item_id,warehouse_id) VALUES (?,?,?) ON CONFLICT DO NOTHING',[$store,$item,$warehouse]);
        $updated=$this->db->executeStatement('UPDATE stock_balances SET on_hand=on_hand+:q,reserved=reserved+:r WHERE item_id=:i AND warehouse_id=:w AND on_hand+:q BETWEEN 0 AND 100000000 AND reserved+:r >= 0 AND on_hand+:q >= reserved+:r',['q'=>$onHand,'r'=>$reserved,'i'=>$item,'w'=>$warehouse]);
        if ($updated!==1) throw new \DomainException('Недостаточно свободного остатка. Зарезервированные товары списать или переместить нельзя.');
        $this->db->insert('stock_movements',['store_id'=>$store,'item_id'=>$item,'warehouse_id'=>$warehouse,'document_id'=>$document,'order_id'=>$order,'kind'=>$kind,'quantity_delta'=>$onHand,'reserved_delta'=>$reserved]);
    }

    private function lock(string $store,string $key): void
    {
        $this->db->executeQuery('SELECT pg_advisory_xact_lock(hashtextextended(?,0))',['stock:'.$store.':'.$key]);
    }
}
