(() => {
    const form = document.querySelector('.reactivation-verify');
    const group = form?.querySelector('.reactivation-digits');
    const code = form?.elements.code;
    if (group && code) {
        const slots = [...group.querySelectorAll('input')];
        const sync = () => { code.value = slots.map(slot => slot.value).join(''); };
        const fill = (text, position) => {
            const digits = text.replace(/\D/g, '');
            const start = digits.length >= slots.length ? 0 : position;
            const values = digits.slice(0, slots.length - start);
            for (let offset = 0; offset < values.length; offset++) {
                slots[start + offset].value = values[offset];
            }
            sync();
            slots[Math.min(start + values.length, slots.length - 1)].focus();
        };

        code.required = false;
        code.type = 'hidden';
        for (const [position, slot] of slots.entries()) {
            slot.disabled = false;
            slot.addEventListener('input', () => {
                const text = slot.value;
                slot.value = '';
                if (text) fill(text, position);
                else sync();
            });
            slot.addEventListener('paste', event => {
                event.preventDefault();
                fill(event.clipboardData?.getData('text') || '', position);
            });
            slot.addEventListener('focus', () => slot.select());
            slot.addEventListener('keydown', event => {
                if (event.key === 'Backspace' && !slot.value && position > 0) {
                    const previous = slots[position - 1];
                    previous.value = '';
                    previous.focus();
                    sync();
                }
            });
        }
        form.querySelector('label')?.setAttribute('for', 'reactivation-digit-1');
        slots[0].id = 'reactivation-digit-1';
        group.hidden = false;
        form.addEventListener('submit', event => {
            sync();
            if (/^[0-9]{6}$/.test(code.value)) return;
            event.preventDefault();
            const missing = slots.find(slot => !slot.value);
            if (missing) {
                missing.setCustomValidity('Enter all six digits.');
                missing.reportValidity();
                missing.setCustomValidity('');
                missing.focus();
            }
        });
    }

    const resend = document.querySelector('.reactivation-resend');
    const timer = resend?.querySelector('.reactivation-countdown');
    const send = resend?.querySelector('button');
    if (!timer || !send || resend.dataset.limited === '1') return;
    const end = Date.now() + Number(resend.dataset.wait) * 1000;
    const tick = () => {
        const remaining = Math.max(0, Math.ceil((end - Date.now()) / 1000));
        timer.hidden = remaining === 0;
        send.disabled = remaining > 0;
        timer.querySelector('strong').textContent = [
            Math.floor(remaining / 60), remaining % 60,
        ].map(part => String(part).padStart(2, '0')).join(':');
        if (remaining) setTimeout(tick, 250);
    };
    tick();
})();
