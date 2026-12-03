(() => {
    document.querySelectorAll('[data-product-carousel]').forEach((carousel) => {
        const track = carousel.querySelector('[data-carousel-track]');
        const previous = carousel.querySelector('[data-carousel-prev]');
        const next = carousel.querySelector('[data-carousel-next]');
        if (!track) return;
        const interval = Math.max(3000, Number(carousel.dataset.interval) || 5000);
        const motion = window.matchMedia('(prefers-reduced-motion: reduce)');
        const autoplay = carousel.dataset.autoplay === '1';
        let timer = null;
        let hovered = false;
        let pressed = false;

        const step = () => {
            const card = track.firstElementChild;
            if (!card) return track.clientWidth;
            const gap = Number.parseFloat(getComputedStyle(track).columnGap) || 0;
            return card.getBoundingClientRect().width + gap;
        };
        const hasOverflow = () => track.scrollWidth > track.clientWidth + 2;
        const atStart = () => track.scrollLeft <= 2;
        const atEnd = () => track.scrollLeft + track.clientWidth >= track.scrollWidth - 2;
        const update = () => {
            const enabled = hasOverflow();
            [previous, next].filter(Boolean).forEach(button => { button.disabled = !enabled; button.hidden = !enabled; });
            carousel.classList.toggle('has-overflow', enabled);
            carousel.classList.toggle('has-carousel-arrows', enabled && !!previous);
        };
        const move = (direction) => {
            if (!hasOverflow()) return;
            if (direction > 0 && atEnd()) {
                track.scrollTo({ left: 0, behavior: motion.matches ? 'instant' : 'smooth' });
                return;
            }
            if (direction < 0 && atStart()) {
                track.scrollTo({ left: track.scrollWidth, behavior: motion.matches ? 'instant' : 'smooth' });
                return;
            }
            track.scrollBy({ left: direction * step(), behavior: motion.matches ? 'instant' : 'smooth' });
        };
        const stop = () => {
            if (timer !== null) window.clearInterval(timer);
            timer = null;
        };
        const start = () => {
            stop();
            if (autoplay && !motion.matches && hasOverflow() && !document.hidden && !hovered && !pressed && !carousel.contains(document.activeElement)) {
                timer = window.setInterval(() => move(1), interval);
            }
        };
        const restart = () => {
            stop();
            start();
        };

        previous?.addEventListener('click', () => { move(-1); restart(); });
        next?.addEventListener('click', () => { move(1); restart(); });
        track.addEventListener('scroll', update, { passive: true });
        carousel.addEventListener('mouseenter', () => { hovered = true; stop(); });
        carousel.addEventListener('mouseleave', () => { hovered = false; start(); });
        carousel.addEventListener('focusin', stop);
        carousel.addEventListener('focusout', () => queueMicrotask(start));
        carousel.addEventListener('pointerdown', () => { pressed = true; stop(); });
        window.addEventListener('pointerup', () => { pressed = false; start(); });
        window.addEventListener('pointercancel', () => { pressed = false; start(); });
        track.addEventListener('keydown', event => {
            if (event.target !== track || !['ArrowLeft', 'ArrowRight', 'Home', 'End'].includes(event.key)) return;
            event.preventDefault();
            if (event.key === 'Home' || event.key === 'End') track.scrollTo({ left: event.key === 'Home' ? 0 : track.scrollWidth, behavior: motion.matches ? 'instant' : 'smooth' });
            else move(event.key === 'ArrowRight' ? 1 : -1);
        });
        motion.addEventListener('change', restart);
        document.addEventListener('visibilitychange', () => document.hidden ? stop() : start());
        window.addEventListener('resize', () => { update(); start(); });
        update();
        start();
    });
})();
