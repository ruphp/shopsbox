(() => {
    const updateQuantity = (form, value) => {
        const maximum = Math.max(1, Math.min(99, Number(form.dataset.quantityMax) || 99));
        const next = Math.max(1, Math.min(maximum, value));
        form.elements.quantity.value = String(next);
        form.querySelectorAll('[data-purchase-value]').forEach(node => { node.textContent = String(next); });
        const minus = form.querySelector('[data-quantity-adjust="-1"]');
        const plus = form.querySelector('[data-quantity-adjust="1"]');
        if (minus) minus.disabled = next <= 1;
        if (plus) plus.disabled = next >= maximum;
        form.querySelector('.purchase-submit')?.setAttribute('aria-label', `Добавить ${next} шт. товара «${form.dataset.productName}» в корзину`);
    };
    const updateVariant = form => {
        const select = form.elements.variant_id;
        if (!select) return;
        const option = select.selectedOptions[0];
        const selected = Boolean(select.value && option);
        const available = selected ? Number(option.dataset.maximum) : 0;
        form.dataset.quantityMax = String(Math.max(1, available));
        form.querySelectorAll('[data-card-variant]').forEach(button => {
            button.setAttribute('aria-pressed', String(button.dataset.cardVariant === select.value));
            button.disabled = [...select.options].find(item => item.value === button.dataset.cardVariant)?.disabled || false;
        });
        const status = form.querySelector('[data-card-variant-status]');
        if (status) status.textContent = selected && available < 1 ? 'Нет в наличии' : '';
        const submit = form.querySelector('.purchase-submit');
        if (submit) {
            const editor = submit.type === 'button' && form.dataset.purchasePreview === '1';
            submit.disabled = (!editor && form.dataset.purchasePreview === '1') || !selected || available < 1;
            submit.setAttribute('aria-disabled', String(form.dataset.purchasePreview === '1' || submit.disabled));
        }
        const price = form.closest('.product-card')?.querySelector('[data-card-price]');
        if (price && selected) price.textContent = new Intl.NumberFormat('ru-RU', {style: 'currency', currency: form.dataset.purchaseCurrency}).format(Number(option.dataset.price));
        updateQuantity(form, Number(form.elements.quantity.value) || 1);
    };
    const initialize = root => {
        root.querySelectorAll('[data-card-purchase]').forEach(form => {
            if (form.dataset.purchaseReady) return;
            form.dataset.purchaseReady = '1';
            const select = form.elements.variant_id;
            if (select) {
                select.hidden = true;
                select.required = false;
                form.querySelector('[data-card-variant-options]').hidden = false;
                updateVariant(form);
            }
        });
    };
    document.addEventListener('click', event => {
        const variant = event.target.closest('[data-card-variant]');
        if (variant && !variant.disabled) {
            const form = variant.closest('[data-card-purchase]');
            form.elements.variant_id.value = variant.dataset.cardVariant;
            updateVariant(form);
            return;
        }
        const button = event.target.closest('[data-quantity-adjust]');
        if (!button || button.disabled) return;
        const form = button.closest('[data-card-purchase]');
        if (!form) return;
        const input = form.elements.quantity;
        updateQuantity(form, (Number(input.value) || 1) + Number(button.dataset.quantityAdjust));
    });
    document.addEventListener('change', event => { if (event.target.matches('[data-card-variant-select]')) updateVariant(event.target.form); });
    document.addEventListener('submit', event => {
        const form = event.target.closest('form');
        if (form?.dataset.purchasePreview === '1') {
            event.preventDefault();
            return;
        }
        if (form?.matches('[data-card-purchase]') && form.elements.variant_id && !form.elements.variant_id.value) event.preventDefault();
    });
    document.addEventListener('shopsbox:catalog-updated', event => initialize(event.detail));
    window.addEventListener('pageshow', () => document.querySelectorAll('[data-card-purchase]').forEach(updateVariant));
    initialize(document);
})();
