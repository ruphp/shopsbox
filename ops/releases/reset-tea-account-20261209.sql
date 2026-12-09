\set ON_ERROR_STOP on
\if :{?reset_confirmed}
\else
\echo 'Explicit reset confirmation is required'
\quit 4
\endif
BEGIN ISOLATION LEVEL REPEATABLE READ;
SET LOCAL lock_timeout='5s';
SET LOCAL statement_timeout='30s';
SELECT set_config('shopsbox.reset_confirmed', :'reset_confirmed', true);
DO $reset$
DECLARE
    target_store uuid := '01a25ac5-5895-79e7-8d3f-2457d2f508a7';
    target_tenant uuid := '01a25ac5-5895-784f-8d3f-2457d2704ce8';
    shop stores%ROWTYPE;
    account users%ROWTYPE;
    before_others jsonb;
    after_others jsonb;
    fingerprint text := $query$
        SELECT jsonb_build_array(
            (SELECT md5(coalesce(jsonb_agg(to_jsonb(x) ORDER BY x.id)::text,'')) FROM tenants x WHERE x.id<>$1),
            (SELECT md5(coalesce(jsonb_agg(to_jsonb(x) ORDER BY x.id)::text,'')) FROM stores x WHERE x.tenant_id<>$1),
            (SELECT md5(coalesce(jsonb_agg(to_jsonb(x) ORDER BY x.id)::text,'')) FROM users x WHERE x.tenant_id<>$1),
            (SELECT md5(coalesce(jsonb_agg(to_jsonb(x) ORDER BY x.id)::text,'')) FROM products x WHERE x.store_id<>$2),
            (SELECT md5(coalesce(jsonb_agg(to_jsonb(x) ORDER BY x.id)::text,'')) FROM categories x WHERE x.store_id<>$2),
            (SELECT md5(coalesce(jsonb_agg(to_jsonb(x) ORDER BY x.id)::text,'')) FROM media_files x WHERE x.store_id<>$2),
            (SELECT md5(coalesce(jsonb_agg(to_jsonb(x) ORDER BY x.id)::text,'')) FROM roles x),
            (SELECT md5(coalesce(jsonb_agg(to_jsonb(x) ORDER BY x.id)::text,'')) FROM user_roles x WHERE x.tenant_id IS DISTINCT FROM $1),
            (SELECT md5(coalesce(jsonb_agg(to_jsonb(x) ORDER BY x.id)::text,'')) FROM product_images x JOIN products p ON p.id=x.product_id WHERE p.store_id<>$2)
        )
    $query$;
BEGIN
    IF current_setting('shopsbox.reset_confirmed')<>target_store::text THEN RAISE EXCEPTION 'Wrong reset confirmation';END IF;
    SELECT * INTO STRICT shop FROM stores WHERE id=target_store FOR UPDATE;
    IF shop.tenant_id<>target_tenant OR shop.slug<>'tea' OR shop.plan<>'free' THEN RAISE EXCEPTION 'Target store changed';END IF;
    PERFORM id FROM tenants WHERE id=target_tenant FOR UPDATE;
    IF (SELECT count(*) FROM stores WHERE tenant_id=target_tenant)<>1 OR (SELECT count(*) FROM users WHERE tenant_id=target_tenant)<>1 THEN RAISE EXCEPTION 'Account is no longer isolated';END IF;
    SELECT * INTO STRICT account FROM users WHERE tenant_id=target_tenant FOR UPDATE;
    IF NOT EXISTS(SELECT 1 FROM user_roles a JOIN roles r ON r.id=a.role_id WHERE a.user_id=account.id AND a.store_id=target_store AND a.tenant_id=target_tenant AND r.code='store_owner' AND r.scope='store') THEN RAISE EXCEPTION 'Owner assignment missing';END IF;
    IF EXISTS(SELECT 1 FROM user_roles a JOIN roles r ON r.id=a.role_id WHERE a.user_id=account.id AND (a.tenant_id IS DISTINCT FROM target_tenant OR a.store_id IS DISTINCT FROM target_store OR r.code<>'store_owner' OR r.scope<>'store')) THEN RAISE EXCEPTION 'User has other permissions';END IF;
    IF EXISTS(SELECT 1 FROM customer_orders WHERE store_id=target_store) THEN RAISE EXCEPTION 'Orders appeared after reset request';END IF;
    IF EXISTS(SELECT 1 FROM media_files WHERE store_id=target_store AND (size<>0 OR public_url NOT LIKE '/assets/demo/%')) THEN RAISE EXCEPTION 'Uploaded media requires a separate file backup';END IF;
    EXECUTE fingerprint USING target_tenant,target_store INTO before_others;
    DELETE FROM auth_codes WHERE lower(email)=lower(account.email) OR (account.verified_phone IS NOT NULL AND phone=account.verified_phone);
    DELETE FROM store_inquiry_limits WHERE store_id=target_store;
    DELETE FROM store_inquiries WHERE store_id=target_store;
    DELETE FROM tenants WHERE id=target_tenant;
    IF EXISTS(SELECT 1 FROM users WHERE id=account.id OR lower(email)=lower(account.email) OR (account.verified_phone IS NOT NULL AND verified_phone=account.verified_phone)) OR EXISTS(SELECT 1 FROM stores WHERE id=target_store OR domain='tea.shopsbox.ru' OR public_subdomain='tea') THEN RAISE EXCEPTION 'Account identity was not fully released';END IF;
    EXECUTE fingerprint USING target_tenant,target_store INTO after_others;
    IF before_others IS DISTINCT FROM after_others THEN RAISE EXCEPTION 'Another account would change; reset rolled back';END IF;
END
$reset$;
COMMIT;
SELECT 'PASS isolated tea account removed; other accounts and shared demo assets preserved';
