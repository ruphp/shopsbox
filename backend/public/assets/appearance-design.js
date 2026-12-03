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
    display();
    };
    window.ShopsBoxEditor = window.ShopsBoxEditor || {};
    window.ShopsBoxEditor.design = initialize;
    initialize();
})();
