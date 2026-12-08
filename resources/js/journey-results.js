document.querySelectorAll('[data-journey-results]').forEach((results) => {
    const choices = [...results.querySelectorAll('[data-journey-choice]')];
    const details = [...results.querySelectorAll('[data-journey-detail]')];
    const mobile = window.matchMedia('(max-width: 991.98px)');
    let selected = 0;
    let listScroll = 0;

    function selectJourney(index) {
        selected = index;

        choices.forEach((choice, position) => {
            if (position === index) {
                choice.setAttribute('aria-current', 'true');
            } else {
                choice.removeAttribute('aria-current');
            }
        });

        details.forEach((detail, position) => {
            detail.hidden = position !== index;
        });
    }

    choices.forEach((choice, index) => {
        choice.addEventListener('click', (event) => {
            event.preventDefault();
            listScroll = window.scrollY;
            selectJourney(index);

            if (mobile.matches) {
                results.dataset.showDetail = '';
                details[index].querySelector('h2').focus();
            }
        });
    });

    results.querySelector('[data-journey-back]').addEventListener('click', () => {
        delete results.dataset.showDetail;
        choices[selected].focus({ preventScroll: true });
        window.scrollTo({ top: listScroll, behavior: 'instant' });
    });

    selectJourney(0);
    results.dataset.ready = '';
});
