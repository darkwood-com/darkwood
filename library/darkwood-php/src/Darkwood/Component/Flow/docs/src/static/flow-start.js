(() => {
    const box = document.querySelector('.flow-start');
    const bar = box.querySelector('.flow-start__bar');
    const switches = bar.querySelectorAll('[aria-controls]');
    const copy = bar.querySelector('.flow-start__copy');
    const status = box.querySelector('[role=status]');
    let panel, timer;

    function feedback(index) {
        clearTimeout(timer);
        [...copy.children].forEach((label, i) => { label.hidden = i !== index; });
        status.textContent = index ? copy.children[index].textContent : '';
        if (index) timer = setTimeout(() => feedback(0), 3000);
    }

    function select(button) {
        panel = document.getElementById(button.getAttribute('aria-controls'));
        for (const item of switches) {
            item.setAttribute('aria-pressed', String(item === button));
            document.getElementById(item.getAttribute('aria-controls')).hidden = item !== button;
        }
        feedback(0);
    }

    for (const button of switches) button.addEventListener('click', () => select(button));
    copy.addEventListener('click', async () => {
        const source = panel.querySelector('[data-copy-source]');
        try {
            await navigator.clipboard.writeText(source.textContent);
            if (!source.closest('[hidden]')) feedback(1);
        } catch {
            if (source.closest('[hidden]')) return;
            window.getSelection().selectAllChildren(source);
            feedback(2);
        }
    });
    select(switches[0]);
    bar.hidden = false;
})();
