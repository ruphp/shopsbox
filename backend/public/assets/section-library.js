(() => {
    const initialize = (editor = document.querySelector('[data-appearance-editor]')) => {
        if (!editor) return;
        const base = editor.dataset.sectionLibraryUrl, token = editor.dataset.sectionLibraryToken;
        const dialog = editor.querySelector('[data-section-library-dialog]'), list = dialog.querySelector('[data-section-library-list]'), search = dialog.querySelector('[data-section-library-search]');
        const nameDialog = editor.querySelector('[data-section-name-dialog]'), name = nameDialog.querySelector('[data-section-library-name]');
        const deletion = editor.querySelector('[data-section-delete-dialog]'), notice = editor.querySelector('[data-section-library-notice]');
        const lifecycle = new AbortController();
        const listen = (node, event, callback) => node.addEventListener(event, callback, { signal: lifecycle.signal });
        let items = [], target = null, editing = null, section = null, removing = null, busy = false, sequence = 0, noticeTimer;
        const el = (tag, className = '', text = '') => { const node = document.createElement(tag); node.className = className; node.textContent = text; return node; };
        const button = (label, callback, iconName = null) => { const node = el('button', iconName ? 'icon-button' : 'button button-secondary', iconName ? '' : label); node.type = 'button'; node.title = label; node.setAttribute('aria-label', label); if (iconName) { const image = el('img'); image.src = '/assets/editor-icons/' + iconName + '.svg'; image.alt = ''; node.append(image); } node.addEventListener('click', callback); return node; };
        const error = (modal, selector, message = '') => { const node = modal.querySelector(selector); node.hidden = !message; node.textContent = message; };
        const announce = text => { clearTimeout(noticeTimer); notice.hidden = false; notice.textContent = text; noticeTimer = setTimeout(() => { notice.hidden = true; }, 5000); };
        const request = async (path = '', data = null) => {
            let response;
            try { response = await fetch(base + path, { method: data ? 'POST' : 'GET', body: data, credentials: 'same-origin', headers: { Accept: 'application/json' }, signal: lifecycle.signal }); }
            catch (error) { if (error.name === 'AbortError') throw error; throw new Error('Нет связи с сервером. Секция осталась в редакторе.'); }
            const result = response.headers.get('content-type')?.includes('application/json') ? await response.json() : null;
            if (!response.ok || response.redirected || !result) throw new Error(result?.error || 'Не удалось открыть библиотеку. Проверьте вход в кабинет.');
            return result;
        };
        const payload = (action, item = null) => { const data = new FormData(); data.set('_token', token); data.set('action', action); if (item) data.set('revision', item.revision); return data; };
        const setBusy = value => { busy = value; for (const modal of [dialog, nameDialog, deletion]) modal.querySelectorAll('button,input').forEach(node => { node.disabled = value; }); };
        const insert = async item => {
            if (busy || !target?.isConnected) return;
            setBusy(true); error(dialog, '[data-section-library-error]');
            try {
                const data = await request('/' + encodeURIComponent(item.id));
                if (data.version !== 1) throw new Error('Версия секции не поддерживается. Обновите редактор.');
                let result = null;
                target.addEventListener('appearance:section-inserted', event => { result = event.detail; }, { once: true });
                target.dispatchEvent(new CustomEvent('appearance:insert-layout-section', { detail: { section: data.section } }));
                if (!result?.success) throw new Error(result?.message || 'Не удалось вставить секцию.');
                dialog.close(); announce('Копия секции вставлена. Сохраните страницу или оформление.');
            } catch (failure) { if (failure.name !== 'AbortError') error(dialog, '[data-section-library-error]', failure.message); }
            finally { setBusy(false); }
        };
        const editName = item => {
            editing = item; section = null; name.value = item.name;
            nameDialog.querySelector('h2').textContent = 'Переименовать секцию'; error(nameDialog, '[data-section-name-error]'); dialog.close(); nameDialog.showModal(); name.focus(); name.select();
        };
        const render = () => {
            list.replaceChildren();
            const query = search.value.trim().toLocaleLowerCase('ru');
            const visible = items.filter(item => item.name.toLocaleLowerCase('ru').includes(query));
            if (!visible.length) list.append(el('p', 'muted', query ? 'Секции не найдены.' : 'Сохранённых секций пока нет.'));
            for (const item of visible) {
                const row = el('section', 'section-library-row'); row.dataset.savedSection = item.id;
                row.append(el('h3', '', item.name));
                const actions = el('div', 'section-library-row-actions');
                actions.append(button('Вставить', () => insert(item)), button('Переименовать: ' + item.name, () => editName(item), 'pencil'), button('Удалить: ' + item.name, () => { removing = item; error(deletion, '[data-section-delete-error]'); dialog.close(); deletion.showModal(); }, 'trash-2'));
                row.append(actions); list.append(row);
            }
        };
        const load = async () => {
            const current = ++sequence; list.textContent = 'Загрузка...'; error(dialog, '[data-section-library-error]');
            try { const data = await request(); if (current === sequence) { items = data.items; render(); } }
            catch (failure) { if (failure.name !== 'AbortError' && current === sequence) { list.replaceChildren(button('Повторить загрузку', load)); error(dialog, '[data-section-library-error]', failure.message); } }
        };
        const reopen = () => { dialog.showModal(); load(); };
        listen(editor.querySelector('[data-section-name-form]'), 'submit', async event => {
            event.preventDefault(); if (busy) return;
            setBusy(true); error(nameDialog, '[data-section-name-error]');
            try {
                const data = payload(editing ? 'rename' : 'create', editing); data.set('name', name.value);
                if (!editing) data.set('section', JSON.stringify(section));
                await request(editing ? '/' + encodeURIComponent(editing.id) : '', data);
                nameDialog.close(); announce(editing ? 'Название секции обновлено.' : 'Секция сохранена в библиотеке.');
                if (editing) reopen();
            } catch (failure) { if (failure.name !== 'AbortError') error(nameDialog, '[data-section-name-error]', failure.message); }
            finally { setBusy(false); }
        });
        listen(deletion.querySelector('[data-section-delete-confirm]'), 'click', async () => {
            if (busy || !removing) return;
            setBusy(true);
            try { await request('/' + encodeURIComponent(removing.id), payload('delete', removing)); deletion.close(); announce('Секция удалена из библиотеки.'); reopen(); }
            catch (failure) { if (failure.name !== 'AbortError') error(deletion, '[data-section-delete-error]', failure.message); }
            finally { setBusy(false); }
        });
        listen(search, 'input', render);
        listen(dialog.querySelector('[data-section-library-close]'), 'click', () => { if (!busy) dialog.close(); });
        listen(nameDialog.querySelector('[data-section-name-close]'), 'click', () => { if (!busy) { nameDialog.close(); if (editing) reopen(); } });
        listen(deletion.querySelector('[data-section-delete-cancel]'), 'click', () => { if (!busy) { deletion.close(); reopen(); } });
        for (const modal of [dialog, nameDialog, deletion]) listen(modal, 'cancel', event => {
            event.preventDefault(); if (busy) return; modal.close(); if (modal === deletion || (modal === nameDialog && editing)) reopen();
        });
        listen(editor, 'appearance:dispose', () => { lifecycle.abort(); clearTimeout(noticeTimer); });
        window.ShopsBoxEditor.sectionLibrary = {
            save: value => { if (busy) return; editing = null; section = structuredClone(value); name.value = value.label || 'Секция'; nameDialog.querySelector('h2').textContent = 'Сохранить секцию'; error(nameDialog, '[data-section-name-error]'); nameDialog.showModal(); name.focus(); name.select(); },
            open: value => { if (busy || dialog.open) return; target = value; search.value = ''; reopen(); },
        };
        setBusy(false); notice.hidden = true;
    };
    window.ShopsBoxEditor = window.ShopsBoxEditor || {};
    window.ShopsBoxEditor.library = initialize;
    initialize();
})();
