(() => {
    const blocks=[...document.querySelectorAll('[data-store-promotion]')].map(node=>({node,end:Date.parse(node.dataset.endsAt || ''),offset:Number(node.dataset.serverTime)*1000-Date.now(),expired:false}));
    const tick=()=>blocks.forEach(block=>{
        if(!Number.isFinite(block.end) || block.expired) return;
        const remaining=Math.max(0,Math.ceil((block.end-Date.now()-block.offset)/1000));
        if(!remaining) {
            block.expired=true;block.node.querySelector('[data-promo-actions]')?.setAttribute('hidden','');
            block.node.querySelector('[data-promo-availability]').textContent='Акция завершена.';
            block.node.querySelector('[data-promo-countdown]')?.replaceChildren();return;
        }
        const out=block.node.querySelector('[data-promo-countdown]');if(!out)return;
        const days=Math.floor(remaining/86400),hours=Math.floor(remaining%86400/3600),minutes=Math.floor(remaining%3600/60),seconds=remaining%60;
        out.textContent=(days?days+' д ':'')+[hours,minutes,seconds].map(v=>String(v).padStart(2,'0')).join(':');
    });
    blocks.forEach(({node})=>node.querySelector('[data-promo-copy]')?.addEventListener('click',async()=>{
        const code=node.querySelector('[data-promo-code]'),status=node.querySelector('[data-copy-status]');
        try {await navigator.clipboard.writeText(code.textContent);status.textContent='Скопировано';}
        catch {const range=document.createRange();range.selectNodeContents(code);getSelection()?.removeAllRanges();getSelection()?.addRange(range);status.textContent='Не удалось скопировать';}
    }));
    tick();if(blocks.some(block=>Number.isFinite(block.end)))setInterval(tick,1000);
    document.addEventListener('visibilitychange',tick);
})();
