'use strict';
const skillChips = document.querySelectorAll('.skill-chip-described');
if (skillChips.length) {
    const tooltip = document.createElement('div');
    tooltip.id = 'skill-tooltip';
    tooltip.className = 'skill-tooltip';
    tooltip.setAttribute('role', 'tooltip');
    tooltip.hidden = true;
    document.body.appendChild(tooltip);
    let activeChip = null;
    let hideTimer;
    const hide = () => {
        clearTimeout(hideTimer);
        if (activeChip) activeChip.removeAttribute('aria-describedby');
        activeChip = null;
        tooltip.hidden = true;
    };
    const scheduleHide = () => {
        clearTimeout(hideTimer);
        hideTimer = setTimeout(hide, 150);
    };
    const place = () => {
        if (!activeChip || tooltip.hidden) return;
        const chip = activeChip.getBoundingClientRect();
        const width = Math.min(420, window.innerWidth - 24);
        tooltip.style.width = `${width}px`;
        tooltip.style.left = `${Math.max(12, Math.min(chip.left, window.innerWidth - width - 12))}px`;
        const height = tooltip.getBoundingClientRect().height;
        tooltip.style.top = `${chip.bottom + height + 8 <= window.innerHeight ? chip.bottom + 8 : Math.max(12, chip.top - height - 8)}px`;
    };
    const show = (chip) => {
        clearTimeout(hideTimer);
        if (activeChip && activeChip !== chip) activeChip.removeAttribute('aria-describedby');
        activeChip = chip;
        tooltip.replaceChildren();
        const heading = document.createElement('strong');
        heading.textContent = chip.textContent;
        const description = document.createElement('p');
        description.textContent = chip.dataset.skillDescription;
        tooltip.append(heading, description);
        tooltip.hidden = false;
        chip.setAttribute('aria-describedby', tooltip.id);
        place();
    };
    skillChips.forEach(chip => {
        chip.addEventListener('mouseenter', () => show(chip));
        chip.addEventListener('mouseleave', scheduleHide);
        chip.addEventListener('focus', () => show(chip));
        chip.addEventListener('blur', scheduleHide);
    });
    tooltip.addEventListener('mouseenter', () => clearTimeout(hideTimer));
    tooltip.addEventListener('mouseleave', scheduleHide);
    window.addEventListener('scroll', place, true);
    window.addEventListener('resize', place);
    document.addEventListener('keydown', event => { if (event.key === 'Escape') hide(); });
}
