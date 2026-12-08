(() => {
    document.querySelectorAll('[data-existing-variant]').forEach(editor => {
        const toggle = editor.querySelector('[data-variant-active-toggle]');
        const field = editor.querySelector('form[data-variant-id] input[name=active]');
        if (!toggle || !field) return;
        const form = field.form;
        const error = editor.querySelector('[data-variant-visibility-error]');
        let active = field.checked;
        let pending = false;
        const render = () => {
            field.checked = active;
            toggle.setAttribute('aria-pressed', String(active));
            toggle.title = active ? 'Опубликован - скрыть вариант' : 'Скрыт - опубликовать вариант';
            toggle.setAttribute('aria-label', (active ? 'Опубликован: ' : 'Скрыт: ') + form.elements.name.value);
        };
        const save = async next => {
            if (pending) return;
            pending = true; toggle.disabled = true; field.disabled = true;
            toggle.setAttribute('aria-busy', 'true'); error.hidden = true;
            const controller = new AbortController();
            const timeout = setTimeout(() => controller.abort(), 15000);
            try {
                const response = await fetch(toggle.dataset.visibilityUrl, {method: 'POST', credentials: 'same-origin', redirect: 'error', cache: 'no-store', signal: controller.signal, headers: {Accept: 'application/json'}, body: new URLSearchParams({_token: form.elements._token.value, active: next ? '1' : '0'})});
                const result = await response.json();
                if (!response.ok || result.variantId !== form.dataset.variantId || result.active !== next) throw new Error(result.error || 'Не удалось сохранить статус. Повторите попытку.');
                active = result.active;
            } catch (failure) {
                error.textContent = failure.name === 'AbortError' || failure instanceof SyntaxError || failure instanceof TypeError ? 'Нет подтверждения от сервера. Повторите попытку.' : failure.message;
                error.hidden = false;
            } finally {
                clearTimeout(timeout); render(); pending = false; toggle.disabled = false; field.disabled = false; toggle.removeAttribute('aria-busy');
            }
        };
        toggle.addEventListener('click', event => { event.preventDefault(); event.stopPropagation(); save(!active); });
        toggle.addEventListener('keydown', event => event.stopPropagation());
        field.addEventListener('change', () => save(field.checked));
        form.addEventListener('submit', event => { if (pending) event.preventDefault(); });
        toggle.disabled = false; render();
    });
    'use strict';

    const publicationPanel = document.querySelector('[data-product-publication-panel]');
    if (publicationPanel) {
        document.documentElement.classList.add('has-product-publication-panel');
        const productNotice = document.querySelector('[data-product-notice]');
        const measurePanel = () => {
            const compact = matchMedia('(max-width: 999px)').matches;
            const box = publicationPanel.getBoundingClientRect();
            const noticeBox = productNotice?.isConnected ? productNotice.getBoundingClientRect() : null;
            const overlap = noticeBox && noticeBox.height > 0 && box.right > noticeBox.left && noticeBox.right > box.left;
            publicationPanel.style.setProperty('--product-panel-top', (overlap ? Math.max(20, noticeBox.bottom + 12) : 20) + 'px');
            document.documentElement.style.setProperty('--product-panel-height', compact ? Math.ceil(box.height) + 'px' : '0px');
        };
        const observer = new ResizeObserver(measurePanel);
        observer.observe(publicationPanel);
        if (productNotice) {
            observer.observe(productNotice);
            new MutationObserver(measurePanel).observe(productNotice.parentElement, {childList: true});
        }
        window.addEventListener('resize', measurePanel);
        measurePanel();
    }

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
        const flag = document.querySelector('[data-product-auto-slug]');
        if (flag) flag.value = automatic ? '1' : '0';
        const update = () => {
            if (!automatic) return;
            link.value = Array.from(name.value.toLowerCase(), character => letters[character] ?? character)
                .join('').normalize('NFD').replace(/[\u0300-\u036f]/g, '')
                .replace(/[^a-z0-9]+/g, '-').replace(/^-+|-+$/g, '')
                .slice(0, link.maxLength).replace(/-+$/g, '');
        };
        name.addEventListener('input', event => { if (!event.isComposing) update(); });
        name.addEventListener('compositionend', update);
        link.addEventListener('input', () => { automatic = false; if (flag) flag.value = '0'; });
        update();
    };
    initializeLink();
    const notice = document.querySelector('[data-product-notice]');
    const noticeClose = notice?.querySelector('[data-product-notice-close]');
    if (noticeClose) {
        noticeClose.hidden = false;
        noticeClose.addEventListener('click', () => {
            notice.remove();
            const url = new URL(location.href);
            url.searchParams.delete('notice');
            url.searchParams.delete('generated');
            history.replaceState(history.state, '', url);
        });
    }
    const pricingMode = document.querySelector('[data-product-pricing-mode]');
    const synchronizePricing = () => {
        if (!pricingMode) return;
        const field = document.querySelector('[data-product-price-field]');
        const input = field.querySelector('input');
        const variants = pricingMode.value === 'variants';
        input.required = !variants;
        field.querySelector('label').textContent = variants ? 'Общая цена, ₽' : 'Цена, ₽';
        document.querySelector('[data-pricing-mode-hint]').textContent = variants
            ? 'Общую цену можно оставить пустой и задать цены в вариантах. Собственные цены вариантов не меняются.'
            : 'У товара одна цена и один складской остаток.';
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
