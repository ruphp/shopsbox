SELECT json_build_object(
 'stores',(SELECT md5(COALESCE(json_agg(t ORDER BY id)::text,'')) FROM stores t),
 'buyer_settings',(SELECT md5(COALESCE(json_agg(t ORDER BY store_id)::text,'')) FROM buyer_settings t),
 'buyers',(SELECT md5(COALESCE(json_agg(t ORDER BY id)::text,'')) FROM store_buyers t),
 'products',(SELECT COALESCE(json_agg(p ORDER BY p.id),'[]'::json) FROM products p),
 'variants',(SELECT COALESCE(json_agg(v ORDER BY v.id),'[]'::json) FROM product_variants v),
 'product_images',(SELECT md5(COALESCE(json_agg(t ORDER BY id)::text,'')) FROM product_images t),
 'media_files',(SELECT md5(COALESCE(json_agg(t ORDER BY id)::text,'')) FROM media_files t),
 'stock_items',(SELECT md5(COALESCE(json_agg(t ORDER BY id)::text,'')) FROM stock_items t),
 'stock_balances',(SELECT md5(COALESCE(json_agg(t ORDER BY item_id,warehouse_id)::text,'')) FROM stock_balances t),
 'stock_movements',(SELECT md5(COALESCE(json_agg(t ORDER BY id)::text,'')) FROM stock_movements t),
 'stock_reservations',(SELECT md5(COALESCE(json_agg(t ORDER BY order_id,item_id,warehouse_id)::text,'')) FROM stock_reservations t),
 'customer_orders',(SELECT md5(COALESCE(json_agg(t ORDER BY id)::text,'')) FROM customer_orders t),
 'customer_order_items',(SELECT md5(COALESCE(json_agg(t ORDER BY id)::text,'')) FROM customer_order_items t),
 'merchant_pages',(SELECT md5(COALESCE(json_agg(t ORDER BY store_id,slug)::text,'')) FROM store_merchant_pages t),
 'launch_state',(SELECT md5(COALESCE(json_agg(t ORDER BY store_id)::text,'')) FROM store_launch_state t)
);
