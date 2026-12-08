(() => {
    const cardMedia = new WeakMap();
    const updateImage = (form, option) => {
        const media = cardMedia.get(form);
        if (!media) return;
        const variantImage = option?.value ? option.dataset.image : '';
        const url = variantImage || media.source;
        if (!url) {
            media.image?.remove(); media.image = null;
            if (media.placeholder) media.placeholder.hidden = false;
            return;
        }
        if (!media.image) {
            media.image = document.createElement('img');
            media.image.loading = 'lazy'; media.image.decoding = 'async';
            media.container.append(media.image);
        }
        if (media.image.getAttribute('src') !== url) media.image.setAttribute('src', url);
        media.image.alt = variantImage ? form.dataset.productName + ' - ' + option.dataset.imageName : media.alt;
        for (const name of ['srcset', 'sizes']) {
            if (!variantImage && media[name]) media.image.setAttribute(name, media[name]);
            else media.image.removeAttribute(name);
        }
        if (media.placeholder) media.placeholder.hidden = true;
    };
    const updateQuantity = (form, value) => {
        const maximum = Math.max(1, Math.min(99, Number(form.dataset.quantityMax) || 99));
        const variant = form.elements.variant_id;
        const minimum = (variant && !variant.value) || form.dataset.purchaseReset === '1' ? 0 : 1;
        const next = Math.max(minimum, Math.min(maximum, value));
        form.elements.quantity.value = String(next);
        form.querySelectorAll('[data-purchase-value]').forEach(node => { node.textContent = String(next); });
        const minus = form.querySelector('[data-quantity-adjust="-1"]');
        const plus = form.querySelector('[data-quantity-adjust="1"]');
        const editor = form.dataset.purchaseEditor === '1';
        if (minus) { minus.disabled = !editor && next <= minimum; minus.setAttribute('aria-disabled', String(next <= minimum)); }
        if (plus) { plus.disabled = !editor && next >= maximum; plus.setAttribute('aria-disabled', String(next >= maximum)); }
        const submit = form.querySelector('.purchase-submit');
        const quick = form.querySelector('[data-quick-order]');
        if (quick) quick.disabled = !editor && (form.dataset.purchasePreview === '1' || form.dataset.purchaseUnavailable === '1' || form.dataset.purchaseSubmitting === '1');
        if (submit) {
            submit.setAttribute('aria-label', `Добавить ${next} шт. товара «${form.dataset.productName}» в корзину`);
            submit.disabled = !editor && (form.dataset.purchasePreview === '1' || form.dataset.purchaseUnavailable === '1' || (variant && !variant.value) || next < 1 || form.dataset.purchaseSubmitting === '1');
            submit.setAttribute('aria-disabled', String(form.dataset.purchasePreview === '1' || submit.disabled));
        }
    };
    const updateVariant = form => {
        const select = form.elements.variant_id;
        if (!select) return;
        const option = select.selectedOptions[0];
        updateImage(form, option);
        const selected = Boolean(select.value && option);
        const available = selected ? Number(option.dataset.maximum) : 0;
        form.dataset.purchaseUnavailable = selected && available < 1 ? '1' : '0';
        form.dataset.quantityMax = String(Math.max(1, available));
        form.querySelectorAll('[data-card-variant]').forEach(button => {
            button.setAttribute('aria-pressed', String(button.dataset.cardVariant === select.value));
            button.disabled = form.dataset.purchaseEditor !== '1' && ([...select.options].find(item => item.value === button.dataset.cardVariant)?.disabled || false);
        });
        const status = form.querySelector('[data-card-variant-status]');
        if (status) status.textContent = selected && available < 1 ? 'Нет в наличии' : '';
        const price = form.closest('.product-card')?.querySelector('[data-card-price]');
        if (price && selected) price.textContent = new Intl.NumberFormat('ru-RU', {style: 'currency', currency: form.dataset.purchaseCurrency}).format(Number(option.dataset.price));
        else if (price && form.dataset.purchaseInitialPrice) price.textContent = form.dataset.purchaseInitialPrice;
        updateQuantity(form, selected ? (Number(form.elements.quantity.value) || 1) : 0);
    };
    const initialize = root => {
        root.querySelectorAll('[data-card-purchase]').forEach(form => {
            if (form.dataset.purchaseReady) return;
            form.dataset.purchaseReady = '1';
            const container = form.closest('.product-card')?.querySelector('.product-media');
            if (container) {
                const image = container.querySelector(':scope > img');
                cardMedia.set(form, {container, image, source: image?.getAttribute('src') || '', alt: image?.alt || form.dataset.productName, srcset: image?.getAttribute('srcset'), sizes: image?.getAttribute('sizes'), placeholder: container.querySelector('.store-image-placeholder,span')});
            }
            form.dataset.purchaseInitialPrice = form.closest('.product-card')?.querySelector('[data-card-price]')?.textContent || '';
            const select = form.elements.variant_id;
            if (select) {
                const native = form.dataset.cardPickerMode === 'select';
                select.hidden = !native;
                select.required = false;
                form.querySelector('[data-card-variant-options]').hidden = native;
                updateVariant(form);
            } else updateQuantity(form, Number(form.elements.quantity.value) || 1);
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
        if (form.dataset.purchaseEditor !== '1' && form.elements.variant_id && !form.elements.variant_id.value) {
            form.elements.variant_id.focus();
            try { form.elements.variant_id.showPicker?.(); } catch (_) { /* Focus remains available when native picker opening is unsupported. */ }
            return;
        }
        updateQuantity(form, (Number(input.value) || 0) + Number(button.dataset.quantityAdjust));
    });
    document.addEventListener('change', event => { if (event.target.matches('[data-card-variant-select]')) updateVariant(event.target.form); });
    document.addEventListener('submit', async event => {
        const form = event.target.closest('form');
        if (form?.dataset.purchasePreview === '1') {
            event.preventDefault();
            return;
        }
        if (!form?.matches('[data-card-purchase]')) return;
        event.preventDefault();
        if (form.dataset.purchaseSubmitting === '1' || (form.elements.variant_id && !form.elements.variant_id.value) || Number(form.elements.quantity.value) < 1) return;
        const data = new FormData(form);
        const fingerprint = new URLSearchParams(data).toString();
        if (form.dataset.purchaseFingerprint !== fingerprint) { form.dataset.purchaseFingerprint = fingerprint; form.dataset.purchaseRequestId = crypto.randomUUID(); }
        data.set('request_id', form.dataset.purchaseRequestId);
        const controls = [...form.querySelectorAll('button,input,select')].map(node => [node, node.disabled]);
        form.dataset.purchaseSubmitting = '1'; form.setAttribute('aria-busy', 'true'); controls.forEach(([node]) => { node.disabled = true; });
        const status = form.querySelector('[data-card-purchase-status]');
        if (status) status.textContent = '';
        const controller = new AbortController();
        const timeout = setTimeout(() => controller.abort(), 15000);
        try {
            const response = await fetch(form.action, {method: 'POST', credentials: 'same-origin', headers: {Accept: 'application/json'}, body: data, signal: controller.signal});
            if (!response.headers.get('content-type')?.includes('application/json')) throw new Error('Не удалось добавить товар. Повторите попытку.');
            const result = await response.json();
            if (!response.ok || result.accepted !== true || result.productId !== data.get('product_id') || (result.variantId || '') !== (data.get('variant_id') || '')) throw new Error(result.error || 'Не удалось добавить товар. Повторите попытку.');
            if (form.elements.variant_id) form.elements.variant_id.value = '';
            form.dataset.purchaseReset = '1'; form.elements.quantity.value = '0';
            delete form.dataset.purchaseRequestId; delete form.dataset.purchaseFingerprint;
            if (status) status.textContent = 'Добавлено в корзину';
            document.dispatchEvent(new CustomEvent('shopsbox:cart-updated', {detail: {...result, source: form}}));
        } catch (error) {
            if (status) status.textContent = error.name !== 'Error' ? 'Нет подтверждения от сервера. Повторите попытку.' : (error.message || 'Не удалось добавить товар. Повторите попытку.');
        } finally {
            clearTimeout(timeout);
            controls.forEach(([node, disabled]) => { node.disabled = disabled; }); delete form.dataset.purchaseSubmitting; form.removeAttribute('aria-busy');
            if (form.elements.variant_id) updateVariant(form); else updateQuantity(form, Number(form.elements.quantity.value));
        }
    });
    document.addEventListener('shopsbox:catalog-updated', event => initialize(event.detail));
    window.addEventListener('pageshow', () => document.querySelectorAll('[data-card-purchase]').forEach(updateVariant));
    initialize(document);
})();
