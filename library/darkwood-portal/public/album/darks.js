(() => {
    const packet = document.querySelector('#sealed');
    const reduced = matchMedia('(prefers-reduced-motion: reduce)');
    if (packet) {
        const wrapper = packet.querySelector('.wrapper-art');
        const form = packet.querySelector('form');
        const open = form.querySelector('button');
        wrapper.addEventListener('click', () => open.click());
        wrapper.addEventListener('dragstart', event => {
            event.dataTransfer.setData('text/plain', 'DW');
            packet.classList.add('dragging');
        });
        wrapper.addEventListener('dragend', () => packet.classList.remove('dragging'));
        form.addEventListener('dragover', event => {
            if (packet.classList.contains('dragging')) event.preventDefault();
        });
        form.addEventListener('drop', event => {
            event.preventDefault();
            if (packet.classList.contains('dragging')) open.click();
        });
        let busy = false;
        form.addEventListener('submit', event => {
            if (busy) return event.preventDefault();
            if (reduced.matches || packet.classList.contains('ready')) return;
            event.preventDefault();
            busy = true;
            packet.classList.add('breaking');
            setTimeout(() => {
                packet.classList.add('ready');
                busy = false;
                form.requestSubmit(open);
            }, 470);
        });
    }

    const reveal = document.querySelector('#reveal');
    if (!reveal) return;
    const skip = reveal.querySelector('#skip');
    const backs = [...reveal.querySelectorAll('.back')];
    const flip = back => {
        back.hidden = true;
        back.parentElement.classList.add('turned');
        const next = backs.find(button => !button.hidden);
        if (!next) {
            skip.hidden = true;
            if (packet) packet.hidden = false;
            (packet?.querySelector('button') || reveal.querySelector('a')).focus({preventScroll:true});
        } else if (document.activeElement === back) next.focus({preventScroll:true});
    };
    if (packet) packet.hidden = true;
    skip.hidden = false;
    backs.forEach(back => {
        back.hidden = false;
        back.addEventListener('click', () => flip(back), {once:true});
    });
    skip.addEventListener('click', () => backs.filter(back => !back.hidden).forEach(flip));
})();
