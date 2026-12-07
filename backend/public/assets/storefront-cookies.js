(() => {
    const script = document.currentScript;
    const scope = script?.dataset.storeCookieScope;
    const banner = document.querySelector('[data-store-cookie-banner]');
    if (!scope || !banner) return;
    const key = 'shopsbox:store:' + scope + ':cookies:v1';
    const counter = Number(script.dataset.analyticsCounter);
    let analyticsLoaded = false;
    const loadAnalytics = () => {
        if (analyticsLoaded || !Number.isSafeInteger(counter) || counter < 1) return;
        analyticsLoaded = true;
        window.ym = window.ym || function () { (window.ym.a = window.ym.a || []).push(arguments); };
        window.ym.l = Date.now();
        const tag = document.createElement('script');
        tag.async = true; tag.src = 'https://mc.yandex.ru/metrika/tag.js?id=' + counter;
        document.head.append(tag);
        window.ym(counter, 'init', {ssr: true, webvisor: false, clickmap: true, ecommerce: 'dataLayer', referrer: document.referrer, url: location.href, accurateTrackBounce: true, trackLinks: true});
    };
    const choose = analytics => {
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
    if (saved?.version === 1 && typeof saved.analytics === 'boolean') { if (saved.analytics) loadAnalytics(); }
    else banner.classList.add('is-visible');
})();
