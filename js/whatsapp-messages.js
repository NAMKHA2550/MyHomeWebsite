(() => {
    'use strict';

    const shell = () => document.querySelector('.wa-shell');
    if (!shell()) return;

    let sending = false;
    let refreshing = false;
    let sendVersion = 0;

    function updateBadge() {
        const total = Number(shell().dataset.unread || 0);
        document.querySelectorAll('.side-links a').forEach(link => {
            if (!/\bmessages\.php(?:[?#]|$)/.test(link.getAttribute('href') || '')) return;
            let badge = link.querySelector('.wa-nav-unread');
            if (!total) {
                badge?.remove();
                return;
            }
            if (!badge) {
                badge = document.createElement('span');
                badge.className = 'wa-unread wa-nav-unread';
                link.append(badge);
            }
            badge.textContent = total;
            badge.setAttribute('aria-label', total + ' unread messages');
        });
    }

    function filterChats() {
        const current = shell();
        const search = current.querySelector('#wa-chat-search');
        if (!search) return;

        const query = search.value.trim().toLocaleLowerCase();
        let matches = 0;
        current.querySelectorAll('.wa-chat-row').forEach(row => {
            const details = row.querySelectorAll('.wa-chat-info strong, .wa-property-name');
            const label = Array.from(details, item => item.textContent).join(' ').toLocaleLowerCase();
            row.hidden = !label.includes(query);
            if (!row.hidden) matches++;
        });
        const feedback = current.querySelector('.wa-search-empty');
        feedback.hidden = !query || matches > 0;
    }

    function scrollToLatest() {
        const history = shell().querySelector('.wa-history');
        if (history && history.dataset.older !== '1') history.scrollTop = history.scrollHeight;
    }

    document.addEventListener('input', event => {
        const input = event.target;
        if (input.matches('.wa-composer textarea')) {
            input.style.height = 'auto';
            input.style.height = Math.min(130, Math.max(43, input.scrollHeight)) + 'px';
        }
        if (input.id === 'wa-chat-search') filterChats();
    });

    document.addEventListener('keydown', event => {
        const input = event.target;
        if (input.matches('.wa-composer textarea') && event.key === 'Enter' && !event.shiftKey && !event.isComposing) {
            event.preventDefault();
            if (input.value.trim()) input.form.requestSubmit();
        }
    });

    document.addEventListener('submit', async event => {
        const form = event.target;
        if (!form.matches('.wa-composer')) return;
        event.preventDefault();
        if (sending || !form.querySelector('textarea').value.trim()) return;

        sending = true;
        sendVersion++;
        const send = form.querySelector('.wa-send');
        const status = shell().querySelector('.wa-send-status');
        send.disabled = true;
        status.textContent = '';
        try {
            const response = await fetch(form.action, {
                method: 'POST',
                body: new FormData(form),
                credentials: 'same-origin',
                headers: { 'X-Requested-With': 'XMLHttpRequest' }
            });
            if (!response.ok) throw new Error();
            const page = new DOMParser().parseFromString(await response.text(), 'text/html');
            const fresh = page.querySelector('.wa-shell');
            if (!fresh) throw new Error();
            const error = fresh.querySelector('.wa-error');
            if (error) {
                status.textContent = error.textContent;
                return;
            }

            const filter = shell().querySelector('#wa-chat-search')?.value;
            shell().replaceWith(document.importNode(fresh, true));
            const search = shell().querySelector('#wa-chat-search');
            if (search && filter) {
                search.value = filter;
                filterChats();
            }
            window.history.replaceState(null, '', response.url);
            scrollToLatest();
            updateBadge();
            shell().querySelector('.wa-composer textarea')?.focus();
        } catch {
            status.textContent = 'Message could not be confirmed. Refresh the chat before sending again.';
        } finally {
            sending = false;
            send.disabled = false;
        }
    });

    async function refresh() {
        if (sending || refreshing || document.hidden || !document.hasFocus()) return;
        refreshing = true;
        const version = sendVersion;
        try {
            const url = new URL(location.href);
            url.hash = '';
            url.searchParams.set('chat_refresh', '1');
            const response = await fetch(url, {
                credentials: 'same-origin',
                headers: { 'X-Requested-With': 'XMLHttpRequest' }
            });
            if (!response.ok) return;
            const page = new DOMParser().parseFromString(await response.text(), 'text/html');
            const fresh = page.querySelector('.wa-shell');
            if (!fresh || version !== sendVersion) return;

            const current = shell();
            current.dataset.unread = fresh.dataset.unread;
            const list = current.querySelector('.wa-chat-list');
            const newList = fresh.querySelector('.wa-chat-list');
            if (list && newList && !list.contains(document.activeElement)) {
                const scroll = list.scrollTop;
                const replacement = document.importNode(newList, true);
                list.replaceWith(replacement);
                filterChats();
                replacement.scrollTop = scroll;
                const title = current.querySelector('.wa-list-title');
                const newTitle = fresh.querySelector('.wa-list-title');
                if (title && newTitle) title.replaceWith(document.importNode(newTitle, true));
            }

            const history = current.querySelector('.wa-history');
            const newHistory = fresh.querySelector('.wa-history');
            if (history && newHistory && history.innerHTML !== newHistory.innerHTML) {
                const nearBottom = history.scrollHeight - history.scrollTop - history.clientHeight < 70;
                const scroll = history.scrollTop;
                history.innerHTML = newHistory.innerHTML;
                history.scrollTop = nearBottom ? history.scrollHeight : scroll;
            }
            updateBadge();
        } catch {
            // Leave the current conversation and draft visible until the next refresh.
        } finally {
            refreshing = false;
        }
    }

    scrollToLatest();
    updateBadge();
    setInterval(refresh, 6000);
    document.addEventListener('visibilitychange', () => {
        if (!document.hidden) refresh();
    });
})();
