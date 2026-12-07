(() => {
    'use strict';

    const initializeLink = () => {
        const name = document.getElementById('product-name');
        const link = document.getElementById('product-slug');
        if (!name || !link || link.dataset.productSlugAuto !== 'true') return;

        const letters = {
            '\u0430': 'a', '\u0431': 'b', '\u0432': 'v', '\u0433': 'g', '\u0434': 'd', '\u0435': 'e', '\u0451': 'yo',
            '\u0436': 'zh', '\u0437': 'z', '\u0438': 'i', '\u0439': 'y', '\u043a': 'k', '\u043b': 'l', '\u043c': 'm',
            '\u043d': 'n', '\u043e': 'o', '\u043f': 'p', '\u0440': 'r', '\u0441': 's', '\u0442': 't', '\u0443': 'u',
            '\u0444': 'f', '\u0445': 'kh', '\u0446': 'ts', '\u0447': 'ch', '\u0448': 'sh', '\u0449': 'shch', '\u044a': '',
            '\u044b': 'y', '\u044c': '', '\u044d': 'e', '\u044e': 'yu', '\u044f': 'ya'
        };
        let automatic = link.value.trim() === '';
        const update = () => {
            if (!automatic) return;
            link.value = Array.from(name.value.toLowerCase(), character => letters[character] ?? character)
                .join('').normalize('NFD').replace(/[\u0300-\u036f]/g, '')
                .replace(/[^a-z0-9]+/g, '-').replace(/^-+|-+$/g, '')
                .slice(0, link.maxLength).replace(/-+$/g, '');
        };
        name.addEventListener('input', event => { if (!event.isComposing) update(); });
        name.addEventListener('compositionend', update);
        link.addEventListener('input', () => { automatic = false; });
        update();
    };
    initializeLink();
    const pricingMode = document.querySelector('[data-product-pricing-mode]');
    const synchronizePricing = () => {
        if (!pricingMode) return;
        const field = document.querySelector('[data-product-price-field]');
        const input = field.querySelector('input');
        const individual = pricingMode.value === 'individual';
        field.hidden = individual;
        input.disabled = individual;
        input.required = !individual;
        field.querySelector('label').textContent = pricingMode.value === 'shared' ? 'Общая цена, ₽' : 'Цена, ₽';
        document.querySelector('[data-pricing-mode-hint]').textContent = pricingMode.value === 'shared'
            ? 'Общая цена используется, если у варианта не задана своя. Сохранённые собственные цены вариантов не меняются.'
            : individual ? 'Полная цена задаётся у каждого варианта в разделе «Варианты товара».' : 'У товара одна цена и один складской остаток.';
    };
    pricingMode?.addEventListener('change', synchronizePricing);
    globalThis.addEventListener?.('pageshow', synchronizePricing);
    synchronizePricing();
    document.querySelectorAll('[data-variant-price-form]').forEach(form => {
        const inherited = form.querySelector('[name=use_common_price]');
        if (!inherited) return;
        const synchronize = () => {
            form.elements.price.disabled = inherited.checked;
            form.elements.price.required = !inherited.checked;
        };
        inherited.addEventListener('change', synchronize);
        globalThis.addEventListener?.('pageshow', synchronize);
        synchronize();
    });

    const articles = document.querySelector('[data-product-articles]');
    const controllers = new Set();
    globalThis.addEventListener?.('pagehide', () => { controllers.forEach(controller => controller.abort()); });
    document.querySelectorAll('[data-article-generate]').forEach(button => {
        const field = document.getElementById(button.dataset.articleGenerate);
        if (!field) return;
        let generated = null;
        let pending = false;
        let revision = 0;
        const supported = Boolean(articles?.dataset.articleEndpoint && articles?.dataset.articleToken);
        const status = document.createElement('span');
        status.className = 'field-hint article-status-error';
        status.setAttribute('role', 'status');
        status.hidden = true;
        field.closest('.form-field')?.append(status);
        const synchronize = () => {
            const manual = field.value.trim() !== '' && field.value !== generated;
            button.disabled = !supported || manual || pending;
            button.setAttribute('aria-busy', String(pending));
            button.title = manual ? button.dataset.busyTitle : button.dataset.readyTitle;
        };
        const generate = async focus => {
            if (!supported || pending || (field.value.trim() !== '' && field.value !== generated)) return;
            const expectedRevision = revision;
            const expectedValue = field.value;
            const controller = new AbortController();
            controllers.add(controller);
            pending = true;
            status.hidden = true;
            synchronize();
            try {
                const endpoint = new URL(articles.dataset.articleEndpoint, location.href);
                if (endpoint.origin !== location.origin) throw new Error('Invalid article endpoint');
                let candidate;
                for (let attempt = 0; attempt < 16; attempt++) {
                    const response = await fetch(endpoint, {method: 'POST', credentials: 'same-origin', redirect: 'error', cache: 'no-store', signal: controller.signal, headers: {Accept: 'application/json'}, body: new URLSearchParams({_token: articles.dataset.articleToken})});
                    if (!response.ok) throw new Error('Article generation failed');
                    const data = await response.json();
                    if (typeof data.article !== 'string' || !/^[1-9]\d{0,17}$/.test(data.article)) throw new Error('Invalid article response');
                    if (revision !== expectedRevision || field.value !== expectedValue || controller.signal.aborted) return;
                    const used = new Set(Array.from(document.querySelectorAll('input[name="sku"]')).filter(input => input !== field).map(input => input.value.trim()));
                    if (!used.has(data.article)) { candidate = data.article; break; }
                }
                if (!candidate) throw new Error('Article collision');
                generated = candidate;
                field.value = candidate;
                field.dispatchEvent(new Event('input', {bubbles: true}));
                field.dispatchEvent(new Event('change', {bubbles: true}));
                if (focus && (document.activeElement === button || document.activeElement === field)) { field.focus(); field.select(); }
            } catch (error) {
                if (error.name !== 'AbortError' && revision === expectedRevision) {
                    status.textContent = articles.dataset.articleError;
                    status.hidden = false;
                }
            } finally {
                controllers.delete(controller);
                pending = false;
                synchronize();
            }
        };
        field.addEventListener('input', () => { revision++; status.hidden = true; synchronize(); });
        field.addEventListener('change', synchronize);
        button.addEventListener('click', () => generate(true));
        if (field.dataset.articleAuto === 'true' && field.value.trim() === '') generate(false);
        synchronize();
    });
})();
