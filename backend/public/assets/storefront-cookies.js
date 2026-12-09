(() => {
    const script = document.currentScript;
    const scope = script?.dataset.storeCookieScope;
    const banner = document.querySelector('[data-store-cookie-banner]');
    if (!scope || !banner) return;
    const key = 'shopsbox:store:' + scope + ':cookies:v1';
    const counter = Number(script.dataset.analyticsCounter);
    let analyticsLoaded = false;
    let consent = false;
    const cleanUrl = value => { try { const url = new URL(value); return url.origin + url.pathname.replace(/\/orders\/[^/]+\/?$/, '/orders/confirmed'); } catch (_) { return ''; } };
    const goal = name => {
        if (consent && analyticsLoaded && script.dataset.analyticsEvents === '1') window.ym(counter, 'reachGoal', name);
    };
    const loadAnalytics = () => {
        if (analyticsLoaded || !Number.isSafeInteger(counter) || counter < 1) return;
        analyticsLoaded = true;
        window.ym = window.ym || function () { (window.ym.a = window.ym.a || []).push(arguments); };
        window.ym.l = Date.now();
        const tag = document.createElement('script');
        tag.async = true; tag.referrerPolicy = 'no-referrer'; tag.src = 'https://mc.yandex.ru/metrika/tag.js?id=' + counter;
        document.head.append(tag);
        window.ym(counter, 'init', {ssr: true, webvisor: false, clickmap: false, referrer: cleanUrl(document.referrer), url: cleanUrl(location.href), accurateTrackBounce: true, trackLinks: false});
        if (document.querySelector('[data-product-component]')) goal('product_view');
        if (document.querySelector('[data-commerce-page="cart"]')) goal('cart_view');
        const order = document.querySelector('[data-order-analytics-key]');
        if (order && script.dataset.analyticsEvents === '1') {
            const receiptKey = key + ':order:' + order.dataset.orderAnalyticsKey;
            try { if (!sessionStorage.getItem(receiptKey)) { goal('order_accepted'); sessionStorage.setItem(receiptKey, '1'); } } catch (_) { /* Do not duplicate confirmed-order goals without deduplication storage. */ }
        }
    };
    const choose = analytics => {
        consent = analytics;
        try { localStorage.setItem(key, JSON.stringify({version: 1, analytics, at: new Date().toISOString()})); } catch (_) { /* The current-page choice still applies without persistent storage. */ }
        banner.classList.remove('is-visible');
        if (analytics) loadAnalytics();
        else if (analyticsLoaded) location.reload();
    };
    banner.querySelector('[data-cookie-accept]').addEventListener('click', () => choose(true));
    banner.querySelector('[data-cookie-necessary]').addEventListener('click', () => choose(false));
    document.querySelectorAll('[data-store-cookie-open]').forEach(button => button.addEventListener('click', () => {
        banner.classList.add('is-visible'); banner.querySelector('button').focus();
    }));
    let saved = null;
    try { saved = JSON.parse(localStorage.getItem(key) || 'null'); } catch (_) { /* Invalid or unavailable storage must not enable analytics. */ }
    if (saved?.version === 1 && typeof saved.analytics === 'boolean') { consent = saved.analytics; if (saved.analytics) loadAnalytics(); }
    else banner.classList.add('is-visible');
    document.addEventListener('change', event => { if (event.target.name === 'variant_id' && event.target.value) goal('variant_selected'); });
    document.addEventListener('shopsbox:cart-updated', () => goal('cart_add'));
    document.addEventListener('shopsbox:product-preview', () => goal('product_preview'));
    document.addEventListener('shopsbox:lead-state', event => { if (event.detail?.accepted) goal('lead_accepted'); }, true);
})();
