(function () {
    function init() {
        document.querySelectorAll('[data-bs-testimonials]').forEach(function(root) {
            const track = root.querySelector('.bs-testimonials-track');
            const prev = root.querySelector('[data-bs-prev]');
            const next = root.querySelector('[data-bs-next]');
            const dots = root.querySelector('[data-bs-dots]');
            if (!track || !prev || !next || !dots || !track.firstElementChild) return;
            let offsets = [], active = 0;
            const behavior = () => window.matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth';
            function refresh() {
                const maxScroll = Math.max(0,track.scrollWidth - track.clientWidth);
                const hasOverflow = maxScroll > 3;
                prev.hidden = next.hidden = dots.hidden = !hasOverflow;
                prev.disabled = track.scrollLeft <= 2;
                next.disabled = track.scrollLeft >= maxScroll - 3;
                active = offsets.reduce((best,x,i) => Math.abs(x-track.scrollLeft) < Math.abs(offsets[best]-track.scrollLeft) ? i : best,0);
                Array.from(dots.children).forEach((dot,i) => {
                    if (i === active) dot.setAttribute('aria-current','true');
                    else dot.removeAttribute('aria-current');
                });
            }
            function go(i) {
                const offset = offsets[Math.max(0,Math.min(i,offsets.length-1))];
                if (offset !== undefined) track.scrollTo({left:offset,behavior:behavior()});
            }
            function rebuild() {
                const overflow = track.scrollWidth > track.clientWidth + 3;
                prev.hidden = next.hidden = !overflow;
                const gap = parseFloat(window.getComputedStyle(track).columnGap) || 0;
                const width = track.firstElementChild.getBoundingClientRect().width + gap;
                const perPage = Math.max(1,Math.round((track.clientWidth + gap)/width));
                const pages = Math.ceil(track.children.length / perPage);
                const limit = Math.max(0,track.scrollWidth - track.clientWidth);
                offsets = Array.from({length:pages},(_,i) => Math.min(i*perPage*width,limit));
                dots.replaceChildren();
                offsets.forEach((_,i) => {
                    const dot=document.createElement('button');
                    dot.type='button'; dot.className='bs-testimonials-dot';
                    dot.setAttribute('aria-label','Show testimonial page ' + (i+1));
                    dot.addEventListener('click',() => go(i)); dots.appendChild(dot);
                });
                refresh();
            }
            prev.addEventListener('click', () => go(active-1));
            next.addEventListener('click', () => go(active+1));
            track.addEventListener('scroll', refresh, {passive:true});
            window.addEventListener('resize', rebuild);
            rebuild();
            if ('ResizeObserver' in window) { new ResizeObserver(rebuild).observe(track); }
            root.querySelectorAll('[data-bs-more]').forEach(function(button) {
                const text = document.getElementById(button.getAttribute('aria-controls'));
                if (!text) return;
                function measure() {
                    if (button.getAttribute('aria-expanded') === 'true') return;
                    text.classList.add('bs-collapsed');
                    button.hidden = text.scrollHeight <= text.clientHeight + 2;
                    if (button.hidden) text.classList.remove('bs-collapsed');
                }
                button.addEventListener('click', function() {
                    const expanded = button.getAttribute('aria-expanded') === 'true';
                    button.setAttribute('aria-expanded', String(!expanded));
                    button.textContent = expanded ? 'Read more' : 'Read less';
                    text.classList.toggle('bs-collapsed', expanded);
                });
                measure();
                window.addEventListener('resize', measure);
            });
        });
    }
    if (document.readyState === 'loading') { document.addEventListener('DOMContentLoaded', init); }
    else { init(); }
}());
