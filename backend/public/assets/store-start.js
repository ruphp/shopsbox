(() => {
    document.querySelector('[data-start-theme]')?.addEventListener('change', event => event.target.form.requestSubmit());
    const form=document.querySelector('[data-start-form]');
    if (!form) return;
    const demos=[...form.querySelectorAll('[data-start-demo]')],empty=form.querySelector('[data-start-empty]');
    empty.addEventListener('change',()=>{if(empty.checked)demos.forEach(input=>input.checked=false);});
    demos.forEach(input=>input.addEventListener('change',()=>{empty.checked=demos.every(input=>!input.checked);}));
})();
