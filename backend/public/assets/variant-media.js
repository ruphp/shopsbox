(() => {
    const root = document.querySelector('[data-product-articles]');
    const dialog = document.querySelector('[data-variant-media-dialog]');
    if (!root || !dialog) return;
    const grid = dialog.querySelector('[data-variant-media-grid]');
    const search = dialog.querySelector('[data-variant-media-search]');
    const folder = dialog.querySelector('[data-variant-media-folder]');
    const apply = dialog.querySelector('[data-variant-media-apply]');
    const error = dialog.querySelector('[data-variant-media-error]');
    let current = null, selected = new Set(), catalog = new Map(), loading = null;
    const fail = message => { error.textContent = message; error.hidden = !message; };
    const close = () => { loading?.abort(); loading = null; dialog.close(); current = null; };
    const imageLabel = (image, checked) => {
        const label = document.createElement('label'), input = document.createElement('input'), img = document.createElement('img'), name = document.createElement('span');
        input.type = 'checkbox'; input.value = image.id; input.checked = checked;
        img.src = image.url; img.alt = ''; img.loading = 'lazy'; name.textContent = image.name || image.label || 'Фотография';
        label.append(input, img, name); return label;
    };
    const renderDialog = () => {
        grid.replaceChildren();
        const term = search.value.trim().toLocaleLowerCase('ru');
        for (const image of catalog.values()) {
            if (!(image.name || image.label || '').toLocaleLowerCase('ru').includes(term) || (folder.value && (folder.value === 'none' ? image.folder_id : image.folder_id !== folder.value))) continue;
            const label = imageLabel(image, selected.has(image.id));
            label.querySelector('input').addEventListener('change', event => { event.target.checked ? selected.add(image.id) : selected.delete(image.id); apply.textContent = 'Применить (' + selected.size + ')'; });
            grid.append(label);
        }
        if (!grid.childElementCount) grid.textContent = 'Изображения не найдены.';
        apply.textContent = 'Применить (' + selected.size + ')';
    };
    const open = async state => {
        if (current || state.busy) return;
        current = state; selected = new Set(state.images.map(image => image.id));
        search.value = ''; folder.value = ''; grid.textContent = 'Загрузка...'; fail(''); apply.disabled = true;
        dialog.showModal(); loading = new AbortController();
        try {
            const response = await fetch(root.dataset.mediaPickerUrl, {credentials: 'same-origin', signal: loading.signal, headers: {Accept: 'application/json', 'X-ShopsBox-Store': root.dataset.storeId}});
            const result = await response.json();
            if (!response.ok || !Array.isArray(result.items)) throw new Error(result.error || 'Не удалось загрузить медиатеку.');
            if (current !== state) return;
            catalog = new Map(result.items.filter(image => /^[a-f0-9-]{36}$/i.test(image.id)).map(image => [image.id, image]));
            folder.replaceChildren(new Option('Все изображения', ''), new Option('Без папки', 'none'));
            for (const item of result.folders || []) folder.append(new Option(item.name, item.id));
            renderDialog(); apply.disabled = false;
        } catch (failure) { if (failure.name !== 'AbortError' && current === state) fail(failure.message || 'Нет связи с сервером.'); }
    };
    dialog.querySelector('[data-variant-media-close]').addEventListener('click', close);
    dialog.querySelector('[data-variant-media-cancel]').addEventListener('click', close);
    dialog.addEventListener('cancel', event => { event.preventDefault(); close(); });
    search.addEventListener('input', renderDialog); folder.addEventListener('change', renderDialog);
    apply.addEventListener('click', async () => {
        if (!current || apply.disabled) return;
        if (selected.size > 12) { fail('У варианта может быть не больше 12 фотографий.'); return; }
        const state = current, images = [...selected].map(id => catalog.get(id)).filter(Boolean);
        apply.disabled = true;
        if (await state.save(images)) close();
        else { fail(state.status.textContent); apply.disabled = false; }
    });
    document.querySelectorAll('form[data-variant-id],form[data-new-variant]').forEach(form => {
        const gallery = form.querySelector('[data-variant-gallery]');
        if (!gallery) return;
        const row = form.closest('[data-existing-variant]'), shelf = gallery.querySelector('[data-variant-selected-gallery]');
        const uploadForm = row?.querySelector('.variant-photo-upload'), file = gallery.querySelector('[data-variant-photo-file]');
        const thumb = row?.querySelector('[data-variant-photo-trigger]');
        const status = row?.querySelector('[data-variant-upload-status]') || gallery.appendChild(document.createElement('p'));
        status.setAttribute('role', 'status'); status.classList.add('variant-upload-status'); status.hidden = true;
        const retry = gallery.querySelector('[data-variant-upload-retry]');
        const state = {busy: false, status, images: [...shelf.querySelectorAll('label')].map(label => ({id: label.querySelector('input').value, url: label.querySelector('img').getAttribute('src'), name: label.querySelector('span').textContent}))};
        const message = (text, bad = false) => { status.textContent = text; status.hidden = !text; status.classList.toggle('is-error', bad); };
        const render = images => {
            state.images = images.map(image => ({...image, name: image.name || image.label || 'Фотография'}));
            shelf.replaceChildren();
            for (const image of state.images) {
                const label = imageLabel(image, true), input = label.querySelector('input');
                input.name = 'gallery_media_ids[]';
                input.addEventListener('change', () => state.save(state.images.filter(item => item.id !== input.value)));
                shelf.append(label);
            }
            gallery.querySelector('[data-variant-photo-count]').textContent = String(state.images.length);
            if (thumb) {
                thumb.classList.toggle('is-placeholder', !state.images.length && !root.dataset.placeholderImage);
                thumb.querySelector('img').src = state.images[0]?.url || root.dataset.placeholderImage || '/assets/editor-icons/camera-off.svg';
                thumb.querySelector('img').alt = state.images.length ? 'Фото варианта ' + form.elements.name.value : 'Нет фотографии';
            }
        };
        const busy = value => {
            state.busy = value;
            for (const control of gallery.querySelectorAll('button,input[type=file],input[type=checkbox]')) control.disabled = value;
            if (thumb) { thumb.disabled = value; thumb.setAttribute('aria-busy', String(value)); }
        };
        state.save = async images => {
            if (state.busy) return false;
            if (!form.dataset.variantId) { render(images); return true; }
            busy(true); message('Сохранение фотографий...');
            const controller = new AbortController(), timeout = setTimeout(() => controller.abort(), 20000);
            try {
                const data = new URLSearchParams({_token: form.elements._token.value}); images.forEach(image => data.append('media_ids[]', image.id));
                const response = await fetch(form.dataset.variantGalleryUrl, {method: 'POST', credentials: 'same-origin', redirect: 'error', signal: controller.signal, headers: {Accept: 'application/json'}, body: data});
                const result = await response.json();
                if (!response.ok || result.variantId !== form.dataset.variantId || !Array.isArray(result.images)) throw new Error(result.error || 'Не удалось сохранить фотографии.');
                render(result.images); message('Фотографии сохранены.'); return true;
            } catch (failure) { render(state.images); message(failure.message || 'Нет связи с сервером.', true); return false; }
            finally { clearTimeout(timeout); busy(false); }
        };
        gallery.querySelector('[data-variant-media-choose]').hidden = false;
        gallery.querySelector('[data-variant-media-choose]').addEventListener('click', () => open(state));
        form.addEventListener('submit', event => { if (state.busy) event.preventDefault(); });
        render(state.images);
        if (!file || !uploadForm) return;
        gallery.querySelector('[data-variant-upload-native]').hidden = true;
        gallery.querySelector('[data-variant-upload-fallback]').hidden = true;
        const trigger = gallery.querySelector('[data-variant-upload-trigger]'); trigger.hidden = false;
        for (const button of [trigger, thumb].filter(Boolean)) {
            button.disabled = false;
            button.addEventListener('click', event => { event.preventDefault(); event.stopPropagation(); if (!state.busy) file.click(); });
            button.addEventListener('keydown', event => event.stopPropagation());
        }
        let requestId = '';
        const upload = async () => {
            const image = file.files[0]; if (!image || state.busy) return;
            if (image.size < 1 || image.size > 5242880) { message('Размер изображения должен быть от 1 байта до 5 МБ.', true); return; }
            busy(true); message('Загрузка фотографии...'); retry.hidden = true;
            const controller = new AbortController(), timeout = setTimeout(() => controller.abort(), 45000);
            try {
                const data = new FormData(uploadForm); data.set('image', image); data.set('request_id', requestId);
                const response = await fetch(uploadForm.action, {method: 'POST', credentials: 'same-origin', redirect: 'error', signal: controller.signal, headers: {Accept: 'application/json'}, body: data});
                const result = await response.json();
                if (!response.ok || result.variantId !== form.dataset.variantId || !result.image?.id || !result.image?.url) throw new Error(result.error || 'Не удалось загрузить фотографию.');
                render([result.image, ...state.images.filter(item => item.id !== result.image.id)]);
                file.value = ''; requestId = ''; message('Фото загружено и выбрано.');
            } catch (failure) { message(failure.name === 'AbortError' || failure instanceof SyntaxError || failure instanceof TypeError ? 'Нет подтверждения от сервера. Повторите загрузку.' : failure.message, true); retry.hidden = false; }
            finally { clearTimeout(timeout); busy(false); }
        };
        file.addEventListener('change', () => { requestId = crypto.randomUUID(); upload(); });
        retry.addEventListener('click', upload);
    });
})();
