'use strict';
const primaryNav = document.querySelector('.primary-nav');
if (primaryNav) {
    const updateNavigation = () => {
        let section = primaryNav.dataset.section;
        if (section === 'home') {
            if (location.hash === '#leghe') section = 'leagues';
            else if (location.hash === '#squadre' || location.hash === '#accesso') section = 'teams';
        }
        primaryNav.querySelectorAll('a[data-section]').forEach(link => {
            if (link.dataset.section === section) link.setAttribute('aria-current', 'location');
            else link.removeAttribute('aria-current');
        });
    };
    updateNavigation();
    window.addEventListener('hashchange', updateNavigation);
}
