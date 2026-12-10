(() => {
    'use strict';
    document.querySelectorAll('form[data-demo-confirm]').forEach(form => form.addEventListener('submit', event => {
        if (!window.confirm(form.dataset.demoConfirm)) event.preventDefault();
    }));
})();
