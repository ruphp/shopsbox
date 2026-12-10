(() => {
    const initialize = (editor = document.querySelector('[data-appearance-editor]')) => {
    const frame = editor?.querySelector('[data-appearance-frame]');
    if (!frame) return;
    const form = editor.querySelector('form.appearance-layout');
    const stage = editor.querySelector('[data-preview-stage]');
    const viewport = editor.querySelector('[data-canvas-viewport]');
    const status = editor.querySelector('[data-preview-status]');
    const sectionOptions = editor.querySelector('.section-options');
    const surface = editor.querySelector('[data-preview-surface]');
    const product = editor.querySelector('[data-preview-product]');
    const cartPreview = editor.querySelector('[data-preview-cart]');
    let previewPage = 1;
    const viewKey = () => `${surface.value}:${product.value}:${previewPage}:${cartPreview.value}`;
    let renderedView = '';
    const surfaceUI = () => {
        editor.dataset.editSurface = surface.value;
        product.hidden = surface.value !== 'product';
        cartPreview.hidden = surface.value !== 'cart';
        const library = editor.querySelector('[data-block-library-dialog]');
        library.querySelectorAll('[data-preview-add], [data-product-block-add], [data-layout-preset], [data-library-tab=presets]').forEach(button => { button.hidden = surface.value !== 'home'; });
        editor.querySelectorAll('[data-config-section]').forEach(panel => {
            panel.dataset.templateSurface ||= ['header', 'footer', 'branding'].includes(panel.dataset.configSection) || panel.dataset.configSection?.startsWith('header-') ? 'shared' : (['catalog', 'product'].includes(panel.dataset.configSection) ? panel.dataset.configSection : 'home');
        });
        sectionOptions.querySelectorAll('[data-section-control]').forEach(control => { control.dataset.templateSurface ||= 'home'; });
    };
    surfaceUI();
    const controls = () => [...sectionOptions.querySelectorAll('[data-section-control]')];
    const controlFor = name => controls().find(control => control.dataset.sectionControl === name);
    const enabled = control => control.querySelector('input[type=checkbox]').checked;
    const snapshot = () => { const data = new FormData(form); data.delete('_token'); data.delete('appearance_version'); data.delete('editing_token'); return new URLSearchParams(data).toString(); };
    let initial = editor.dataset.appearanceSaved || snapshot();
    editor.dataset.appearanceSaved = initial;
    let rendered = '';
    let selected = '';
    let timer;
    let pending;
    let revision = 0;
    let scrollY = Number(editor.dataset.canvasScroll || 0);
    let focusSurface = '';
    let submitting = false;
    let dragging = false;
    const setStatus = (text, error = false) => {
        status.textContent = text;
        status.classList.toggle('is-error', error);
    };
    const fit = () => {
        const width = { desktop: 1280, tablet: 768, mobile: 390 }[stage.dataset.previewDevice] || 1280;
        const scale = Math.min(1, Math.max(1, stage.clientWidth - 16) / width);
        const height = Math.max(360, stage.clientHeight - 16);
        viewport.style.width = `${width * scale}px`;
        viewport.style.height = `${height}px`;
        frame.style.width = `${width}px`;
        frame.style.height = `${height / scale}px`;
        frame.style.transform = `scale(${scale})`;
    };
    const syncSlide = () => {
        const slides = [...editor.querySelectorAll('[data-hero-slide]')];
        const index = slides.findIndex(slide => slide.classList.contains('is-active'));
        frame.contentDocument?.querySelector(`[data-slider-dot="${Math.max(0, index)}"]`)?.click();
    };
    const select = (name, node = '') => {
        selected = name;
        frame.contentDocument?.querySelectorAll('[data-storefront-section]').forEach(section => section.classList.toggle('is-builder-selected', section.dataset.storefrontSection === name));
        const panel = [...editor.querySelectorAll('[data-config-section]')].find(item => item.dataset.configSection === name);
        if (!panel) return;
        const targetSurface = panel.dataset.templateSurface;
        if (targetSurface && targetSurface !== 'shared' && targetSurface !== surface.value) { surface.value = targetSurface; surface.dispatchEvent(new Event('change')); }
        if (editor.dataset.navigationReady === '1') {
            editor.dispatchEvent(new CustomEvent('appearance:navigate', { detail: { name, node } }));
            return;
        }
        editor.querySelector(`[data-editor-tab="${panel.dataset.editorPanel || 'layout'}"]`).click();
        editor.querySelectorAll('.appearance-group').forEach(other => {
            if (other !== panel && other.dataset.editorPanel === panel.dataset.editorPanel && !other.classList.contains('is-collapsed')) other.querySelector(':scope > legend')?.click();
        });
        if (panel.classList.contains('is-collapsed')) panel.querySelector(':scope > legend').click();
        panel.scrollIntoView({ block: 'nearest', behavior: 'smooth' });
    };
    const sectionsChanged = () => editor.dispatchEvent(new Event('appearance:sections-changed'));
    const move = (name, direction) => {
        const items = controls().filter(enabled);
        const control = controlFor(name);
        const target = items[items.indexOf(control) + direction];
        const fixedHero = (form.elements.home_layout?.value || 'classic') === 'classic';
        if (!target || (fixedHero && (name === 'hero' || target.dataset.sectionControl === 'hero'))) return;
        sectionOptions.insertBefore(direction < 0 ? control : target, direction < 0 ? target : control);
        sectionsChanged();
    };
    const prepareFrame = () => {
        if (editor.dataset.merchantPageActive === '1') { fit(); return; }
        const document = frame.contentDocument;
        if (!document?.querySelector('.storefront-page')) { setStatus('Предпросмотр недоступен. Обновите страницу.', true); return; }
        frame.classList.add('is-ready');
        document.querySelectorAll('[data-storefront-section]').forEach(section => {
            const name = section.dataset.storefrontSection;
            if (['header','footer'].includes(name) || section.closest('[data-layout-element]')) {
                section.classList.remove('is-builder-section','is-builder-selected');
                section.querySelector(':scope > .builder-section-tools')?.remove();
                return;
            }
            section.classList.add('is-builder-section');
            section.classList.toggle('is-builder-selected', name === selected);
            section.querySelector(':scope > .builder-section-tools')?.remove();
            const toolbar = document.createElement('div');
            toolbar.className = 'builder-section-tools';
            toolbar.setAttribute('aria-label', 'Управление блоком');
            const freeHero = name === 'hero' && form.elements.home_layout?.value === 'free';
            const required = ['layout:shopsbox-system-catalog', 'layout:shopsbox-system-product', 'layout:shopsbox-system-cart'].includes(name);
            const actions = required ? ['edit'] : name.startsWith('layout:') ? ['edit','copy','delete'] : freeHero ? ['edit','hide'] : ['hero', 'header', 'footer', 'catalog', 'product'].includes(name) ? ['edit'] : ['edit', 'hide'];
            const icons = { copy:'copy',delete:'trash-2', edit: 'pencil', hide: 'eye-off' };
            const labels = { copy:'Копировать секцию',delete:'Удалить секцию', edit: 'Редактировать блок', hide: 'Скрыть блок' };
            actions.forEach(action => {
                const button = document.createElement('button');
                button.type = 'button';
                button.dataset.builderAction = action;
                button.title = labels[action];
                button.setAttribute('aria-label', labels[action]);
                const image = document.createElement('img');
                image.src = `/assets/editor-icons/${icons[action]}.svg`;
                image.alt = '';
                button.appendChild(image);
                button.draggable = action === 'drag';
                const items = controls().filter(enabled);
                const index = items.indexOf(controlFor(name));
                button.disabled = (action === 'up' && index <= 1) || (action === 'down' && index === items.length - 1);
                toolbar.appendChild(button);
            });
            section.appendChild(toolbar);
        });
        if (document.documentElement.dataset.builderReady !== '1') {
            document.documentElement.dataset.builderReady = '1';
            document.addEventListener('click', event => {
                const pagination = event.target.closest('.catalog-pagination a');
                if (pagination) {
                    event.preventDefault();
                    if (surface.value === 'catalog') {
                        previewPage = Number(new URL(pagination.href).searchParams.get('page') || 1);
                        scrollY = 0; schedule(true);
                    }
                    return;
                }
                if (event.target.closest('[data-layout-element]')) return;
                const action = event.target.closest('[data-builder-action]')?.dataset.builderAction;
                const name = event.target.closest('[data-header-module]')?.dataset.headerModule || event.target.closest('[data-storefront-section]')?.dataset.storefrontSection;
                if (event.target.closest('a') || action) event.preventDefault();
                if (!name || action === 'drag') return;
                if(name.startsWith('layout:')&&['copy','delete'].includes(action)){editor.dispatchEvent(new CustomEvent('appearance:layout-command',{detail:{action,key:name.slice(7)}}));return;}
                if (action === 'up' || action === 'down') move(name, action === 'up' ? -1 : 1);
                else if (action === 'hide') {
                    const input = controlFor(name).querySelector('input[type=checkbox]');
                    input.checked = false;
                    input.dispatchEvent(new Event('change', { bubbles: true }));
                } else if (action === 'edit' || event.target.closest('a') || !event.target.closest('button, summary, details')) select(name);
            }, true);
            document.addEventListener('auxclick', event => { if (event.target.closest('a')) event.preventDefault(); });
            document.addEventListener('submit', event => event.preventDefault(), true);
            document.addEventListener('dragstart', event => event.preventDefault());
        }
        const position = focusSurface === 'footer' ? document.querySelector('.storefront-footer') : document.querySelector('[data-storefront-position="' + focusSurface + '"]');
        if (position) position.scrollIntoView({block:'start'});
        else frame.contentWindow.scrollTo(0, scrollY);
        focusSurface = '';
        syncSlide();
        fit();
        editor.dispatchEvent(new CustomEvent('appearance:canvas-ready', { detail: { frame } }));
    };
    const refresh = async () => {
        if (editor.dataset.merchantPageActive === '1') return;
        const version = revision;
        const sent = snapshot();
        const sentView = viewKey();
        pending = new AbortController();
        try {
            const url = new URL(frame.getAttribute('src'), location.href);
            if (surface.value !== 'home') url.searchParams.set('surface', surface.value);
            if (surface.value === 'product') url.searchParams.set('product', product.value);
            if (surface.value === 'cart') url.searchParams.set('cart_preview', cartPreview.value);
            if (surface.value === 'catalog' && previewPage > 1) url.searchParams.set('page', String(previewPage));
            const response = await fetch(url, { method: 'POST', body: new FormData(form), credentials: 'same-origin', signal: pending.signal, headers: { Accept: 'text/html, application/json' } });
            if (version !== revision) return;
            if (!response.ok || response.redirected) {
                const error = response.headers.get('content-type')?.includes('application/json') ? await response.json() : null;
                throw new Error(error?.error || 'Не удалось обновить предпросмотр.');
            }
            const html = await response.text();
            if (version !== revision || sent !== snapshot() || sentView !== viewKey()) return;
            scrollY = focusSurface ? 0 : frame.contentWindow.scrollY;
            frame.classList.remove('is-ready');
            frame.srcdoc = html;
            rendered = sent;
            renderedView = sentView;
            setStatus(sent === initial ? 'Готово' : 'Не сохранено');
        } catch (error) {
            if (error.name !== 'AbortError' && version === revision) setStatus(error instanceof TypeError ? 'Нет связи с сервером. Повторите обновление.' : error.message, true);
        }
    };
    const schedule = (force = false) => {
        clearTimeout(timer);
        revision++;
        pending?.abort();
        if (editor.dataset.merchantPageActive === '1') return;
        if (dragging) return;
        const current = snapshot();
        if (!force && current === rendered && renderedView === viewKey()) { syncSlide(); setStatus(current === initial ? 'Готово' : 'Не сохранено'); return; }
        setStatus('Обновление...');
        timer = setTimeout(refresh, force ? 0 : 500);
    };
    editor.addEventListener('appearance:change', () => schedule());
    editor.addEventListener('appearance:saved', event => { initial = event.detail.key; editor.dataset.appearanceSaved = initial; schedule(); });
    editor.addEventListener('appearance:exit-approved', () => { submitting = true; });
    editor.addEventListener('appearance:merchant-page-active', event => {
        revision++; clearTimeout(timer); pending?.abort();
        if (!event.detail) { rendered = ''; schedule(true); }
    });
    editor.addEventListener('appearance:submit-failed', () => { submitting = false; });
    editor.addEventListener('appearance:drag-start', () => { dragging = true; revision++; clearTimeout(timer); pending?.abort(); });
    editor.addEventListener('appearance:drag-end', () => { dragging = false; schedule(true); });
    editor.addEventListener('appearance:select-section', event => { if (controlFor(event.detail?.name) || ['header', 'footer', 'catalog', 'product'].includes(event.detail?.name)) select(event.detail.name, event.detail.node || ''); });
    editor.addEventListener('appearance:sections-changed', surfaceUI);
    surface.addEventListener('change', () => { previewPage = 1; focusSurface = surface.value; scrollY = 0; surfaceUI(); schedule(true); });
    product.addEventListener('change', () => { scrollY = 0; schedule(true); });
    cartPreview.addEventListener('change', () => { scrollY = 0; schedule(true); });
    form.addEventListener('input', () => schedule());
    form.addEventListener('change', () => schedule());
    editor.querySelector('[data-preview-refresh]').addEventListener('click', () => schedule(true));
    editor.querySelectorAll('button[data-preview-device]').forEach(button => button.addEventListener('click', fit));
    editor.addEventListener('appearance:preview-device', fit);
    const observer = new ResizeObserver(fit);
    observer.observe(stage);
    frame.addEventListener('load', prepareFrame);
    if (frame.contentDocument?.readyState === 'complete') prepareFrame();
    if (window.matchMedia('(max-width: 850px)').matches) editor.querySelector('[data-preview-device="mobile"]').click();
    schedule(true);
    form.addEventListener('submit', () => { submitting = true; pending?.abort(); clearTimeout(timer); });
    const beforeUnload = event => {
        if (submitting || (snapshot() === initial && !editor.querySelector('[data-appearance-initial-change]'))) return;
        event.preventDefault();
        event.returnValue = '';
    };
    window.addEventListener('beforeunload', beforeUnload);
    editor.addEventListener('appearance:dispose', () => { pending?.abort(); clearTimeout(timer); observer.disconnect(); window.removeEventListener('beforeunload', beforeUnload); });
    };
    window.ShopsBoxEditor = window.ShopsBoxEditor || {};
    window.ShopsBoxEditor.preview = initialize;
    initialize();
})();
