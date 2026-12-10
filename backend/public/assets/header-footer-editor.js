(() => {
    const initialize = (editor = document.querySelector('[data-appearance-editor]')) => {
        if (!editor) return;
        const changed = () => editor.dispatchEvent(new Event('appearance:change'));
        editor.querySelectorAll('.header-position-editor').forEach(panel => {
            const open = panel.querySelector('[data-header-scheme-open]');
            const dialog = panel.querySelector('[data-header-scheme-dialog]');
            if (!open || !dialog) return;
            const sync = () => {
                const current = dialog.querySelector('input:checked');
                if (!current) return;
                open.querySelector('[data-scheme]').dataset.scheme = current.value;
                open.querySelector('[data-header-scheme-caption]').textContent = current.nextElementSibling.lastElementChild.textContent;
                panel.querySelector('[data-header-grid-editor] span').textContent = current.value === 'grid' ? 'Редактировать каркас' : 'Собрать шапку';
            };
            open.addEventListener('click', () => dialog.showModal());
            dialog.querySelector('[data-header-scheme-close]').addEventListener('click', () => dialog.close());
            dialog.addEventListener('click', event => { if (event.target === dialog) dialog.close(); });
            dialog.addEventListener('change', () => { sync(); dialog.close(); open.focus(); });
            editor.addEventListener('appearance:canvas-ready', sync);
        });
        const syncInheritedColors = () => {
            const doc = editor.querySelector('[data-appearance-frame]')?.contentDocument;
            if (!doc?.defaultView) return;
            editor.querySelectorAll('[data-chrome-color]').forEach(control => {
                const input = control.querySelector('input[type=color]');
                if (!input.disabled) return;
                let target = doc.querySelector('.storefront-' + control.dataset.chromePart);
                if (!target) return;
                const background = control.dataset.chromeColor === 'background';
                if (!background) target = target.querySelector('.storefront-menu > a, .chrome-footer-menu a') || target;
                let color = doc.defaultView.getComputedStyle(target)[background ? 'backgroundColor' : 'color'];
                while (background && (color === 'transparent' || color === 'rgba(0, 0, 0, 0)') && target.parentElement) {
                    target = target.parentElement;
                    color = doc.defaultView.getComputedStyle(target).backgroundColor;
                }
                const rgb = color.match(/^rgba?\(\s*(\d+)[, ]+\s*(\d+)[, ]+\s*(\d+)/);
                if (rgb) input.value = '#' + rgb.slice(1, 4).map(value => Number(value).toString(16).padStart(2, '0')).join('');
            });
        };
        editor.addEventListener('appearance:canvas-ready', syncInheritedColors);
        const buyerPreview = () => {
            const menu = editor.querySelector('[data-appearance-frame]')?.contentDocument?.querySelector('[data-buyer-header]');
            if (!menu) return;
            const signed = editor.querySelector('[data-buyer-preview]')?.value === 'buyer';
            menu.querySelector('[data-buyer-caption]').textContent = signed ? (menu.dataset.buyerShowName === '1' ? 'Покупатель' : 'Кабинет') : (menu.dataset.buyerLabel || 'Войти');
            const guest = menu.querySelector('[data-buyer-guest]'), buyer = menu.querySelector('[data-buyer-signed]');
            if (guest) guest.hidden = signed;
            if (buyer) buyer.hidden = !signed;
        };
        editor.addEventListener('appearance:canvas-ready', buyerPreview);
        editor.querySelector('[data-buyer-preview]')?.addEventListener('change', buyerPreview);
        syncInheritedColors();
        editor.querySelectorAll('[data-chrome-background-mode]').forEach(mode => mode.addEventListener('change', () => {
            const input = mode.closest('.chrome-color').querySelector('input[type=color]');
            input.disabled = mode.value !== 'custom'; input.hidden = mode.value === 'none'; changed();
        }));
        editor.querySelectorAll('[data-chrome-inherit]').forEach(toggle => toggle.addEventListener('change', () => { toggle.closest('.chrome-color').querySelector('input[type=color]').disabled = toggle.checked; changed(); }));
        editor.querySelectorAll('[data-chrome-links]').forEach(root => {
            const part = root.dataset.chromeLinks;
            const list = root.querySelector('[data-chrome-link-list]');
            const choices = { category: JSON.parse(root.dataset.categories), page: JSON.parse(root.dataset.pages) };
            const rows = () => [...list.querySelectorAll('[data-chrome-link]')];
            const number = () => {
                rows().forEach((row, i) => {
                    row.querySelectorAll('[data-link-field]').forEach(field => { field.name = `chrome[${part}][links][${i}][${field.dataset.linkField}]`; });
                    row.querySelector('[data-link-up]').disabled = i === 0;
                    row.querySelector('[data-link-down]').disabled = i === rows().length - 1;
                });
                root.querySelector('[data-link-add]').disabled = rows().length >= 8;
                editor.dispatchEvent(new CustomEvent('appearance:chrome-links-changed', { detail: { part } }));
            };
            const target = row => {
                const type = row.querySelector('[data-link-field=type]').value;
                const wrap = row.querySelector('[data-link-target-wrap]');
                const previous = wrap.querySelector('[data-link-field=target]');
                const value = previous.value;
                const field = document.createElement(choices[type] ? 'select' : 'input');
                field.dataset.linkField = 'target';
                if (choices[type]) {
                    const available = [{ value: '', label: 'Выберите' }, ...choices[type]];
                    if (value && !available.some(choice => choice.value === value)) available.push({ value, label: 'Недоступная страница: ' + value });
                    available.forEach(choice => { const option = document.createElement('option'); option.value = choice.value; option.textContent = choice.label; option.disabled = choice.disabled === true; field.append(option); });
                } else { field.type = 'text'; field.maxLength = 500; }
                field.value = value; field.disabled = ['home', 'catalog'].includes(type); field.required = !field.disabled;
                wrap.hidden = field.disabled; previous.replaceWith(field); number();
            };
            const open = row => editor.dispatchEvent(new CustomEvent('appearance:chrome-link-open', { detail: { part, id: row.dataset.chromeLinkId } }));
            const bind = row => {
                row.dataset.chromeLinkId ||= crypto.randomUUID();
                const entry = document.createElement('button'); entry.type = 'button'; entry.className = 'chrome-link-open navigation-item'; entry.dataset.linkOpen = '';
                const label = document.createElement('span'), image = document.createElement('img'); image.src = '/assets/editor-icons/chevron-right.svg'; image.alt = '';
                const update = () => { label.textContent = row.querySelector('[data-link-field=label]').value || 'Новый пункт'; editor.dispatchEvent(new CustomEvent('appearance:chrome-link-label', { detail: { part, id: row.dataset.chromeLinkId, label: label.textContent } })); };
                update(); entry.append(label, image); row.prepend(entry); entry.addEventListener('click', () => open(row));
                row.querySelector('[data-link-field=label]').addEventListener('input', update);
                row.querySelector('[data-link-field=type]').addEventListener('change', () => { row.querySelector('[data-link-field=target]').value = ''; target(row); changed(); });
            };
            editor.addEventListener('appearance:merchant-page-updated', event => {
                const page = event.detail;
                choices.page = choices.page.filter(choice => choice.value !== page.slug);
                if (!page.deleted) choices.page.push({ value: page.slug, label: (page.publicTitle || page.title) + (page.published ? '' : ' (не опубликована)'), disabled: !page.published });
                root.dataset.pages = JSON.stringify(choices.page);
                rows().filter(row => row.querySelector('[data-link-field=type]').value === 'page').forEach(target);
            });
            rows().forEach(row => { target(row); bind(row); });
            list.addEventListener('click', event => {
                const row = event.target.closest('[data-chrome-link]'); if (!row) return;
                if (event.target.closest('[data-link-remove]')) row.remove();
                else if (event.target.closest('[data-link-up]') && row.previousElementSibling) list.insertBefore(row, row.previousElementSibling);
                else if (event.target.closest('[data-link-down]') && row.nextElementSibling) list.insertBefore(row.nextElementSibling, row);
                else return;
                number(); changed();
            });
            root.querySelector('[data-link-add]').addEventListener('click', () => {
                if (rows().length >= 8) return;
                const row = document.createElement('div'); row.className = 'chrome-link-row'; row.dataset.chromeLink = '';
                const tools = document.createElement('div'); tools.className = 'chrome-link-tools';
                for (const [action, icon, text] of [['up', 'arrow-up', 'Переместить ссылку выше'], ['down', 'arrow-down', 'Переместить ссылку ниже'], ['remove', 'trash-2', 'Удалить ссылку']]) {
                    const button = document.createElement('button'); button.type = 'button'; button.className = 'icon-button'; button.dataset['link' + action[0].toUpperCase() + action.slice(1)] = ''; button.title = text; button.setAttribute('aria-label', text);
                    const img = document.createElement('img'); img.src = '/assets/editor-icons/' + icon + '.svg'; img.alt = ''; button.append(img); tools.append(button);
                }
                row.append(tools);
                for (const [key, label] of [['label', 'Название ссылки'], ['type', 'Назначение'], ['target', 'Адрес или страница']]) {
                    const wrap = document.createElement('label'); wrap.className = 'appearance-field'; const title = document.createElement('span'); title.textContent = label;
                    const field = document.createElement(key === 'type' ? 'select' : 'input'); field.dataset.linkField = key;
                    if (key === 'type') for (const [value, text] of Object.entries({ home: 'Главная', catalog: 'Каталог', category: 'Категория', page: 'Страница магазина', url: 'Внешняя ссылка' })) { const option = document.createElement('option'); option.value = value; option.textContent = text; field.append(option); }
                    else { field.type = 'text'; field.maxLength = key === 'label' ? 60 : 500; }
                    field.value = key === 'label' ? 'Новая ссылка' : (key === 'type' ? 'catalog' : ''); field.required = key === 'label';
                    if (key === 'target') wrap.dataset.linkTargetWrap = '';
                    wrap.append(title, field); row.append(wrap);
                }
                const label = document.createElement('label'); label.className = 'active-check'; const check = document.createElement('input'); check.type = 'checkbox'; check.value = '1'; check.dataset.linkField = 'new_tab'; label.append(check, document.createTextNode(' В новой вкладке')); row.append(label);
                list.append(row); target(row); bind(row); number(); changed(); open(row); row.querySelector('[data-link-field=label]').focus();
            });
            number();
        });
    };
    window.ShopsBoxEditor = window.ShopsBoxEditor || {};
    window.ShopsBoxEditor.chrome = initialize;
    initialize();
})();
