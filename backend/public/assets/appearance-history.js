(() => {
    let editor = document.querySelector('[data-appearance-editor]');
    if (!editor) return;
    const api = window.ShopsBoxEditor;
    const formOf = () => editor.querySelector('form.appearance-layout');
    const keyOf = form => { const data = new FormData(form); data.delete('_token'); data.delete('appearance_version'); data.delete('editing_token'); return new URLSearchParams(data).toString(); };
    const manualBaselineKey = keyOf(formOf());
    const preference = 'shopsbox-appearance-autosave:' + editor.dataset.storeId;
    let autosave = true;
    try { autosave = localStorage.getItem(preference) !== 'off'; } catch {}
    let states = [];
    let index = -1;
    let restoring = false;
    let dragging = false;
    let captureQueued = false;
    let captureGroup = null;
    let lastGroup = null;
    let lastCapture = 0;
    let timer;
    let saving = null;
    let conflict = false;
    let submitting = false;
    let exitPending = false;
    let exitTarget = null;
    let hasAutosaved = false;
    const keyboardDocuments = new WeakSet();
    const status = (text, error = false) => {
        const node = editor.querySelector('[data-draft-status]');
        node.textContent = text; node.classList.toggle('is-error', error);
    };
    const buttons = () => {
        editor.querySelector('[data-history-undo]').disabled = restoring || dragging || index <= 0;
        editor.querySelector('[data-history-redo]').disabled = restoring || dragging || index >= states.length - 1;
    };
    // Snapshots stay in memory and contain only trusted editor DOM, never iframe HTML.
    const capture = () => {
        const clone = editor.cloneNode(true);
        const originals = [...editor.querySelectorAll('input,select,textarea')];
        clone.querySelectorAll('input,select,textarea').forEach((target, i) => {
            const source = originals[i];
            if (target.tagName === 'TEXTAREA') target.textContent = source.value;
            else if (target.tagName === 'SELECT') [...target.options].forEach((option, j) => option.toggleAttribute('selected', source.options[j].selected));
            else if (target.type !== 'file') { target.setAttribute('value', source.value); target.toggleAttribute('checked', source.checked); }
        });
        clone.querySelectorAll('script').forEach(node => node.remove());
        clone.querySelectorAll('dialog[open]').forEach(node => node.removeAttribute('open'));
        clone.querySelectorAll('[data-collapsible-ready]').forEach(node => node.removeAttribute('data-collapsible-ready'));
        clone.removeAttribute('inert');
        const frame = clone.querySelector('[data-appearance-frame]');
        frame.removeAttribute('srcdoc'); frame.classList.remove('is-ready');
        return { key: keyOf(formOf()), html: clone.outerHTML };
    };
    const scheduleSave = () => {
        clearTimeout(timer);
        if (!autosave || conflict || restoring || dragging || submitting || exitPending) return;
        if (keyOf(formOf()) === editor.dataset.appearanceSaved) return;
        timer = setTimeout(saveDraft, 3000);
    };
    const record = group => {
        if (restoring || dragging || submitting) return;
        const key = keyOf(formOf());
        if (states[index]?.key === key) { scheduleSave(); return; }
        const state = capture();
        const now = Date.now();
        if (index === states.length - 1 && index > 0 && group && group === lastGroup && now - lastCapture < 800) states[index] = state;
        else { states.splice(index + 1); states.push(state); index = states.length - 1; }
        lastGroup = group; lastCapture = now;
        while (states.length > 50 || (states.length > 1 && states.reduce((sum, item) => sum + item.html.length * 2, 0) > 16 * 1024 * 1024)) { states.shift(); index--; }
        buttons();
        if (!conflict) status(autosave ? 'Изменения ожидают сохранения' : 'Автосохранение выключено');
        scheduleSave();
    };
    const queueRecord = event => {
        if (restoring) return;
        const target = event.target;
        captureGroup = target.matches?.('textarea, input[type=text], input[type=number], input[type=color], input:not([type])') && target.name ? target.name : null;
        if (captureQueued) return;
        captureQueued = true;
        queueMicrotask(() => { captureQueued = false; record(captureGroup); });
    };
    const uiState = () => {
        const active = document.activeElement;
        const name = active?.name || '';
        return {
            tab: editor.querySelector('[data-editor-tab].is-active')?.dataset.editorTab || 'layout',
            group: [...editor.querySelectorAll('fieldset[data-editor-panel=style]')].find(panel => !panel.hidden)?.querySelector('legend').textContent.trim(),
            panels: [...editor.querySelectorAll('[data-config-section]:not(.is-collapsed)')].map(node => node.dataset.configSection),
            name, fieldIndex: [...formOf().elements].filter(node => node.name === name).indexOf(active),
            start: active?.selectionStart, end: active?.selectionEnd,
            y: window.scrollY, sidebar: editor.querySelector('.appearance-controls').scrollTop,
            canvas: editor.querySelector('[data-appearance-frame]').contentWindow?.scrollY || 0,
            device: editor.querySelector('[data-preview-stage]').dataset.previewDevice,
            surface: editor.querySelector('[data-preview-surface]').value,
            product: editor.querySelector('[data-preview-product]').value,
            navigation: api.navigationState?.(),
        };
    };
    const restore = next => {
        if (restoring || dragging || next < 0 || next >= states.length) return;
        restoring = true; clearTimeout(timer); buttons();
        const ui = uiState();
        const version = formOf().elements.appearance_version.value;
        const saved = editor.dataset.appearanceSaved;
        const previousCanvas = editor.querySelector('[data-appearance-frame]');
        const canvas = previousCanvas.srcdoc;
        const parsed = new DOMParser().parseFromString(states[next].html, 'text/html');
        const replacement = parsed.querySelector('[data-appearance-editor]');
        const snapshotPanels = [...replacement.querySelectorAll('[data-config-section]:not(.is-collapsed)')].map(node => node.dataset.configSection);
        replacement.dataset.appearanceSaved = saved;
        replacement.dataset.canvasScroll = String(ui.canvas);
        replacement.querySelector('[name=appearance_version]').value = version;
        replacement.querySelector('[data-preview-surface]').value = ui.surface;
        replacement.querySelector('[data-preview-product]').value = ui.product;
        if (canvas) replacement.querySelector('[data-appearance-frame]').srcdoc = canvas;
        editor.dispatchEvent(new Event('appearance:dispose'));
        editor.replaceWith(replacement); editor = replacement;
        api.controls(editor); api.media(editor); api.layout(editor); api.design(editor); api.chrome(editor); api.preview(editor); api.pages(editor); api.library(editor); api.readySections?.(editor); api.preflight(editor);
        bind();
        editor.querySelector(`[data-preview-device="${ui.device}"]`)?.click();
        editor.querySelector(`[data-editor-tab="${ui.tab}"]`)?.click();
        if (ui.tab === 'style' && ui.group) [...editor.querySelectorAll('[data-design-group]')].find(node => node.firstChild.textContent === ui.group)?.click();
        if (ui.tab === 'layout') editor.querySelectorAll('[data-config-section]').forEach(panel => {
            if ((ui.panels.includes(panel.dataset.configSection) || snapshotPanels.includes(panel.dataset.configSection)) && panel.classList.contains('is-collapsed')) panel.querySelector('legend').click();
        });
        api.navigation(editor, ui.navigation);
        editor.querySelector('.appearance-controls').scrollTop = ui.sidebar;
        const field = [...formOf().elements].filter(node => node.name === ui.name)[ui.fieldIndex];
        if (field && field.type !== 'file') {
            field.focus({ preventScroll: true });
            try { field.setSelectionRange(Math.min(ui.start, field.value.length), Math.min(ui.end, field.value.length)); } catch {}
        }
        window.scrollTo(0, ui.y);
        index = next; lastGroup = null;
        restoring = false; buttons();
        status(conflict ? 'Конфликт версий. Автосохранение остановлено.' : (autosave ? 'Изменения ожидают сохранения' : 'Автосохранение выключено'), conflict);
        scheduleSave();
    };
    const post = async (url, data) => {
        let response;
        try { response = await fetch(url, { method: 'POST', body: data, credentials: 'same-origin', headers: { Accept: 'application/json' } }); }
        catch { throw new Error('Нет связи с сервером. Изменения остались в редакторе.'); }
        const result = response.headers.get('content-type')?.includes('application/json') ? await response.json() : null;
        if (!response.ok || response.redirected) {
            const error = new Error(result?.error || 'Не удалось сохранить. Проверьте соединение и вход в кабинет.');
            error.conflict = response.status === 409;
            throw error;
        }
        return result;
    };
    async function saveDraft() {
        if (saving || submitting || conflict || !autosave || exitPending) return;
        const form = formOf();
        if (!form.checkValidity()) { status('Черновик не сохранён: проверьте поля.', true); return; }
        const key = keyOf(form);
        if (key === editor.dataset.appearanceSaved) return;
        const data = new FormData(form); data.set('appearance_action', 'draft');
        status('Сохранение черновика...');
        saving = post(form.action + '/draft', data).then(result => {
            hasAutosaved = true;
            formOf().elements.appearance_version.value = result.version;
            editor.dispatchEvent(new CustomEvent('appearance:saved', { detail: { key } }));
            status(key === keyOf(formOf()) ? 'Черновик сохранён' : 'Есть новые изменения');
        }).catch(error => {
            conflict = !!error.conflict;
            status(error.message, true);
        }).finally(() => { saving = null; });
        await saving;
        // Retry only after a subsequent edit or an explicit save on failure.
        if (!conflict && key !== keyOf(formOf())) scheduleSave();
    }
    const showVersions = async () => {
        const dialog = editor.querySelector('[data-revisions-dialog]');
        const list = dialog.querySelector('[data-revisions-list]');
        list.textContent = 'Загрузка...'; dialog.showModal();
        try {
            const response = await fetch(formOf().action + '/history', { credentials: 'same-origin', headers: { Accept: 'application/json' } });
            if (!response.ok || response.redirected) throw new Error('Не удалось загрузить историю.');
            const data = await response.json(); list.replaceChildren();
            if (!data.items.length) list.textContent = 'Сохранённых версий пока нет.';
            for (const item of data.items) {
                const row = document.createElement('div'); row.className = 'appearance-revision-row';
                const label = document.createElement('span');
                const title = document.createElement('strong'); title.textContent = { baseline: 'Исходное оформление', draft: 'Черновик', publish: 'Публикация' }[item.action] || 'Версия';
                const time = document.createElement('small');
                try { time.textContent = new Intl.DateTimeFormat('ru-RU', { dateStyle: 'short', timeStyle: 'short', timeZone: editor.dataset.storeTimezone }).format(new Date(item.created_at)); } catch { time.textContent = item.created_at; }
                label.append(title, time);
                const link = document.createElement('a'); link.href = formOf().action + '?revision=' + encodeURIComponent(item.id); link.textContent = 'Открыть';
                row.append(label, link); list.append(row);
            }
        } catch (error) { list.textContent = error.message; }
    };
    const cancelExit = () => {
        if (submitting) return;
        editor.querySelector('[data-editor-exit-dialog]').close();
        exitPending = false; exitTarget = null; scheduleSave();
    };
    const finishExit = async () => {
        if (submitting || !exitTarget) return;
        submitting = true; clearTimeout(timer);
        const dialog = editor.querySelector('[data-editor-exit-dialog]');
        const errorNode = dialog.querySelector('[data-editor-exit-error]');
        const controls = [...dialog.querySelectorAll('button')];
        controls.forEach(button => { button.disabled = true; }); errorNode.hidden = true;
        try {
            if (saving) await saving;
            const form = formOf();
            const data = new FormData();
            data.set('_token', form.elements._token.value);
            data.set('editing_token', form.elements.editing_token.value);
            await post(form.action + '/discard', data);
            editor.dispatchEvent(new Event('appearance:exit-approved'));
            if (exitTarget.stack) api.navigationRemember?.(exitTarget.stack);
            window.location.assign(exitTarget.url || form.action);
        } catch (error) {
            submitting = false; errorNode.hidden = false;
            if (!dialog.open) dialog.showModal();
            errorNode.textContent = error.conflict ? 'Оформление изменилось в другой вкладке. Выход с отменой остановлен, чтобы не затереть её изменения. Ваши правки остаются здесь.' : error.message;
            controls.forEach(button => { button.disabled = false; });
        }
    };
    api.hasUncommittedAppearance = () => keyOf(formOf()) !== manualBaselineKey || !!saving || hasAutosaved || conflict;
    api.requestEditorExit = (stack, url = null) => {
        if (submitting || exitPending) return;
        exitPending = true; clearTimeout(timer); exitTarget = { stack, url };
        if (!api.hasUncommittedAppearance()) {
            editor.dispatchEvent(new Event('appearance:exit-approved'));
            if (stack) api.navigationRemember?.(stack);
            window.location.assign(url || formOf().action); return;
        }
        const dialog = editor.querySelector('[data-editor-exit-dialog]');
        dialog.querySelector('[data-editor-exit-error]').hidden = true;
        dialog.showModal(); dialog.querySelector('[data-editor-exit-cancel]').focus();
    };
    const submit = async event => {
        event.preventDefault(); clearTimeout(timer);
        if (submitting) return;
        if (saving) await saving;
        if (conflict) { status('Оформление изменено в другой вкладке. Ваши изменения остаются в редакторе; откройте актуальную версию отдельно.', true); editor.dispatchEvent(new Event('appearance:submit-failed')); return; }
        submitting = true;
        const form = formOf();
        const data = new FormData(form); const action = event.submitter?.value || 'draft'; data.set('appearance_action', action);
        editor.inert = true; status(action === 'publish' ? 'Публикация...' : 'Сохранение...');
        try {
            const result = await post(form.action, data);
            api.navigationRemember?.();
            const launchReturn = typeof result?.redirect === 'string' && /^\/owner(?:#launch-(details|products|appearance|publication))?$/.test(result.redirect) ? result.redirect : null;
            window.location.assign(launchReturn || form.action + (action === 'publish' ? '?published=1' : '?draft_saved=1'));
        } catch (error) {
            editor.inert = false; submitting = false; conflict = !!error.conflict;
            editor.dispatchEvent(new Event('appearance:submit-failed')); status(error.message, true);
        }
    };
    function bind() {
        const form = formOf();
        editor.querySelector('[data-draft-autosave]').checked = autosave;
        editor.querySelector('[data-draft-autosave]').addEventListener('change', event => {
            autosave = event.target.checked;
            try { localStorage.setItem(preference, autosave ? 'on' : 'off'); } catch {}
            status(autosave ? 'Автосохранение включено' : 'Автосохранение выключено');
            scheduleSave();
        });
        for (const name of ['appearance:change', 'appearance:sections-changed', 'input', 'change']) editor.addEventListener(name, queueRecord);
        editor.addEventListener('appearance:drag-start', () => { dragging = true; clearTimeout(timer); buttons(); });
        editor.addEventListener('appearance:drag-end', () => { dragging = false; record(null); buttons(); });
        editor.querySelector('[data-history-undo]').addEventListener('click', () => restore(index - 1));
        editor.querySelector('[data-history-redo]').addEventListener('click', () => restore(index + 1));
        editor.querySelectorAll('[data-history-undo],[data-history-redo]').forEach(button => button.addEventListener('mousedown', event => event.preventDefault()));
        editor.querySelector('[data-history-open]').addEventListener('click', showVersions);
        editor.querySelector('[data-history-close]').addEventListener('click', () => editor.querySelector('[data-revisions-dialog]').close());
        editor.querySelector('[data-revisions-dialog]').addEventListener('click', event => { if (event.target === event.currentTarget) event.currentTarget.close(); });
        editor.querySelector('[data-editor-exit-cancel]').addEventListener('click', cancelExit);
        editor.querySelector('[data-editor-exit-confirm]').addEventListener('click', finishExit);
        editor.querySelector('[data-editor-exit-dialog]').addEventListener('cancel', event => { event.preventDefault(); cancelExit(); });
        form.addEventListener('submit', submit);
        const keyboard = doc => {
            if (doc && !keyboardDocuments.has(doc)) { keyboardDocuments.add(doc); doc.addEventListener('keydown', shortcut); }
        };
        editor.addEventListener('appearance:canvas-ready', event => keyboard(event.detail.frame.contentDocument));
        keyboard(editor.querySelector('[data-appearance-frame]').contentDocument);
    }
    bind(); states = [capture()]; index = 0; buttons();
    function shortcut(event) {
        if (editor.dataset.merchantPageActive === '1' || event.target.closest?.('.merchant-builder-dialog')) return;
        const frame = event.target.ownerDocument?.defaultView?.frameElement;
        if (event.isComposing || !(event.ctrlKey || event.metaKey) || event.altKey || (!editor.contains(event.target) && !editor.contains(frame))) return;
        const key = event.key.toLowerCase();
        if (key !== 'z' && key !== 'y') return;
        event.preventDefault();
        if (submitting || dragging) return;
        record(null);
        restore(index + ((key === 'y' || event.shiftKey) ? 1 : -1));
    }
    document.addEventListener('keydown', shortcut);
})();
