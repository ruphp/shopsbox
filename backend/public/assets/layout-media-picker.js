(() => {
    const initialize = (editor = document.querySelector('[data-appearance-editor]')) => {
        if (!editor) return;
        const api = window.ShopsBoxEditor, catalog = new Map();
        const modal = editor.querySelector('[data-layout-media-dialog]'), grid = modal.querySelector('[data-layout-media-grid]');
        const find = name => modal.querySelector('[data-layout-media-' + name + ']');
        const search = find('search'), folder = find('folder'), file = find('file'), error = find('error');
        const upload = find('upload'), close = find('close'), confirm = find('confirm'), cancel = find('cancel');
        const folderForm = find('folder-form'), folderName = find('folder-name'), folderOpen = find('folder-open'), folderSave = find('folder-save');
        const lifecycle = new AbortController();
        let pending = null, selected = '', initial = '', source = 'all', extra = [], folders = [], sharedFolders = [], excludeSystem = false;
        let busy = false, loading = false, loaded = false, requestId = 0, listRequest = null, opener = null;
        const listen = (node, event, callback) => node.addEventListener(event, callback, { signal: lifecycle.signal });
        const image = name => { const node = document.createElement('img'); node.src = '/assets/editor-icons/' + name + '.svg'; node.alt = ''; return node; };
        const allItems = () => {
            const result = new Map();
            for (const item of [...catalog.values(), ...extra]) {
                const key = item.system_reference || item.id, previous = result.get(key);
                if (!previous || item.id === initial || previous.id !== initial && item.id === key) result.set(key, item);
            }
            return [...result.values()];
        };
        const current = () => allItems().find(item => item.id === selected);
        const shared = item => item.source === 'shared' || item.id.startsWith('system-');
        const sharedFolder = item => {
            if (!shared(item)) return '';
            if (item.system_folder) return item.system_folder;
            if (item.system_reference) return sharedFolder({ ...item, id: item.system_reference, system_reference: null });
            if (!item.id.startsWith('system-')) return 'shared:images:common';
            if (item.id.startsWith('system-kit:')) return 'shared:' + (item.system_category === 'banners' ? 'banners' : 'images') + ':' + item.id.split(':')[1];
            if (item.id.startsWith('system-logo:')) return 'shared:logos:' + item.id.split(':')[1];
            return 'shared:' + (item.id.startsWith('system-benefit:') ? 'icons' : item.id.startsWith('system-review:') ? 'people' : 'banners:common');
        };
        const systemFolders = () => sharedFolders;
        const visibleFolderData = () => [...folders.filter(folder => !folder.demo || [...catalog.values()].some(item => item.folder_id === folder.id && !shared(item))), ...systemFolders()];
        const readOnlyFolder = () => source === 'shared' || folder.value.startsWith('shared:');
        const lock = node => { const symbol = image('lock-keyhole'); symbol.className = 'layout-media-lock'; symbol.setAttribute('aria-hidden', 'true'); node.append(symbol); node.title = 'Системная заготовка: содержимое не изменяется'; };
        const fail = (message = '') => { error.hidden = !message; error.textContent = message; };
        const controls = () => {
            for (const node of [search, folder, find('root'), folderSave, find('folder-cancel'), ...modal.querySelectorAll('[data-layout-media-source],[data-layout-media-view]')]) node.disabled = busy || loading;
            upload.disabled = busy || loading || readOnlyFolder(); folderOpen.disabled = busy || loading || readOnlyFolder(); folderName.readOnly = busy;
            close.disabled = busy; cancel.disabled = busy;
            confirm.disabled = busy || loading || !loaded || !current();
            grid.querySelectorAll('button').forEach(button => { button.disabled = busy || loading; });
            find('selection').textContent = current()?.label || '';
        };
        const request = async (url, data = null, signal = lifecycle.signal) => {
            let response, result;
            try { response = await fetch(url, { method: data ? 'POST' : 'GET', body: data, signal, credentials: 'same-origin', headers: { Accept: 'application/json', 'X-ShopsBox-Store': editor.dataset.storeId } }); }
            catch (failure) { if (failure.name === 'AbortError') throw failure; throw new Error(data ? 'Нет связи с сервером. Проверьте медиатеку перед повторной загрузкой.' : 'Нет связи с сервером. Изображение осталось без изменений.'); }
            try { result = response.headers.get('content-type')?.includes('application/json') ? await response.json() : null; }
            catch { throw new Error('Сервер вернул некорректный ответ. Обновите медиатеку.'); }
            if (!response.ok || response.redirected || !result) throw new Error(result?.error || 'Не удалось открыть медиатеку. Проверьте вход в кабинет.');
            return result;
        };
        const valid = item => item && ['id', 'url', 'label'].every(key => typeof item[key] === 'string');
        const finish = item => { ++requestId; listRequest?.abort(); loading = false; modal.close(); const resolve = pending; pending = null; opener?.isConnected && opener.focus(); resolve?.(item); };
        const setFolders = values => {
            if (!Array.isArray(values) || !values.every(item => typeof item.id === 'string' && typeof item.name === 'string')) throw new Error('Некорректный список папок.');
            folders = values; const previous = folder.value;
            folder.replaceChildren(new Option('Все изображения', ''), new Option('Без папки', 'none'), ...visibleFolderData().map(item => new Option(item.name, item.id)));
            folder.value = [...folder.options].some(option => option.value === previous) ? previous : '';
        };
        const select = id => { selected = id; grid.querySelectorAll('[data-layout-media-id]').forEach(node => node.setAttribute('aria-pressed', String(node.dataset.layoutMediaId === id))); controls(); };
        const openFolder = id => { folder.value = id; selected = ''; render(); };
        const render = () => {
            grid.replaceChildren();
            const query = search.value.trim().toLocaleLowerCase('ru');
            const items = allItems().filter(item => !item.legacy && (!excludeSystem || !item.id.startsWith('system-banner:')) && (source === 'all' || (source === 'shared') === shared(item)) && item.label.toLocaleLowerCase('ru').includes(query) && (folder.value === '' ? (query || (!item.folder_id && !shared(item))) : folder.value === 'none' ? !item.folder_id && !shared(item) : (shared(item) ? sharedFolder(item) : item.folder_id) === folder.value));
            const parent = folder.value || (source === 'shared' ? 'shared:root' : '');
            const visibleFolders = visibleFolderData().filter(item => (item.parent || '') === parent && (source === 'all' || (source === 'shared') === (item.system === true)) && item.name.toLocaleLowerCase('ru').includes(query));
            for (const item of visibleFolders) {
                const button = document.createElement('button'); button.type = 'button'; button.dataset.layoutMediaFolderId = item.id; button.className = 'layout-media-folder'; button.setAttribute('aria-label', 'Открыть папку: ' + item.name);
                const label = document.createElement('span'); label.textContent = item.name; button.append(image('folder'), label); if (item.system) { button.dataset.systemFolder = ''; lock(button); } button.addEventListener('click', () => openFolder(item.id)); grid.append(button);
            }
            for (const item of items) {
                const button = document.createElement('button'); button.type = 'button'; button.dataset.layoutMediaId = item.id; button.setAttribute('aria-pressed', String(item.id === selected));
                const photo = document.createElement('img'); photo.src = item.url; photo.alt = ''; photo.loading = 'lazy'; photo.width = 200; photo.height = 150;
                const label = document.createElement('span'); label.textContent = item.label;
                const size = document.createElement('small'); size.textContent = shared(item) ? 'Заготовка' : (item.size ? (item.size / 1024).toLocaleString('ru', { maximumFractionDigits: 1 }) + ' КиБ' : '');
                button.append(photo, label, size); if (shared(item)) lock(button); button.addEventListener('click', () => select(item.id)); button.addEventListener('dblclick', () => { if (!busy && !loading) finish(item); }); grid.append(button);
            }
            if (!items.length && !visibleFolders.length) { const empty = document.createElement('p'); empty.className = 'muted'; empty.textContent = query ? 'Изображения не найдены.' : 'В этой папке пока нет изображений.'; grid.append(empty); }
            const activeFolder = visibleFolderData().find(item => item.id === folder.value);
            find('path').replaceChildren(); find('path').removeAttribute('title');
            const chain = []; let ancestor = activeFolder;
            while (ancestor) { chain.unshift(ancestor); ancestor = visibleFolderData().find(item => item.id === ancestor.parent); }
            for (const item of chain) { const button = document.createElement('button'); button.type = 'button'; button.textContent = item.name; button.addEventListener('click', () => openFolder(item.id)); find('path').append(document.createTextNode(' / '), button); }
            if (folder.value === 'none') find('path').textContent = 'Без папки';
            if (activeFolder?.system) lock(find('path'));
            find('count').textContent = 'Изображений: ' + items.length;
            modal.querySelectorAll('[data-layout-media-source]').forEach(node => { const active = node.dataset.layoutMediaSource === source; node.setAttribute('aria-selected', String(active)); node.tabIndex = active ? 0 : -1; });
            controls();
        };
        const load = async () => {
            const id = ++requestId; loading = true; loaded = false; controls(); fail(); grid.textContent = 'Загрузка...'; listRequest?.abort(); listRequest = new AbortController();
            try {
                const result = await request(editor.dataset.mediaPickerUrl, null, listRequest.signal);
                if (id !== requestId || !pending) return;
                if (!Array.isArray(result.items) || !result.items.every(valid)) throw new Error('Сервер вернул некорректный список изображений.');
                if (!Array.isArray(result.system_folders) || !result.system_folders.every(item => typeof item.id === 'string' && typeof item.name === 'string' && typeof item.parent === 'string')) throw new Error('Некорректный список системных папок.');
                sharedFolders = result.system_folders;
                catalog.clear(); result.items.forEach(item => catalog.set(item.id, item)); setFolders(result.folders || []);
                const selectedItem = allItems().find(item => item.id === initial); if (selectedItem) folder.value = selectedItem.folder_id || sharedFolder(selectedItem);
                loaded = true; render();
            } catch (failure) {
                if (failure.name !== 'AbortError' && id === requestId) { grid.replaceChildren(); const retry = document.createElement('button'); retry.type = 'button'; retry.className = 'button button-secondary'; retry.textContent = 'Повторить загрузку'; retry.addEventListener('click', load); grid.append(retry); fail(failure.message); }
            } finally { if (id === requestId) { loading = false; controls(); } }
        };
        for (const button of [close, cancel]) listen(button, 'click', () => { if (!busy) finish(null); });
        listen(confirm, 'click', () => { if (!busy && !loading && loaded && current()) finish(current()); });
        listen(modal, 'cancel', event => { event.preventDefault(); if (!busy) finish(null); });
        listen(modal, 'keydown', event => { if (event.key === 'Escape') { event.preventDefault(); event.stopPropagation(); if (!busy) finish(null); } });
        listen(search, 'input', () => { selected = ''; render(); }); listen(folder, 'change', render);
        listen(find('root'), 'click', () => { search.value = ''; openFolder(''); });
        modal.querySelectorAll('[data-layout-media-source]').forEach(button => listen(button, 'click', () => { source = button.dataset.layoutMediaSource; folder.value = ''; selected = ''; render(); }));
        listen(modal.querySelector('.layout-media-tabs'), 'keydown', event => {
            if (!['ArrowLeft', 'ArrowRight', 'Home', 'End'].includes(event.key)) return;
            const tabs = [...modal.querySelectorAll('[data-layout-media-source]')], index = tabs.indexOf(document.activeElement); if (index < 0) return;
            event.preventDefault(); const next = event.key === 'Home' ? tabs[0] : event.key === 'End' ? tabs.at(-1) : tabs[(index + (event.key === 'ArrowRight' ? 1 : tabs.length - 1)) % tabs.length]; next.click(); next.focus();
        });
        modal.querySelectorAll('[data-layout-media-view]').forEach(button => listen(button, 'click', () => { grid.dataset.view = button.dataset.layoutMediaView; modal.querySelectorAll('[data-layout-media-view]').forEach(node => node.setAttribute('aria-pressed', String(node === button))); }));
        listen(upload, 'click', () => file.click());
        const uploadFile = async (selectedFile, folderId = '') => {
            if (!selectedFile || selectedFile.size <= 0 || selectedFile.size > 5242880) throw new Error('Размер изображения должен быть от 1 байта до 5 МБ.');
            const data = new FormData(); data.set('_token', editor.dataset.mediaPickerToken); data.set('file', selectedFile); data.set('folder_id', folderId);
            const result = await request(editor.dataset.mediaPickerUrl, data); if (!valid(result.item)) throw new Error('Некорректный ответ загрузки. Проверьте медиатеку.'); return result.item;
        };
        const addFile = async selectedFile => {
            if (!selectedFile || busy || loading || readOnlyFolder()) return;
            busy = true; controls(); fail();
            try { const item = await uploadFile(selectedFile, folder.value === 'none' ? '' : folder.value); catalog.set(item.id, item); source = 'uploads'; search.value = ''; selected = item.id; render(); }
            catch (failure) { if (failure.name !== 'AbortError') fail(failure.message); }
            finally { busy = false; file.value = ''; controls(); }
        };
        listen(file, 'change', () => addFile(file.files[0]));
        listen(modal, 'dragover', event => event.preventDefault());
        listen(modal, 'drop', event => { event.preventDefault(); if (event.dataTransfer.files.length > 1) { fail('Выберите одно изображение.'); return; } addFile(event.dataTransfer.files[0]); });
        listen(folderOpen, 'click', () => { folderForm.hidden = false; folderName.focus(); });
        listen(find('folder-cancel'), 'click', () => { if (!busy) { folderForm.hidden = true; folderName.value = ''; } });
        const createFolder = async () => {
            if (busy || loading || readOnlyFolder() || !folderName.reportValidity()) return;
            busy = true; controls(); fail();
            const data = new FormData(); data.set('_token', editor.dataset.mediaPickerToken); data.set('type', 'image'); data.set('name', folderName.value);
            try { const result = await request(editor.dataset.mediaFoldersUrl, data); setFolders(result.folders); source = 'uploads'; search.value = ''; openFolder(result.folder.id); folderForm.hidden = true; folderName.value = ''; }
            catch (failure) { if (failure.name !== 'AbortError') fail(failure.message); }
            finally { busy = false; controls(); }
        };
        listen(folderSave, 'click', createFolder);
        listen(folderName, 'keydown', event => { if (event.key === 'Enter') { event.preventDefault(); createFolder(); } });
        let observer;
        listen(editor, 'appearance:dispose', () => { observer?.disconnect(); listRequest?.abort(); lifecycle.abort(); finish(null); });
        api.mediaPicker = { images: () => [...catalog.values()], upload: uploadFile, pick: (id, options = {}) => {
            if (pending || busy) return Promise.resolve(null);
            initial = id; selected = id; extra = (options.extras || []).filter(valid); excludeSystem = options.excludeSystem === true; source = 'all';
            search.value = ''; folder.value = ''; file.value = ''; folderForm.hidden = true; folderName.value = ''; opener = document.activeElement; modal.showModal();
            const result = new Promise(resolve => { pending = resolve; }); load(); return result;
        } };
        const bindFields = root => root.querySelectorAll('[data-slide-field=image_id],[data-slide-field=mobile_image_id],[data-category-image-select],[data-content-image-select]').forEach(select => {
            if (select.dataset.visualMedia !== undefined) return;
            select.dataset.visualMedia = ''; select.hidden = true;
            const widget = document.createElement('div'); widget.className = 'visual-media-field';
            const preview = document.createElement('button'); preview.type = 'button'; preview.className = 'visual-media-preview'; preview.setAttribute('aria-label', 'Выбрать изображение');
            const thumbnail = document.createElement('img'); thumbnail.alt = ''; preview.append(thumbnail);
            const actions = document.createElement('div'), choose = document.createElement('button'), remove = document.createElement('button'); actions.className = 'visual-media-actions';
            choose.type = 'button'; choose.className = 'button button-secondary'; choose.dataset.visualMediaChoose = ''; choose.append(image('image'), document.createTextNode('Выбрать изображение'));
            remove.type = 'button'; remove.className = 'icon-button'; remove.dataset.visualMediaClear = ''; remove.title = 'Убрать изображение'; remove.setAttribute('aria-label', 'Убрать изображение'); remove.append(image('trash-2'));
            const refresh = () => { const option = select.selectedOptions[0]; thumbnail.src = option?.dataset.imageUrl || '/assets/editor-icons/image.svg'; preview.classList.toggle('is-empty', !option?.dataset.imageUrl); remove.disabled = !select.value; };
            const pick = async () => { const item = await api.mediaPicker.pick(select.value); if (!item || !select.isConnected) return; let option = [...select.options].find(value => value.value === item.id); if (!option) { option = new Option(item.label, item.id); select.append(option); } option.dataset.imageUrl = item.url; select.value = item.id; select.dispatchEvent(new Event('change', { bubbles: true })); };
            listen(preview, 'click', pick); listen(choose, 'click', pick); listen(remove, 'click', () => { select.value = ''; select.dispatchEvent(new Event('change', { bubbles: true })); }); listen(select, 'change', refresh);
            actions.append(choose, remove); widget.append(preview, actions); select.after(widget); refresh();
        });
        bindFields(editor);
        const slides = editor.querySelector('[data-hero-slides]'); if (slides) { observer = new MutationObserver(() => bindFields(slides)); observer.observe(slides, { childList: true }); }
        modal.open && modal.close(); controls();
    };
    window.ShopsBoxEditor = window.ShopsBoxEditor || {}; window.ShopsBoxEditor.media = initialize; initialize();
})();
