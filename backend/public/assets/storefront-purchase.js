(() => {
    document.addEventListener('click', event => {
        const button = event.target.closest('[data-quantity-adjust]');
        if (!button || button.disabled) return;
        const form = button.closest('[data-card-purchase]');
        if (!form) return;
        const input = form.elements.quantity;
        const maximum = Math.max(1, Math.min(99, Number(form.dataset.quantityMax) || 99));
        const next = Math.max(1, Math.min(maximum, (Number(input.value) || 1) + Number(button.dataset.quantityAdjust)));
        input.value = String(next);
        form.querySelectorAll('[data-purchase-value]').forEach(node => { node.textContent = String(next); });
        form.querySelector('[data-quantity-adjust="-1"]').disabled = next <= 1;
        form.querySelector('[data-quantity-adjust="1"]').disabled = next >= maximum;
        form.querySelector('[type=submit]').setAttribute('aria-label', `Добавить ${next} шт. товара «${form.dataset.productName}» в корзину`);
    });
})();
