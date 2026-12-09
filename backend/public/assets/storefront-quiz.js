(() => {
    document.querySelectorAll('[data-store-quiz]').forEach(form => {
        const questions=[...form.querySelectorAll('[data-quiz-step]')],contact=form.querySelector('[data-quiz-contact]');
        const steps=[...questions,contact],navigation=form.querySelector('[data-quiz-navigation]'),counter=form.querySelector('[data-quiz-counter]');
        const back=form.querySelector('[data-quiz-back]'),next=form.querySelector('[data-quiz-next]');
        let current=0,locked=false;
        const show=(index,focus=false)=>{
            current=index;steps.forEach((step,i)=>step.hidden=i!==index);
            back.hidden=index===0;next.hidden=index===questions.length;
            counter.textContent='Шаг '+(index+1)+' из '+steps.length+(index===questions.length?' - Контакты':'');
            if(focus) (steps[index].querySelector('input:not([type=hidden])') || steps[index]).focus({preventScroll:true});
        };
        navigation.hidden=false;counter.hidden=false;show(0);
        back.addEventListener('click',()=>{if(!locked && current>0)show(current-1,true);});
        next.addEventListener('click',()=>{
            if(locked || current>=questions.length)return;
            const input=questions[current].querySelector('input');
            if(!input.reportValidity())return;
            show(current+1,true);
        });
        form.addEventListener('invalid',event=>{
            const index=steps.findIndex(step=>step.contains(event.target));
            if(index>=0 && steps[index].hidden)show(index);
        },true);
        form.addEventListener('shopsbox:lead-state',event=>{
            locked=event.detail.locked;back.disabled=locked;next.disabled=locked;
            if(event.detail.accepted)show(0);
        });
        form.addEventListener('keydown',event=>{
            if(event.key==='Enter' && current<questions.length && event.target.matches('input[type=radio]')) {event.preventDefault();next.click();}
        });
    });
})();
