(() => {
    const initialize = (editor = document.querySelector('[data-appearance-editor]')) => {
        if (!editor) return;
        const api = window.ShopsBoxEditor;
        const base = editor.dataset.pageEditorUrl;
        const token = editor.dataset.pageEditorToken;
        const frame = editor.querySelector('[data-appearance-frame]');
        const panel = editor.querySelector('[data-page-panel]');
        const title = editor.querySelector('[data-page-title]');
        const body = editor.querySelector('[data-page-body]');
        const pageStatus = editor.querySelector('[data-page-status]');
        const previewStatus = editor.querySelector('[data-preview-status]');
        const properties = editor.querySelector('[data-page-properties-dialog]');
        const create = editor.querySelector('[data-page-create-dialog]');
        const confirmation = editor.querySelector('[data-page-confirm-dialog]');
        const lifecycle = new AbortController();
        const listen = (node, name, callback) => node.addEventListener(name, callback, { signal: lifecycle.signal });
        let activeSlug = null, page = null, baseline = '', propertyPage = null, busy = false, skipUnload = false;
        let composition = null;
        let openSequence = 0, listingSequence = 0, canvasSequence = 0, canvasRequest = null, canvasTimer = null;
        let confirmResolve = null;
        const layout = () => composition?.document() || page?.layout || { version: 1, sections: [] };
        const key = () => JSON.stringify([title.value, body.value, layout()]);
        const dirty = () => page !== null && key() !== baseline;
        const syncSave = () => editor.querySelectorAll('[data-page-actions] button').forEach(node => { node.disabled = busy || !dirty(); });
        const status = (text, error = false) => { pageStatus.textContent = text; pageStatus.classList.toggle('is-error', error); syncSave(); };
        const element = (tag, className = '', text = '') => { const node = document.createElement(tag); node.className = className; node.textContent = text; return node; };
        const icon = name => { const image = element('img'); image.src = '/assets/editor-icons/' + name + '.svg'; image.alt = ''; return image; };
        const button = (label, callback, className = 'navigation-item') => { const node = element('button', className, label); node.type = 'button'; node.addEventListener('click', callback); return node; };
        const request = async (url, options = {}) => {
            let response;
            try { response = await fetch(url, { credentials: 'same-origin', signal: lifecycle.signal, ...options, headers: { Accept: 'application/json' } }); }
            catch (error) { if (error.name === 'AbortError') throw error; throw new Error('Нет связи с сервером. Текст страницы остался в редакторе.'); }
            const data = response.headers.get('content-type')?.includes('application/json') ? await response.json() : null;
            if (!response.ok || response.redirected || !data) { const error = new Error(data?.error || 'Не удалось загрузить страницу. Проверьте вход в кабинет.'); error.conflict = response.status === 409; throw error; }
            return data;
        };
        const endpoint = slug => base + '/' + encodeURIComponent(slug);
        const announce = data => editor.dispatchEvent(new CustomEvent('appearance:merchant-page-updated', { detail: data }));
        const setBusy = value => {
            busy = value;
            panel.inert = value;
            editor.querySelectorAll('[data-page-actions] button,[data-page-properties-dialog] button,[data-page-create-dialog] button').forEach(node => { node.disabled = value; });
            title.readOnly = value; body.readOnly = value;
            properties.querySelector('input').readOnly = value;
            create.querySelectorAll('input').forEach(node => { node.readOnly = value; });
            syncSave();
        };
        const confirm = (heading, text, command) => new Promise(resolve => {
            confirmResolve = resolve;
            confirmation.querySelector('[data-page-confirm-title]').textContent = heading;
            confirmation.querySelector('[data-page-confirm-text]').textContent = text;
            confirmation.querySelector('[data-page-confirm-accept]').textContent = command;
            confirmation.showModal(); confirmation.querySelector('[data-page-confirm-cancel]').focus();
        });
        const resolveConfirm = value => { confirmation.close(); confirmResolve?.(value); confirmResolve = null; };
        const leave = async callback => {
            if (busy || confirmation.open) return;
            if (dirty() && !await confirm('Выйти без сохранения?', 'Несохранённые изменения этой страницы будут отменены. Содержимое сайта не изменится.', 'Выйти без сохранения')) return;
            skipUnload = true; callback();
        };
        const updateCanvas = async () => {
            const slug = activeSlug, sequence = ++canvasSequence;
            canvasRequest?.abort(); canvasRequest = new AbortController();
            if (!page || !slug) return;
            const data = new FormData(); data.set('_token', token); data.set('title', title.value); data.set('body', body.value); data.set('layout_document', JSON.stringify(layout()));
            previewStatus.textContent = 'Обновление...'; previewStatus.classList.remove('is-error');
            try {
                const response = await fetch(endpoint(slug) + '/canvas', { method: 'POST', body: data, credentials: 'same-origin', signal: canvasRequest.signal });
                if (!response.ok || response.redirected) { const error = response.headers.get('content-type')?.includes('application/json') ? await response.json() : null; throw new Error(error?.error || 'Не удалось обновить предпросмотр страницы.'); }
                const html = await response.text();
                if (sequence !== canvasSequence || slug !== activeSlug) return;
                frame.classList.remove('is-ready'); frame.srcdoc = html;
                previewStatus.textContent = dirty() ? 'Не сохранено' : 'Готово';
            } catch (error) { if (error.name !== 'AbortError' && sequence === canvasSequence) { previewStatus.textContent = error.message; previewStatus.classList.add('is-error'); } }
        };
        const scheduleCanvas = () => { clearTimeout(canvasTimer); canvasSequence++; canvasRequest?.abort(); previewStatus.textContent = 'Обновление...'; previewStatus.classList.remove('is-error'); canvasTimer = setTimeout(updateCanvas, 400); };
        const mountComposition = data => {
            const selection = composition?.selection() || 'tree'; composition?.dispose();
            composition = api.pageLayout(editor, data, () => { skipUnload = false; status(dirty() ? 'Есть несохранённые изменения страницы' : page?.status || ''); scheduleCanvas(); }, error => status(error, true), selection);
        };
        const setPage = data => {
            page = data; title.value = data.title; body.value = data.body; mountComposition(data); baseline = key(); skipUnload = false;
            title.disabled = false; body.disabled = false; setBusy(false);
            editor.querySelector('[data-page-reload]').hidden = true; status(data.status);
            announce(data); scheduleCanvas();
        };
        const open = async slug => {
            if (activeSlug === slug) return;
            const sequence = ++openSequence; activeSlug = slug; page = null;
            composition?.dispose(); composition = null;
            editor.dataset.merchantPageActive = '1'; panel.hidden = false;
            editor.querySelector('[data-page-actions]').hidden = false; pageStatus.hidden = false;
            editor.dispatchEvent(new CustomEvent('appearance:merchant-page-active', { detail: true }));
            title.value = ''; body.value = ''; title.disabled = true; body.disabled = true;
            editor.querySelector('[data-page-actions]').querySelectorAll('button').forEach(node => { node.disabled = true; });
            status('Загрузка страницы...');
            try { const data = await request(endpoint(slug)); if (sequence === openSequence) setPage(data); }
            catch (error) { if (error.name !== 'AbortError' && sequence === openSequence) status(error.message, true); }
        };
        const deactivate = () => {
            listingSequence++;
            if (!activeSlug) return;
            activeSlug = null; page = null; openSequence++; canvasSequence++; canvasRequest?.abort(); clearTimeout(canvasTimer);
            composition?.dispose(); composition = null;
            editor.dataset.merchantPageActive = '0'; panel.hidden = true; pageStatus.hidden = true; editor.querySelector('[data-page-actions]').hidden = true;
            editor.dispatchEvent(new CustomEvent('appearance:merchant-page-active', { detail: false }));
        };
        const write = async (source, action, newTitle = source.title, newBody = source.body, document = source.layout) => {
            const data = new FormData(); data.set('_token', token); data.set('revision', source.revision); data.set('title', newTitle); data.set('body', newBody); data.set('action', action);
            if (document) data.set('layout_document', JSON.stringify(document));
            return request(endpoint(source.slug), { method: 'POST', body: data });
        };
        const save = async () => {
            if (!page || busy) return;
            setBusy(true); status('Сохранение страницы...');
            try {
                const data = await write(page, page.published ? 'publish' : 'save', title.value, body.value, layout());
                setPage(data);
                status(data.published ? (data.storePublished ? 'Изменения сохранены на сайте' : 'Страница появится после публикации магазина') : 'Черновик сохранён');
            }
            catch (error) { status(error.message, true); editor.querySelector('[data-page-reload]').hidden = !error.conflict; }
            finally { setBusy(false); }
        };
        const showProperties = async slug => {
            if (busy || properties.open) return;
            try {
                propertyPage = activeSlug === slug && page ? { ...page, title: title.value, body: body.value, layout: layout() } : await request(endpoint(slug));
                properties.querySelector('[data-page-properties-title]').value = propertyPage.title;
                properties.querySelector('[data-page-public-path]').textContent = propertyPage.publicPath;
                properties.querySelector('[data-page-publication-status]').textContent = propertyPage.status;
                properties.querySelector('[data-page-content-hint]').textContent = propertyPage.hint;
                properties.querySelector('[data-page-delete]').hidden = propertyPage.published || !propertyPage.revision;
                properties.querySelector('[data-page-properties-error]').hidden = true;
                properties.showModal(); properties.querySelector('input').focus();
            } catch (error) { status(error.message, true); pageStatus.hidden = false; }
        };
        const changePublication = async item => {
            if (busy || confirmation.open) return;
            const action = item.published ? 'unpublish' : 'publish';
            const publishing = action === 'publish', cookies = item.slug === 'cookies';
            const command = publishing ? 'Опубликовать' : cookies ? 'Вернуть шаблон платформы' : 'Снять с публикации';
            const message = publishing ? 'На опубликованной витрине страница будет доступна покупателям.' : (cookies ? 'Покупателям снова будет показана стандартная страница cookie. Ваша версия останется черновиком.' : 'Покупатели перестанут видеть страницу. Её содержимое сохранится в черновике.');
            if (!await confirm(command + ' «' + item.title + '»?', message, command)) return;
            setBusy(true);
            try {
                const latest = await request(endpoint(item.slug));
                const data = latest.published === item.published ? await write(latest, action) : latest;
                pageStatus.hidden = true;
                announce(data);
            } catch (error) {
                status(error.message, true); pageStatus.hidden = false;
            } finally { setBusy(false); }
        };
        const renderList = async (container, navigate) => {
            const sequence = ++listingSequence;
            const loading = element('p', 'muted', 'Загрузка страниц...'); container.append(loading);
            try {
                const data = await request(base);
                if (sequence !== listingSequence) return;
                loading.remove();
                for (const [label, items] of [['Сведения магазина', data.required], ['Другие страницы', data.custom]]) {
                    if (!items.length) continue;
                    container.append(element('h3', 'merchant-builder-group-title', label));
                    for (const item of items) {
                        const row = element('div', 'merchant-builder-page-row');
                        const entry = button('', () => navigate(item));
                        entry.dataset.merchantPageSlug = item.slug;
                        const text = element('span'); text.append(element('span', '', item.title), element('small', '', item.status));
                        entry.append(text, icon('chevron-right'));
                        const settings = button('', () => showProperties(item.slug), 'icon-button'); settings.title = 'Сведения: ' + item.title; settings.setAttribute('aria-label', settings.title); settings.append(icon('settings-2'));
                        const visibility = button('', () => changePublication(item), 'icon-button');
                        visibility.dataset.pagePublication = item.slug;
                        visibility.title = (item.published ? (item.slug === 'cookies' ? 'Вернуть шаблон платформы: ' : 'Снять с публикации: ') : 'Опубликовать: ') + item.title;
                        visibility.setAttribute('aria-label', visibility.title);
                        visibility.append(icon(item.published ? 'eye' : 'eye-off'));
                        row.append(entry, settings, visibility); container.append(row);
                    }
                }
                container.append(button('Новая страница', () => { create.querySelector('[data-page-create-error]').hidden = true; create.showModal(); create.querySelector('input').focus(); }));
            } catch (error) {
                if (error.name !== 'AbortError' && sequence === listingSequence) { loading.textContent = error.message; container.append(button('Повторить загрузку', () => { container.replaceChildren(); renderList(container, navigate); })); }
            }
        };
        listen(editor.querySelector('[data-merchant-page-form]'), 'submit', event => { event.preventDefault(); save(); });
        listen(editor.querySelector('[data-page-reload]'), 'click', () => leave(() => { const slug = activeSlug; activeSlug = null; open(slug); }));
        listen(editor.querySelector('[data-merchant-page-create-form]'), 'submit', async event => {
            event.preventDefault(); if (busy) return;
            const errorNode = create.querySelector('[data-page-create-error]'); errorNode.hidden = true; setBusy(true);
            try {
                const data = await write({ slug: create.querySelector('[data-page-create-slug]').value.trim(), revision: '', title: create.querySelector('[data-page-create-title]').value.trim(), body: '' }, 'save');
                create.close(); announce(data); editor.dispatchEvent(new CustomEvent('appearance:merchant-page-open', { detail: data }));
            } catch (error) { errorNode.hidden = false; errorNode.textContent = error.message; }
            finally { setBusy(false); }
        });
        listen(editor.querySelector('[data-merchant-page-properties-form]'), 'submit', async event => {
            event.preventDefault(); if (!propertyPage || busy) return;
            const errorNode = properties.querySelector('[data-page-properties-error]'); errorNode.hidden = true; setBusy(true);
            try {
                const data = await write(propertyPage, propertyPage.published ? 'publish' : 'save', properties.querySelector('[data-page-properties-title]').value);
                properties.close(); if (activeSlug === data.slug) setPage(data); else announce(data);
            } catch (error) { errorNode.hidden = false; errorNode.textContent = error.message; }
            finally { setBusy(false); }
        });
        listen(properties.querySelector('[data-page-delete]'), 'click', async () => {
            if (!propertyPage || busy) return;
            properties.close();
            if (!await confirm('Удалить страницу?', 'Удалённую страницу нельзя будет восстановить.', 'Удалить страницу')) { properties.showModal(); return; }
            setBusy(true);
            try {
                const data = await write(propertyPage, 'delete');
                announce(data);
                if (activeSlug === propertyPage.slug) editor.dispatchEvent(new Event('appearance:merchant-page-deleted'));
            } catch (error) { properties.showModal(); const node = properties.querySelector('[data-page-properties-error]'); node.hidden = false; node.textContent = error.message; }
            finally { setBusy(false); }
        });
        for (const [dialog, selector] of [[create, '[data-page-create-close]'], [properties, '[data-page-properties-close]']]) {
            listen(dialog.querySelector(selector), 'click', () => dialog.close());
            listen(dialog, 'cancel', event => { if (busy) event.preventDefault(); });
        }
        listen(confirmation.querySelector('[data-page-confirm-cancel]'), 'click', () => resolveConfirm(false));
        listen(confirmation.querySelector('[data-page-confirm-accept]'), 'click', () => resolveConfirm(true));
        listen(confirmation, 'cancel', event => { event.preventDefault(); resolveConfirm(false); });
        listen(editor.querySelector('[data-preview-refresh]'), 'click', () => { if (activeSlug) updateCanvas(); });
        listen(frame, 'load', () => {
            if (!activeSlug || !frame.contentDocument?.querySelector('.merchant-document')) return;
            frame.classList.add('is-ready');
            composition?.frameReady(frame);
            frame.contentDocument.addEventListener('click', event => { if (event.target.closest('a,button')) event.preventDefault(); }, true);
            frame.contentDocument.addEventListener('submit', event => event.preventDefault(), true);
        });
        const beforeUnload = event => { if (!activeSlug || !dirty() || skipUnload) return; event.preventDefault(); event.returnValue = ''; };
        window.addEventListener('beforeunload', beforeUnload);
        listen(editor, 'appearance:dispose', () => { lifecycle.abort(); composition?.dispose(); canvasRequest?.abort(); clearTimeout(canvasTimer); window.removeEventListener('beforeunload', beforeUnload); });
        api.merchantPages = { open, deactivate, renderList, leave, active: () => activeSlug !== null };
    };
    window.ShopsBoxEditor = window.ShopsBoxEditor || {};
    window.ShopsBoxEditor.pages = initialize;
    initialize();
})();
