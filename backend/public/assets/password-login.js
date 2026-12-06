(() => {
    const form = document.querySelector('[data-password-login]');
    const token = form?.querySelector('[name="_token"]');
    const error = document.querySelector('[data-login-error]');
    if (!form || !token || !error) return;

    let submitting = false;
    form.addEventListener('submit', async event => {
        event.preventDefault();
        if (submitting) return;
        submitting = true;
        const buttons = [...form.querySelectorAll('[type="submit"]')];
        buttons.forEach(button => { button.disabled = true; });
        form.setAttribute('aria-busy', 'true');
        error.hidden = true;
        const controller = new AbortController();
        const timeout = setTimeout(() => controller.abort(), 10000);
        let navigating = false;
        try {
            const response = await fetch(form.dataset.csrfUrl, {
                credentials: 'same-origin', cache: 'no-store', redirect: 'error',
                referrerPolicy: 'no-referrer', signal: controller.signal,
                headers: {Accept: 'application/json'}
            });
            if (!response.ok || !response.headers.get('Content-Type')?.startsWith('application/json')) throw new Error('CSRF refresh failed');
            const data = await response.json();
            if (typeof data.token !== 'string' || data.token.length < 16 || data.token.length > 512) throw new Error('Invalid CSRF response');
            token.value = data.token;
            if (!form.reportValidity()) return;
            navigating = true;
            HTMLFormElement.prototype.submit.call(form);
        } catch {
            error.textContent = 'Не удалось подтвердить форму входа. Попробуйте ещё раз.';
            error.hidden = false;
        } finally {
            clearTimeout(timeout);
            if (!navigating) {
                submitting = false;
                buttons.forEach(button => { button.disabled = false; });
                form.removeAttribute('aria-busy');
            }
        }
    });
})();
