(() => {
    const grid = document.getElementById('propertyGrid');
    const toggle = document.getElementById('arrangeToggle');
    if (!grid || !toggle) return;

    const key = 'myhome-order-' + grid.dataset.owner;
    const icon = toggle.innerHTML;
    const activeCards = () => [...grid.querySelectorAll('.ac-card:not([data-deleted="1"])')];
    const firstDeletedCard = grid.querySelector('.ac-card[data-deleted="1"]');
    const isActive = card => card?.matches('.ac-card:not([data-deleted="1"])');
    let editing = false;
    let dragged = null;

    function save() {
        try {
            localStorage.setItem(key, JSON.stringify(activeCards().map(card => card.dataset.id)));
        } catch (error) {
            // Rearranging still works when browser storage is unavailable.
        }
    }

    try {
        const saved = JSON.parse(localStorage.getItem(key) || '[]');
        const byId = new Map(activeCards().map(card => [card.dataset.id, card]));
        if (Array.isArray(saved)) {
            saved.forEach(id => {
                const card = byId.get(String(id));
                if (card) grid.insertBefore(card, firstDeletedCard);
            });
        }
    } catch (error) {
        // Keep the server order if the saved order cannot be loaded.
    }

    toggle.addEventListener('click', () => {
        editing = !editing;
        const label = editing ? 'Finish rearranging' : 'Rearrange accommodations';
        grid.classList.toggle('arranging', editing);
        toggle.classList.toggle('is-done', editing);
        toggle.setAttribute('aria-pressed', String(editing));
        toggle.setAttribute('aria-label', label);
        toggle.title = label;
        toggle.innerHTML = editing ? 'Done' : icon;
        document.getElementById('arrangeHelp').hidden = !editing;
        activeCards().forEach(card => {
            card.draggable = editing;
            if (editing) {
                card.tabIndex = 0;
            } else {
                card.removeAttribute('tabindex');
            }
        });
    });

    grid.addEventListener('keydown', event => {
        const card = event.target;
        if (!editing || !isActive(card) || !['ArrowLeft', 'ArrowRight'].includes(event.key)) return;

        const visible = activeCards().filter(item => !item.hidden);
        const position = visible.indexOf(card);
        const moveEarlier = event.key === 'ArrowLeft';
        const adjacent = visible[position + (moveEarlier ? -1 : 1)];
        if (!adjacent) return;

        event.preventDefault();
        grid.insertBefore(card, moveEarlier ? adjacent : adjacent.nextSibling);
        card.focus();
        save();
    });

    grid.addEventListener('dragstart', event => {
        const card = event.target.closest('.ac-card');
        if (!editing || !isActive(card) || event.target.closest('a, button, input')) {
            event.preventDefault();
            return;
        }
        dragged = card;
        event.dataTransfer.setData('text/plain', card.dataset.id);
    });

    grid.addEventListener('dragover', event => {
        if (!dragged) return;
        event.preventDefault();
        const target = event.target.closest('.ac-card');
        if (!isActive(target) || target === dragged) return;
        const bounds = target.getBoundingClientRect();
        grid.insertBefore(dragged, event.clientX > bounds.left + bounds.width / 2 ? target.nextSibling : target);
    });

    grid.addEventListener('drop', event => {
        if (dragged) event.preventDefault();
    });

    grid.addEventListener('dragend', () => {
        if (dragged) save();
        dragged = null;
    });
})();
