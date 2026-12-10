(() => {
    const content = new Set(['text', 'label', 'url', 'html', 'code', 'author', 'meta', 'image_id', 'background_image_id', 'mobile_background_image_id', 'alt', 'decorative', 'block_id', 'section-label', 'title', 'description', 'submit_label', 'trigger_label', 'questions', 'coupon_code','button_label','button_url']);
    const advanced = new Set(['destination', 'surface', 'placement', 'visibility', 'responsive-hidden']);
    window.ShopsBoxEditor = window.ShopsBoxEditor || {};
    window.ShopsBoxEditor.objectFields = (body, tabs, selected) => {
        const groups = new Map();
        [...body.children].forEach(child => {
            if (child.matches('legend,summary,.layout-row-editor,.layout-column-editor,.layout-element-list,h4')) { child.classList.add('navigation-field-hidden'); return; }
            const key = child.querySelector('[data-layout-field]')?.dataset.layoutField;
            groups.set(child, child.dataset.layoutTab || (child.classList.contains('layout-tools') || advanced.has(key) ? 'advanced' : content.has(key) || child.classList.contains('layout-command') ? 'content' : 'settings'));
        });
        const available = new Set(groups.values());
        if (!available.has(selected)) selected = available.values().next().value || 'settings';
        groups.forEach((group, child) => child.classList.toggle('navigation-field-hidden', group !== selected));
        tabs.querySelectorAll('button').forEach(button => { const key = button.dataset.navigationTab; button.hidden = !available.has(key); button.setAttribute('aria-selected', String(key === selected)); button.classList.toggle('is-active', key === selected); });
        return selected;
    };
})();
