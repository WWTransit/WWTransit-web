import Collapse from 'bootstrap/js/dist/collapse';
import 'bootstrap/js/dist/dropdown';
import 'bootstrap/js/dist/modal';
import 'bootstrap/js/dist/tab';
import './stop-search';
import './vehicle-form';
import './departure-board';
import './oebb-trains';
import './oebb-planner';
import './journey-results';

if (document.querySelector('[data-journey-map]')) {
    import('./oebb-journey-map').catch(() => {
        document.querySelector('[data-map-status]').textContent = 'De kaart kan niet worden geladen. Bekijk de reisdelen hieronder.';
    });
}

if (document.querySelector('[data-trip-map]')) {
    import('./trip-map').catch(() => {
        document.querySelectorAll('[data-trip-map] [data-map-status]').forEach((status) => {
            status.textContent = 'De kaart kan niet worden geladen. De haltes en tijden blijven hieronder beschikbaar.';
        });
    });
}

document.querySelectorAll('#main-navigation a.nav-link, #main-navigation a.dropdown-item').forEach((link) => {
    link.addEventListener('click', () => {
        const navigation = document.getElementById('main-navigation');
        const toggle = document.querySelector('.navbar-toggler');

        if (navigation?.classList.contains('show') && toggle?.getClientRects().length) {
            Collapse.getOrCreateInstance(navigation).hide();
        }
    });
});
