(() => {
    const tools = document.querySelector('.article-tools');
    const article = document.getElementById('article-text');
    const toc = tools?.querySelector('.reading-toc');
    if (!toc || !article) return;

    const current = toc.querySelector('.toc-current');
    const list = toc.querySelector('ol');
    const headings = [...article.querySelectorAll('h2, h3')].filter(h => h.innerText.trim() && !h.closest('.dw-embed'));
    const links = headings.map((heading, index) => {
        if (!heading.id || document.getElementById(heading.id) !== heading) {
            let id = 'section-' + (index + 1);
            while (document.getElementById(id)) id += '-';
            heading.id = id;
        }
        const item = document.createElement('li');
        if (heading.tagName === 'H3') item.className = 'sub';
        const link = document.createElement('a');
        link.href = '#' + encodeURIComponent(heading.id);
        link.textContent = heading.innerText.trim();
        link.addEventListener('click', event => {
            if (event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
            toc.open = false;
            destination = index;
            anchorScroll = null;
            activate(index);
            heading.tabIndex = -1;
            heading.focus({preventScroll: true});
            requestAnimationFrame(alignDestination);
        });
        item.append(link);
        list.append(item);
        return link;
    });

    const header = document.querySelector('.dw-navbar');
    const tabs = header?.querySelector('.dw-nav-tabs');
    function layout() {
        const top = (header?.offsetHeight ?? 60) + 10;
        tools.style.setProperty('--sticky', top + 'px');
        article.style.setProperty('--heading-offset', top + tools.offsetHeight + 12 + 'px');
        track();
    }
    let active = -1;
    let destination = -1;
    let anchorScroll = null;
    function alignDestination() {
        if (destination < 0) return;
        const offset = parseFloat(article.style.getPropertyValue('--heading-offset'));
        const delta = headings[destination].getBoundingClientRect().top - offset;
        window.scrollBy({top: delta, behavior: 'instant'});
        anchorScroll = window.scrollY;
    }
    let queued = false;
    function update() {
        queued = false;
        const bottom = tools.getBoundingClientRect().bottom;
        const limit = tabs && getComputedStyle(tabs).position === 'fixed' ? tabs.getBoundingClientRect().top : innerHeight;
        if (tools.querySelector('[open]')) {
            tools.style.setProperty('--room', Math.max(80, limit - bottom - 16) + 'px');
        }
        if (!links.length) return;
        const line = bottom + 32;
        const tops = headings.map(h => h.getBoundingClientRect().top);
        const rect = article.getBoundingClientRect();
        const end = rect.bottom <= limit + 1;
        const distance = rect.height - (limit - bottom);
        const progress = end ? 1 : Math.max(0, bottom - rect.top) / Math.max(1, distance);
        tools.style.setProperty('--progress', progress * 100 + '%');
        const index = destination >= 0 ? destination : end ? links.length - 1 : tops.findLastIndex(top => top <= line);
        activate(index);
        if (index >= 0 && index + 1 < links.length) {
            const fraction = (line - tops[index]) / Math.max(1, tops[index + 1] - tops[index]);
            links[index].parentElement.style.setProperty('--read', Math.min(100, Math.max(0, fraction * 100)) + '%');
        }
    }
    function activate(index) {
        if (index === active) return;
        active = index;
        current.textContent = links[index]?.textContent || '';
        links.forEach((link, i) => {
            link.parentElement.classList.toggle('read', i <= index);
            if (i === index) link.setAttribute('aria-current', 'location');
            else link.removeAttribute('aria-current');
            link.parentElement.style.setProperty('--read', i < index ? '100%' : '0%');
        });
    }
    function track() {
        if (!queued) requestAnimationFrame(update);
        queued = true;
    }
    if (links.length) {
        toc.hidden = false;
        // Media above a clicked heading can resize after native fragment navigation.
        new ResizeObserver(() => {
            alignDestination();
            track();
        }).observe(article);
        window.addEventListener('scroll', () => {
            if (anchorScroll !== null && window.scrollY !== anchorScroll) destination = -1;
            track();
        }, {passive: true});
    }
    const sizes = new ResizeObserver(layout);
    sizes.observe(tools);
    if (header) sizes.observe(header);
    window.addEventListener('resize', layout);
    layout();
    const menus = [...tools.querySelectorAll('details')];
    for (const menu of menus) {
        menu.addEventListener('toggle', () => {
            if (!menu.open) return;
            for (const other of menus) if (other !== menu) other.open = false;
            if (tools.getBoundingClientRect().bottom > innerHeight * .55) tools.scrollIntoView({block: 'start', behavior: 'instant'});
            update();
            if (menu === toc) {
                const pane = list.parentElement;
                pane.scrollTop = active < 0 ? 0 : links[active].parentElement.offsetTop - pane.clientHeight / 3;
            }
        });
        menu.addEventListener('keydown', event => {
            if (event.key === 'Escape' && menu.open) {
                menu.open = false;
                menu.querySelector('summary').focus();
            }
        });
    }
    document.addEventListener('click', event => {
        for (const menu of menus) if (!menu.contains(event.target)) menu.open = false;
    });
    if (!navigator.clipboard?.writeText) return;
    const status = tools.querySelector('[role=status]');
    for (const button of tools.querySelectorAll('button')) {
        button.hidden = false;
        const label = button.textContent;
        let timer;
        button.addEventListener('click', async () => {
            try {
                await navigator.clipboard.writeText(button.dataset.url || article.innerText.trim());
                status.textContent = button.textContent = button.dataset.ok;
            } catch {
                if (button.dataset.url) window.prompt(label, button.dataset.url);
                else {
                    window.getSelection().selectAllChildren(article);
                    status.textContent = button.dataset.error;
                }
            }
            clearTimeout(timer);
            timer = setTimeout(() => { button.textContent = label; status.textContent = ''; }, 1800);
        });
    }
})();
