document.querySelectorAll('input[data-name-suggestions], #accommodation-name').forEach(input => {
    const list = document.getElementById(input.dataset.nameSuggestions || 'accommodation-suggestions');
    const index = document.getElementById(input.dataset.nameIndex || 'accommodation-name-index');
    const toggle = input.parentElement.querySelector('.mh-name-search-toggle');
    const endpoint = input.dataset.nameEndpoint;
    const clear = input.parentElement.querySelector('[data-name-clear]');
    if (!list || (!index && !endpoint) || !toggle || !input.form) return;

    const locationFilter = document.getElementById(input.dataset.nameLocationFilter || '');
    const typeFilter = document.getElementById(input.dataset.nameTypeFilter || '');
    const toggleLabel = toggle.getAttribute('aria-label') || 'Show accommodation suggestions';
    const normalize = value => value.trim().toLowerCase().normalize('NFD').replace(/\p{M}/gu, '');
    const stays = (index ? JSON.parse(index.textContent) : []).map(stay => ({
        ...stay,
        searchName: normalize(stay.name)
    }));
    let choices = [];
    let active = -1;
    let pending;
    let timer;

    input.setAttribute('role', 'combobox');
    input.setAttribute('aria-autocomplete', 'list');
    input.setAttribute('aria-controls', list.id);
    toggle.hidden = false;
    toggle.setAttribute('aria-label', toggleLabel);
    toggle.setAttribute('aria-controls', list.id);
    toggle.title = toggleLabel;

    function setOpen(open) {
        list.hidden = !open;
        input.setAttribute('aria-expanded', String(open));
        toggle.setAttribute('aria-expanded', String(open));
    }

    function close() {
        clearTimeout(timer);
        pending?.abort();
        active = -1;
        if (clear) clear.hidden = !input.value;
        setOpen(false);
        input.removeAttribute('aria-activedescendant');
    }

    function suggest(openOnEmpty = false) {
        close();
        const value = input.value.trim();
        if (!value && !openOnEmpty) return;
        if (endpoint) {
            render([]);
            const request = new AbortController();
            pending = request;
            const url = new URL(endpoint, document.baseURI);
            url.search = new URLSearchParams(new FormData(input.form));
            url.searchParams.set('suggest', '1');
            timer = setTimeout(async () => {
                try {
                    const response = await fetch(url, {signal: request.signal, headers: {'Accept': 'application/json'}});
                    if (!response.ok || response.redirected) return;
                    const names = await response.json();
                    if (!request.signal.aborted && Array.isArray(names)) {
                        const searchWasActive = active !== -1;
                        render(names);
                        if (searchWasActive) selectOption(0);
                    }
                } catch {
                    // Keep the typed search available if suggestions cannot be loaded.
                }
            }, 150);
            return;
        }
        const query = normalize(value);

        const prefix = [];
        const partial = [];
        for (const stay of stays) {
            if ((locationFilter?.value && stay.district !== locationFilter.value)
                || (typeFilter?.value && stay.type !== typeFilter.value)) continue;
            if (stay.searchName.startsWith(query)) {
                prefix.push(stay);
            } else if (stay.searchName.includes(query)) {
                partial.push(stay);
            }
        }
        render(prefix.concat(partial).slice(0, 8));
    }

    function render(matches) {
        choices = matches.map(stay => ({
            label: stay.name,
            value: stay.name,
            details: stay.details || [stay.district, stay.type].filter(Boolean).join(' · ')
        }));

        const value = input.value.trim();
        choices.push({
            label: value ? 'Search for “' + value + '”' : (input.dataset.nameShowAll || 'Show all stays'),
            value,
            search: true
        });
        const options = choices.map((choice, i) => {
            const item = document.createElement('li');
            item.id = list.id + '-' + i;
            item.setAttribute('role', 'option');
            item.setAttribute('aria-selected', 'false');
            item.dataset.index = i;

            const name = document.createElement('strong');
            name.textContent = choice.label;
            item.append(name);
            if (choice.details) {
                const details = document.createElement('small');
                details.textContent = choice.details;
                item.append(details);
            }
            return item;
        });

        list.replaceChildren(...options);
        list.scrollTop = 0;
        setOpen(true);
    }

    function selectOption(i) {
        list.children[active]?.setAttribute('aria-selected', 'false');
        active = i;
        const option = list.children[active];
        option.setAttribute('aria-selected', 'true');
        input.setAttribute('aria-activedescendant', option.id);
        option.scrollIntoView({block: 'nearest'});
    }

    function choose(i) {
        input.value = choices[i].value;
        close();
        if (choices[i].search || input.dataset.nameSubmitOnSelect !== 'false') input.form.requestSubmit();
    }

    close();
    input.form.addEventListener('submit', close);
    clear?.addEventListener('click', () => {
        input.value = '';
        input.focus();
        suggest(true);
    });
    clear?.addEventListener('mousedown', event => event.preventDefault());
    if (endpoint) {
        input.form.addEventListener('change', event => {
            if (event.target !== input) close();
        });
    }
    input.addEventListener('focus', () => suggest());
    input.addEventListener('input', event => {
        if (!event.isComposing) suggest();
    });
    input.addEventListener('compositionend', () => suggest());
    input.addEventListener('blur', close);

    input.addEventListener('keydown', event => {
        if (event.isComposing) return;
        if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
            if (list.hidden) suggest(true);
            event.preventDefault();
            const step = event.key === 'ArrowDown' ? 1 : -1;
            const start = active === -1 && step === -1 ? 0 : active;
            selectOption((start + step + choices.length) % choices.length);
        } else if (event.key === 'Enter' && active >= 0) {
            event.preventDefault();
            choose(active);
        } else if (event.key === 'Escape' && !list.hidden) {
            event.preventDefault();
            close();
        }
    });

    toggle.addEventListener('mousedown', event => event.preventDefault());
    toggle.addEventListener('click', () => {
        if (list.hidden) {
            input.focus();
            suggest(true);
        } else {
            close();
        }
    });

    list.addEventListener('mousedown', event => event.preventDefault());
    list.addEventListener('click', event => {
        const option = event.target.closest('[role="option"]');
        if (option) choose(Number(option.dataset.index));
    });
});
