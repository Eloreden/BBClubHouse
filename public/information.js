'use strict';
document.querySelectorAll('[data-filters]').forEach(filters => {
    const grid = document.querySelector(`[data-filter-grid="${filters.dataset.filters}"]`);
    if (!grid) return;
    const buttons = [...filters.querySelectorAll('[data-filter]')];
    const cards = [...grid.querySelectorAll('[data-item]')];
    const groups = [...grid.querySelectorAll('[data-filter-group]')];
    const status = filters.closest('.filter-panel').querySelector('.filter-count');
    const update = () => {
        const selected = new Set(buttons.filter(button => button.getAttribute('aria-pressed') === 'true').map(button => button.dataset.filter));
        let visible = 0;
        cards.forEach(card => {
            card.hidden = selected.size > 0 && !selected.has(card.dataset.item);
            if (!card.hidden) visible++;
        });
        groups.forEach(group => {
            group.hidden = [...group.querySelectorAll('[data-item]')].every(card => card.hidden);
        });
        status.textContent = `${visible} ${filters.dataset.countLabel} ${filters.dataset.countSuffix}`;
    };
    buttons.forEach(button => button.addEventListener('click', () => {
        button.setAttribute('aria-pressed', String(button.getAttribute('aria-pressed') !== 'true'));
        update();
    }));
    update();
});
