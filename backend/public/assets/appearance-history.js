(() => {
    const editor=document.querySelector('[data-appearance-editor]');if(!editor)return;
    const api=window.ShopsBoxEditor,form=editor.querySelector('form.appearance-layout');
    const key=()=>{const data=new FormData(form);for(const field of ['_token','appearance_version','editing_token'])data.delete(field);return new URLSearchParams(data).toString();};
    const baseline=key();let submitting=false,exitTarget=null;
    const status=(text,error=false)=>{const node=editor.querySelector('[data-draft-status]');node.hidden=!text;node.textContent=text;node.classList.toggle('is-error',error);};
    const destination=target=>{
        if(target?.url)return target.url;
        const last=target?.stack?.at(-1);
        return last?.kind==='merchant-page'?form.action+'?page='+encodeURIComponent(last.slug):form.action;
    };
    const leave=()=>{editor.dispatchEvent(new Event('appearance:exit-approved'));window.location.assign(destination(exitTarget));};
    api.hasUncommittedAppearance=()=>!!editor.querySelector('[data-appearance-initial-change]')||key()!==baseline;
    const syncSave=()=>form.querySelectorAll('button[name=appearance_action]').forEach(button=>{button.disabled=submitting||!api.hasUncommittedAppearance();});
    for(const event of ['input','change','appearance:change','appearance:sections-changed','appearance:canvas-ready'])editor.addEventListener(event,()=>queueMicrotask(syncSave));
    syncSave();
    api.requestEditorExit=(stack,url=null,section='')=>{
        if(submitting)return;exitTarget={stack,url};
        if(!api.hasUncommittedAppearance()){leave();return;}
        const dialog=editor.querySelector('[data-editor-exit-dialog]');dialog.querySelector('h2').textContent=section?'Выйти из раздела «'+section+'» без сохранения?':'Выйти без сохранения?';dialog.showModal();dialog.querySelector('[data-editor-exit-cancel]').focus();
    };
    const exitDialog=editor.querySelector('[data-editor-exit-dialog]');
    editor.querySelector('[data-editor-exit-cancel]').addEventListener('click',()=>{exitDialog.close();exitTarget=null;});
    editor.querySelector('[data-editor-exit-confirm]').addEventListener('click',leave);
    exitDialog.addEventListener('cancel',()=>{exitTarget=null;});
    form.addEventListener('submit',async event=>{
        event.preventDefault();if(submitting||(!api.hasUncommittedAppearance()&&!event.submitter?.matches('[data-apply-native]')))return;
        if(!form.reportValidity()){editor.dispatchEvent(new Event('appearance:submit-failed'));return;}
        submitting=true;editor.inert=true;status('Сохранение...');const data=new FormData(form);data.set('appearance_action','publish');
        const request=new AbortController(),timeout=setTimeout(()=>request.abort(),20000);
        try{
            const response=await fetch(form.action,{method:'POST',body:data,credentials:'same-origin',headers:{Accept:'application/json'},signal:request.signal});
            const result=response.headers.get('content-type')?.includes('application/json')?await response.json():null;
            if(!response.ok||response.redirected)throw new Error(result?.error||'Не удалось сохранить. Изменения остались в редакторе.');
            editor.dispatchEvent(new Event('appearance:exit-approved'));window.location.assign(form.action+'?saved=1');
        }catch(error){submitting=false;editor.inert=false;status(error.name==='AbortError'?'Не удалось подтвердить сохранение. Изменения остались в редакторе.':error.message||'Нет связи с сервером. Изменения остались в редакторе.',true);editor.dispatchEvent(new Event('appearance:submit-failed'));}
        finally{clearTimeout(timeout);}
    });
})();
