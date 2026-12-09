(() => {
    const catalog = new Map();
    const initialize = (editor = document.querySelector('[data-appearance-editor]')) => {
        if (!editor) return;
        const modal = editor.querySelector('[data-layout-media-dialog]'), grid = modal.querySelector('[data-layout-media-grid]'), search = modal.querySelector('[data-layout-media-search]');
        const upload = modal.querySelector('[data-layout-media-upload]'), file = modal.querySelector('[data-layout-media-file]'), close = modal.querySelector('[data-layout-media-close]'), error = modal.querySelector('[data-layout-media-error]');
        const folder = modal.querySelector('[data-layout-media-folder]');
        const lifecycle = new AbortController(); let pending = null, current = '', busy = false, loading = false, requestId = 0, listRequest = null, excludeSystem = false;
        const listen = (node, event, callback) => node.addEventListener(event, callback, { signal: lifecycle.signal });
        const fail = (message = '') => { error.hidden = !message; error.textContent = message; };
        const controls = () => { upload.disabled = busy || loading; search.disabled = busy || loading; folder.disabled = busy || loading; close.disabled = busy; grid.querySelectorAll('button').forEach(button => { button.disabled = busy || loading; }); };
        const request = async (data = null, signal = lifecycle.signal) => {
            let response, result = null;
            try { response = await fetch(editor.dataset.mediaPickerUrl, { method: data ? 'POST' : 'GET', body: data, signal, credentials: 'same-origin', headers: { Accept: 'application/json', 'X-ShopsBox-Store': editor.dataset.storeId } }); }
            catch (failure) { if (failure.name === 'AbortError') throw failure; throw new Error(data ? 'Нет связи с сервером. Проверьте медиатеку перед повторной загрузкой.' : 'Нет связи с сервером. Изображение осталось без изменений.'); }
            try { if (response.headers.get('content-type')?.includes('application/json')) result = await response.json(); }
            catch { throw new Error('Сервер вернул некорректный ответ. Обновите медиатеку.'); }
            if (!response.ok || response.redirected || !result) throw new Error(result?.error || 'Не удалось открыть медиатеку. Проверьте вход в кабинет.');
            const valid = item => item && ['id', 'url', 'label'].every(key => typeof item[key] === 'string');
            if (data ? !valid(result.item) : !Array.isArray(result.items) || !result.items.every(valid)) throw new Error('Сервер вернул некорректный список изображений. Обновите медиатеку.');
            return result;
        };
        const finish = item => { ++requestId; listRequest?.abort(); modal.close(); const resolve = pending; pending = null; resolve?.(item); };
        const render = () => {
            grid.replaceChildren(); const query = search.value.trim().toLocaleLowerCase('ru'), items = [...catalog.values()].filter(item => (!excludeSystem || !item.id.startsWith('system-banner:')) && item.label.toLocaleLowerCase('ru').includes(query) && (folder.value === '' || (folder.value === 'none' ? !item.folder_id : item.folder_id === folder.value)));
            if (!items.length) { const empty = document.createElement('p'); empty.className = 'muted'; empty.textContent = query ? 'Изображения не найдены.' : 'В медиатеке пока нет изображений.'; grid.append(empty); }
            for (const item of items) {
                const button = document.createElement('button'); button.type = 'button'; button.dataset.layoutMediaId = item.id; button.setAttribute('aria-pressed', String(item.id === current));
                const image = document.createElement('img'); image.src = item.url; image.alt = ''; image.loading = 'lazy'; image.width = 160; image.height = 120;
                const label = document.createElement('span'); label.textContent = item.label; button.append(image, label); button.addEventListener('click', () => { if (!busy && !loading) finish(item); }); grid.append(button);
            }
            controls();
        };
        const load = async () => {
            const id = ++requestId; loading = true; controls(); fail(); grid.textContent = 'Загрузка...'; listRequest?.abort(); listRequest = new AbortController();
            try {
                const result = await request(null, listRequest.signal); if (id !== requestId || !pending) return;
                catalog.clear(); result.items.forEach(item => catalog.set(item.id, item)); const previous = folder.value;
                folder.replaceChildren(new Option('Все изображения', ''), new Option('Без папки', 'none'));
                for (const item of result.folders || []) folder.append(new Option(item.name, item.id));
                folder.value = [...folder.options].some(option => option.value === previous) ? previous : ''; render();
            }
            catch (failure) { if (failure.name !== 'AbortError' && id === requestId) { grid.replaceChildren(); const retry = document.createElement('button'); retry.type = 'button'; retry.className = 'button button-secondary'; retry.textContent = 'Повторить загрузку'; retry.addEventListener('click', load); grid.append(retry); fail(failure.message || 'Нет связи с сервером.'); } }
            finally { if (id === requestId) { loading = false; controls(); } }
        };
        listen(close, 'click', () => { if (!busy) finish(null); });
        listen(modal, 'cancel', event => { event.preventDefault(); if (!busy) finish(null); });
        listen(modal, 'keydown', event => { if (event.key === 'Escape') { event.preventDefault(); event.stopPropagation(); if (!busy) finish(null); } });
        listen(search, 'input', render); listen(upload, 'click', () => file.click());
        listen(folder, 'change', render);
        const uploadFile = async (selected, folderId = '') => {
            if (!selected || selected.size <= 0 || selected.size > 5242880) throw new Error('Размер изображения должен быть от 1 байта до 5 МБ.');
            const data = new FormData(); data.set('_token', editor.dataset.mediaPickerToken); data.set('file', selected); data.set('folder_id', folderId);
            return (await request(data)).item;
        };
        listen(file, 'change', async () => {
            const selected = file.files[0]; if (!selected || busy || loading) return;
            fail(); if (selected.size <= 0 || selected.size > 5242880) { fail('Размер изображения должен быть от 1 байта до 5 МБ.'); file.value = ''; return; }
            busy = true; controls();
            try { const item = await uploadFile(selected, folder.value === 'none' ? '' : folder.value); catalog.set(item.id, item); finish(item); }
            catch (failure) { if (failure.name !== 'AbortError') fail(failure.message || 'Нет связи с сервером. Проверьте медиатеку перед повторной загрузкой.'); }
            finally { busy = false; file.value = ''; controls(); }
        });
        listen(editor, 'appearance:dispose', () => { listRequest?.abort(); lifecycle.abort(); finish(null); });
        window.ShopsBoxEditor.mediaPicker = { images: () => [...catalog.values()], upload: uploadFile, pick: (id, options = {}) => {
            if (pending || busy) return Promise.resolve(null);
            current = id; excludeSystem = options.excludeSystem === true; search.value = ''; folder.value = ''; file.value = ''; modal.showModal();
            const result = new Promise(resolve => { pending = resolve; }); load(); return result;
        } };
        modal.open && modal.close(); busy = false; loading = false; controls();
    };
    window.ShopsBoxEditor = window.ShopsBoxEditor || {}; window.ShopsBoxEditor.media = initialize; initialize();
})();
