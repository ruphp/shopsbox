\set ON_ERROR_STOP on
BEGIN ISOLATION LEVEL REPEATABLE READ;
SET LOCAL lock_timeout='5s';
SET LOCAL statement_timeout='30s';
DO $reset$
DECLARE
    target uuid := '01a25b38-98fe-773a-b798-07eb9331570b';
    tenant uuid := '01a25b38-98fe-74ca-b798-07eb928c1b9a';
    account users%ROWTYPE;
    before_others jsonb;
    after_others jsonb;
    table_name text;
    fingerprint text := $query$
        SELECT jsonb_build_array(
          (SELECT md5(coalesce(jsonb_agg(to_jsonb(x) ORDER BY x.id)::text,'')) FROM stores x WHERE x.id<>$1),
          (SELECT md5(coalesce(jsonb_agg(to_jsonb(x) ORDER BY x.id)::text,'')) FROM users x),
          (SELECT md5(coalesce(jsonb_agg(to_jsonb(x) ORDER BY x.id)::text,'')) FROM tenants x),
          (SELECT md5(coalesce(jsonb_agg(to_jsonb(x) ORDER BY x.id)::text,'')) FROM user_roles x),
          (SELECT md5(coalesce(jsonb_agg(to_jsonb(x) ORDER BY x.id)::text,'')) FROM products x WHERE x.store_id<>$1),
          (SELECT md5(coalesce(jsonb_agg(to_jsonb(x) ORDER BY x.id)::text,'')) FROM categories x WHERE x.store_id<>$1),
          (SELECT md5(coalesce(jsonb_agg(to_jsonb(x) ORDER BY x.id)::text,'')) FROM media_files x WHERE x.store_id<>$1),
          (SELECT md5(coalesce(jsonb_agg(to_jsonb(x) ORDER BY x.id)::text,'')) FROM customer_orders x)
        )
    $query$;
BEGIN
    IF current_setting('shopsbox.confirm_reset',true) IS DISTINCT FROM target::text THEN RAISE EXCEPTION 'Explicit target confirmation required';END IF;
    PERFORM id FROM stores WHERE id=target AND tenant_id=tenant FOR UPDATE;
    IF NOT FOUND THEN RAISE EXCEPTION 'Target missing';END IF;
    SELECT * INTO STRICT account FROM users WHERE id='01a25b38-98fe-7866-b798-07eb939edd6d' AND tenant_id=tenant FOR UPDATE;
    IF account.verified_phone IS NULL OR account.password_hash IS NULL THEN RAISE EXCEPTION 'Verified access missing';END IF;
    IF (SELECT count(*) FROM stores WHERE tenant_id=tenant)<>1 OR (SELECT count(*) FROM users WHERE tenant_id=tenant)<>1 THEN RAISE EXCEPTION 'Account scope changed';END IF;
    IF NOT EXISTS(SELECT 1 FROM user_roles a JOIN roles r ON r.id=a.role_id WHERE a.user_id=account.id AND a.store_id=target AND r.code='store_owner') THEN RAISE EXCEPTION 'Owner assignment missing';END IF;
    IF EXISTS(SELECT 1 FROM customer_orders WHERE store_id=target) OR EXISTS(SELECT 1 FROM stock_documents WHERE store_id=target) OR EXISTS(SELECT 1 FROM stock_movements WHERE store_id=target) OR EXISTS(SELECT 1 FROM store_buyers WHERE store_id=target) THEN RAISE EXCEPTION 'Commerce data appeared; reset must be reviewed';END IF;
    IF EXISTS(SELECT 1 FROM products p JOIN stores s ON s.id=p.store_id WHERE p.store_id=target AND NOT EXISTS(SELECT 1 FROM json_array_elements_text(coalesce(s.theme_settings->'starter_product_ids','[]'::json)) x WHERE x.value=p.id::text)) THEN RAISE EXCEPTION 'Own products appeared; reset must be reviewed';END IF;
    EXECUTE fingerprint USING target INTO before_others;
    FOREACH table_name IN ARRAY ARRAY['stock_reservations','stock_balances','stock_items','one_c_uploads','one_c_connections','commerce_jobs','store_shipping_offers','store_checkout_shipping','store_shipping_connections','store_delivery_settings','store_coupons','store_inquiry_limits','store_inquiries','store_appearance_revisions','store_merchant_pages','store_section_library','store_launch_state','store_variant_generation_state'] LOOP
        EXECUTE format('DELETE FROM %I WHERE store_id=$1',table_name) USING target;
    END LOOP;
    DELETE FROM products WHERE store_id=target;
    DELETE FROM categories WHERE store_id=target;
    DELETE FROM media_files WHERE store_id=target;
    DELETE FROM store_media_folders WHERE store_id=target;
    UPDATE stores SET name='Новый магазин',status='draft',public_description=NULL,contact_email=NULL,contact_phone=NULL,
        contact_city=NULL,contact_address=NULL,seller_legal_name=NULL,seller_inn=NULL,seller_legal_text=NULL,delivery_text=NULL,payment_text=NULL,
        theme_settings='{"launch_setup":{"version":3,"account_review_required":true},"starter_preset":true,"configured":false}'::json,
        publication_owner_name=NULL,publication_email=NULL,publication_phone=NULL,public_subdomain=NULL,publication_status='draft',
        publication_terms_accepted_at=NULL,publication_reviewed_by=NULL,publication_reviewed_at=NULL,publication_review_reason=NULL,updated_at=CURRENT_TIMESTAMP
        WHERE id=target AND tenant_id=tenant;
    EXECUTE fingerprint USING target INTO after_others;
    IF before_others IS DISTINCT FROM after_others THEN RAISE EXCEPTION 'Another account or preserved identity changed';END IF;
END
$reset$;
COMMIT;
SELECT 'PASS target storefront restarted with explicit account review; verified user, password, tenant, roles, plan and physical files preserved';
