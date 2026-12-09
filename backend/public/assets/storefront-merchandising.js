(() => {
    'use strict';
    let opener = null;
    document.addEventListener('click', event => {
        const trigger = event.target.closest('[data-product-preview-open]');
        if (trigger && !event.ctrlKey && !event.metaKey && !event.shiftKey && event.button === 0) {
            const dialog = trigger.nextElementSibling;
            if (!dialog?.matches('[data-product-preview-dialog]') || typeof dialog.showModal !== 'function') return;
            event.preventDefault(); opener = trigger; dialog.showModal();
            dialog.querySelector('[data-product-preview-close]').focus();
            document.dispatchEvent(new CustomEvent('shopsbox:product-preview'));
        }
        const close = event.target.closest('[data-product-preview-close]');
        if (close) close.closest('dialog').close();
        if (event.target.matches?.('[data-product-preview-dialog]')) {
            const box = event.target.getBoundingClientRect();
            if (event.clientX < box.left || event.clientX > box.right || event.clientY < box.top || event.clientY > box.bottom) event.target.close();
        }
    });
    document.addEventListener('close', event => { if (event.target.matches?.('[data-product-preview-dialog]')) opener?.focus(); }, true);
})();
