(() => {
    const field = document.getElementById('seller-inn');
    const error = document.getElementById('seller-inn-error');
    if (!field || !error) return;

    const validate = () => {
        const valid = field.value === '' || /^(?:[0-9]{10}|[0-9]{12})$/.test(field.value);
        field.setCustomValidity(valid ? '' : error.textContent);
        field.setAttribute('aria-invalid', String(!valid));
        error.hidden = valid;
    };
    field.addEventListener('input', validate);
    field.addEventListener('blur', validate);
    field.addEventListener('invalid', validate);
    validate();
})();
