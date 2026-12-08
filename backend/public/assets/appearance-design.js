(() => {
    const initialize = (editor = document.querySelector('[data-appearance-editor]')) => {
    const navigation = editor?.querySelector('[data-design-navigation]');
    if (!navigation) return;
    const panels = [...editor.querySelectorAll('fieldset[data-editor-panel=style]')];
    const menu = navigation.querySelector('[data-design-menu]');
    const back = navigation.querySelector('[data-design-back]');
    let selected = null;
    menu.replaceChildren();
    const display = () => {
        const active = editor.querySelector('[data-editor-tab=style]').classList.contains('is-active');
        navigation.hidden = !active;
        menu.hidden = selected !== null;
        back.hidden = selected === null;
        navigation.querySelector('h2').hidden = selected !== null;
        panels.forEach(panel => { panel.hidden = !active || panel !== selected; });
    };
    panels.forEach((panel, index) => {
        const legend = panel.querySelector(':scope > legend');
        const item = document.createElement('button'); item.type = 'button';
        item.className = 'design-menu-item'; item.dataset.designGroup = String(index);
        const text = document.createElement('span'); text.textContent = legend.textContent.trim();
        const arrow = document.createElement('span'); arrow.textContent = '›'; arrow.setAttribute('aria-hidden', 'true');
        item.append(text, arrow);
        item.addEventListener('click', () => {
            selected = panel;
            if (panel.classList.contains('is-collapsed')) legend.click();
            display(); back.focus();
        });
        menu.append(item);
        legend.classList.add('design-panel-title');
    });
    back.addEventListener('click', () => { selected = null; display(); menu.querySelector('button').focus(); });
    editor.querySelectorAll('[data-editor-tab]').forEach(tab => tab.addEventListener('click', () => { selected = null; display(); }));
    editor.querySelectorAll('[data-design-inherit]').forEach(toggle => toggle.addEventListener('change', () => {
        toggle.closest('[data-design-field]').querySelector('[data-design-value]').disabled = toggle.checked;
        editor.dispatchEvent(new Event('appearance:change'));
    }));
    const presetData = editor.querySelector('[data-style-presets]');
    const presetValue = editor.querySelector('[data-style-preset-value]');
    if (presetData && presetValue) {
        const presets = JSON.parse(presetData.textContent);
        const buttons = [...editor.querySelectorAll('[data-style-preset]')];
        let applying = false;
        const select = id => { presetValue.value = id; buttons.forEach(button => button.setAttribute('aria-pressed', String(button.dataset.stylePreset === id))); };
        buttons.forEach(button => button.addEventListener('click', () => {
            const preset = presets[button.dataset.stylePreset];
            if (!preset) return;
            applying = true;
            const color = editor.querySelector('[name=primary_color]');
            color.value = preset.primary_color;
            editor.querySelector('[name=font_family]').value = preset.font_family;
            for (const [key, value] of Object.entries(preset.design_tokens)) {
                const field = editor.querySelector('[data-design-field="' + key + '"]');
                if (!field) continue;
                field.querySelector('[data-design-inherit]').checked = false;
                const input = field.querySelector('[data-design-value]'); input.disabled = false; input.value = value;
            }
            const slide = editor.querySelector('[data-hero-slide]');
            if (slide) {
                const image = slide.querySelector('[data-slide-field=image_id]');
                image.value = preset.banner_id;
                slide.querySelector('[data-slide-field=overlay]').value = '0';
                slide.querySelector('[data-slide-field=text_tone]').value = preset.color_scheme === 'dark' ? 'light' : 'dark';
                if (!slide.classList.contains('is-active')) slide.querySelector('[data-slide-select]')?.click();
                image.dispatchEvent(new Event('change', {bubbles: true}));
            }
            select(preset.id);
            applying = false;
            editor.dispatchEvent(new Event('appearance:change'));
        }));
        editor.addEventListener('change', event => {
            if (!applying && event.target.matches('[data-global-style],[data-design-value],[data-design-inherit],[name=template],[data-slide-field=image_id],[data-slide-field=overlay],[data-slide-field=text_tone]')) select('');
        });
    }
    display();
    editor.querySelector('[name="storefront_tools[icon_set]"]')?.addEventListener('change', event => {
        editor.querySelector('.store-action-icon-preview img').src = '/assets/editor-icons/shopping-' + event.target.value + '.svg';
    });
    };
    window.ShopsBoxEditor = window.ShopsBoxEditor || {};
    window.ShopsBoxEditor.design = initialize;
    initialize();
})();
