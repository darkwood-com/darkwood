(() => {
    const log = document.querySelector('.dw-log');
    if (!log) return;
    const track = log.querySelector('.dw-log-track');
    if (!track) return;
    const articles = Array.from(track.querySelectorAll('article[id]'));
    const header = document.querySelector('.theme-menu, .dw-navbar--sticky, .sticky-lg-top');
    let frame, positions, active = -1;
    function update() {
        frame = null;
        if (!positions) {
            const pinned = header && ['fixed', 'sticky'].includes(getComputedStyle(header).position);
            const offset = (pinned ? header.getBoundingClientRect().height : 0) + 12;
            log.style.setProperty('--pin', offset + 'px');
            positions = articles.map(a => a.offsetTop);
        }
        const rect = track.getBoundingClientRect();
        const top = parseFloat(log.style.getPropertyValue('--pin'));
        const end = scrollY > 0 && scrollY + innerHeight >= document.documentElement.scrollHeight - 2;
        const line = top + 16 - rect.top;
        // The last few anchors may share a scroll position on a tall screen.
        const target = (end || scrollY === 0) && location.hash && document.getElementById(location.hash.slice(1));
        const selected = target && articles.includes(target) ? target.getBoundingClientRect() : null;
        const anchored = selected && selected.top >= -1 && selected.top < innerHeight;
        let index = Math.max(0, positions.findLastIndex(y => y <= line));
        if (end) index = articles.length - 1;
        if (anchored) {
            index = articles.indexOf(target);
        }
        // Fill the visible rail proportionally, like the blog reading indicator.
        // A fill ending exactly at the sticky title would scroll out of sight.
        const passed = Math.max(0, top - rect.top);
        const viewport = Math.max(1, innerHeight - top);
        const progress = Math.min(1, passed / Math.max(1, rect.height - viewport));
        const read = end ? rect.height : Math.min(rect.height, passed + viewport * progress);
        track.style.setProperty('--read', read + 'px');
        if (index === active) return;
        active = index;
        articles.forEach((article, i) => {
            article.toggleAttribute('data-read', i < index);
            article.toggleAttribute('data-current', i === index);
            const anchor = article.querySelector('h2 a');
            if (i === index) anchor?.setAttribute('aria-current', 'location');
            else anchor?.removeAttribute('aria-current');
        });
    }
    function schedule() {
        if (!frame) frame = requestAnimationFrame(update);
    }
    function invalidate() {
        positions = null;
        schedule();
    }
    if (window.ResizeObserver) {
        const observer = new ResizeObserver(invalidate);
        [track, header, ...articles].forEach(el => { if (el) observer.observe(el); });
    }
    window.addEventListener('resize', invalidate);
    window.addEventListener('scroll', schedule, {passive:true});
    window.addEventListener('pageshow', invalidate);
    // Flow translates the static page after the browser has aligned its fragment.
    new MutationObserver(() => {
        const target = articles[active];
        if (target?.matches(':target')) {
            target.scrollIntoView({block: 'start', behavior: 'instant'});
        }
    }).observe(document.documentElement, {attributes: true, attributeFilter: ['lang']});
    window.addEventListener('hashchange', () => {
        // History restoration can return to the focused link instead of the release.
        const target = document.getElementById(location.hash.slice(1));
        if (articles.includes(target)) {
            requestAnimationFrame(() => target.scrollIntoView({block: 'start'}));
        }
        schedule();
    });
    update();
    for (const button of log.querySelectorAll('button[data-copy]')) {
        if (!navigator.clipboard) continue;
        button.hidden = false;
        button.addEventListener('click', async () => {
            const code = button.previousElementSibling;
            try {
                await navigator.clipboard.writeText(code.textContent);
                button.nextElementSibling.textContent = button.dataset.copy;
            } catch {
                getSelection().selectAllChildren(code);
                button.nextElementSibling.textContent = button.dataset.manual;
            }
        });
    }
})();
