(() => {
  'use strict';
  document.querySelectorAll('[data-stock-selection]').forEach(select => {
    const update = () => {
      const [product, variant = ''] = select.value.split(':');
      select.form.querySelector('[data-stock-product]').value = product;
      select.form.querySelector('[data-stock-variant]').value = variant;
    };
    select.addEventListener('change', update);
    update();
  });
})();
