(() => {
    const tools = document.querySelector('.article-tools');
    const article = document.getElementById('article-text');
    if (!tools || !article) return;

    const menu = tools.querySelector('select');
    const copy = tools.querySelector('button');
    const share = tools.querySelector('details');
    const headings = [...article.querySelectorAll('h2, h3')].filter(h => h.innerText.trim() && !h.closest('.dw-embed'));
    if (headings.length) {
        headings.forEach((h, i) => menu.add(new Option((h.tagName === 'H3' ? '↳ ' : '') + h.innerText.trim(), String(i))));
        menu.hidden = false;
        menu.addEventListener('change', () => {
            const target = headings[menu.value];
            if (!target) return;
            target.tabIndex = -1;
            target.focus({preventScroll: true});
            target.scrollIntoView({block: 'start'});
        });
        let queued = false;
        const track = () => {
            if (queued) return;
            queued = true;
            requestAnimationFrame(() => {
                queued = false;
                if (menu === document.activeElement) return;
                const line = tools.getBoundingClientRect().bottom + 32;
                menu.selectedIndex = headings.findLastIndex(h => h.getBoundingClientRect().top <= line) + 1;
            });
        };
        window.addEventListener('scroll', track, {passive: true});
        window.addEventListener('resize', track);
        menu.addEventListener('blur', track);
        menu.addEventListener('change', () => menu.blur());
        track();
    }
    document.addEventListener('click', e => {
        if (!share.contains(e.target)) share.open = false;
    });
    tools.addEventListener('keydown', e => {
        if (e.key === 'Escape') share.open = false;
    });
    if (!navigator.clipboard?.writeText) return;
    copy.hidden = false;
    const label = copy.textContent;
    copy.addEventListener('click', async () => {
        const status = tools.querySelector('[role=status]');
        try {
            await navigator.clipboard.writeText(article.innerText.trim());
            status.textContent = copy.textContent = copy.dataset.ok;
        } catch {
            window.getSelection().selectAllChildren(article);
            status.textContent = copy.dataset.error;
        }
        setTimeout(() => { copy.textContent = label; status.textContent = ''; }, 1800);
    });
})();
