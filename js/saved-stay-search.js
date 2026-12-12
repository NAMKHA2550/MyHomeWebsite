(() => {
    const search = document.querySelector('[data-saved-stay-search]');
    if (!search) return;
    const input = search.querySelector('input[type="search"]');
    const grid = document.getElementById(search.dataset.savedStaySearch);
    const location = search.elements.namedItem('location');
    const type = search.elements.namedItem('type');
    const status = document.getElementById('savedStaySearchStatus');
    const normalize = value => value.toLowerCase().normalize('NFD').replace(/\p{M}/gu, '');
    const stays = Array.from(grid.querySelectorAll('[data-saved-stay]'), card => ({
        card,
        text: normalize(card.dataset.savedStay),
        checkbox: card.querySelector('input[type="checkbox"]')
    }));

    function filter() {
        const terms = normalize(input.value).trim().split(/\s+/u).filter(Boolean);
        let hasMatch = false;
        for (const {card, text, checkbox} of stays) {
            const matches = (!location.value || card.dataset.stayLocation === location.value)
                && (!type.value || card.dataset.stayType === type.value)
                && terms.every(term => text.includes(term));
            hasMatch ||= matches;
            card.hidden = !matches && !checkbox?.checked;
        }
        status.hidden = hasMatch;
    }

    search.hidden = false;
    input.addEventListener('input', filter);
    grid.addEventListener('change', filter);
    search.addEventListener('change', filter);
    search.addEventListener('submit', event => {
        event.preventDefault();
        filter();
    });
    window.addEventListener('pageshow', filter);
    filter();
})();
