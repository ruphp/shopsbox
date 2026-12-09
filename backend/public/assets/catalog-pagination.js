(() => {
    const page = document.querySelector('[data-commerce-page=catalog]');
    if (!page) return;
    let pending;
    let generation = 0;
    const load = async (url, push) => {
        const component = page.querySelector('[data-catalog-component]');
        if (!component || url.pathname !== component.dataset.catalogBase || url.origin !== location.origin) { location.assign(url.href); return; }
        if (Number(url.searchParams.get('page') || 1) === 1 && page.dataset.firstSectionsReady !== '1') { location.assign(url.href); return; }
        pending?.abort(); pending = new AbortController(); const own = ++generation;
        component.setAttribute('aria-busy', 'true');
        component.querySelector('[data-catalog-status]').textContent = 'Загрузка...';
        try {
            const response = await fetch(url, { signal: pending.signal, credentials: 'same-origin', headers: { Accept: 'application/json', 'X-ShopsBox-Catalog': '1' } });
            if (!response.ok || response.redirected || !response.headers.get('content-type')?.includes('application/json')) throw new Error('catalog');
            const data = await response.json();
            const doc = new DOMParser().parseFromString(data.html, 'text/html');
            const next = doc.querySelector('[data-catalog-component]');
            if (!next || next.dataset.catalogBase !== component.dataset.catalogBase) throw new Error('catalog');
            if (own !== generation) return;
            component.replaceWith(next);
            document.dispatchEvent(new CustomEvent('shopsbox:catalog-updated', {detail: next}));
            const first = next.dataset.catalogPage === '1';
            page.querySelectorAll('[data-template-visibility=first]').forEach(section => { section.hidden = !first; });
            document.title = data.title;
            for (const [selector, value] of [['link[rel=canonical]', data.canonical], ['meta[name=description]', data.description], ['meta[name=robots]', data.robots], ['meta[property="og:title"]', data.title], ['meta[property="og:url"]', data.canonical], ['meta[property="og:description"]', data.description]]) {
                const target = document.querySelector(selector);
                if (target && typeof value === 'string') target.setAttribute(target.tagName === 'LINK' ? 'href' : 'content', value);
            }
            const normalized=new URL(data.url || url.href,location.href);
            if(normalized.origin!==location.origin || normalized.pathname!==component.dataset.catalogBase)throw new Error('catalog');
            if (push) history.pushState({ shopsboxCatalog: true }, '', normalized);
            next.focus({ preventScroll: true }); next.scrollIntoView({ block: 'start', behavior: 'instant' });
        } catch (error) {
            if (error.name !== 'AbortError' && own === generation) location.assign(url.href);
        }
    };
    page.addEventListener('click', event => {
        const link = event.target.closest('.catalog-pagination a,[data-catalog-reset]');
        if (!link || event.button !== 0 || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
        event.preventDefault(); load(new URL(link.href), true);
    });
    page.addEventListener('input',event=>{if(event.target.matches('[data-catalog-filters] [name=min],[data-catalog-filters] [name=max]'))event.target.form.elements.max.setCustomValidity('');});
    page.addEventListener('submit',event=>{
        const form=event.target.closest('[data-catalog-filters]');if(!form)return;
        event.preventDefault();if(form.dataset.preview==='1')return;
        const min=form.elements.min,max=form.elements.max;
        if(min && max && min.value!=='' && max.value!=='' && Number(min.value)>Number(max.value)){max.setCustomValidity('Цена до должна быть не меньше цены от.');max.reportValidity();return;}
        if(!form.reportValidity())return;
        const url=new URL(form.action,location.href);url.search=new URLSearchParams(new FormData(form)).toString();load(url,true);
    });
    window.addEventListener('popstate', () => load(new URL(location.href), false));
})();
