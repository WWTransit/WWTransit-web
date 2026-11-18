document.querySelectorAll('[data-stop-search]').forEach((search) => {
    const input = search.querySelector('[role="combobox"]');
    const results = search.querySelector('[role="listbox"]');
    const status = search.querySelector('[role="status"]');
    let timer;
    let controller;
    let requestNumber = 0;
    let activeIndex = -1;
    let boardRequestNumber;

    function hideResults() {
        results.hidden = true;
        input.setAttribute('aria-expanded', 'false');
        input.removeAttribute('aria-activedescendant');
        results.querySelectorAll('[role="option"]').forEach((option) => {
            option.setAttribute('aria-selected', 'false');
        });
        activeIndex = -1;
    }

    function cancelSearch() {
        clearTimeout(timer);
        controller?.abort();
        requestNumber += 1;
        input.removeAttribute('aria-busy');
    }

    function activateResult(index) {
        const options = [...results.querySelectorAll('[role="option"]')];

        if (!options.length) {
            return;
        }

        activeIndex = (index + options.length) % options.length;
        options.forEach((option, optionIndex) => {
            option.setAttribute('aria-selected', String(optionIndex === activeIndex));
        });
        results.hidden = false;
        input.setAttribute('aria-expanded', 'true');
        input.setAttribute('aria-activedescendant', options[activeIndex].id);
        options[activeIndex].scrollIntoView({ block: 'nearest' });
    }

    function showResults(stops) {
        const fragment = document.createDocumentFragment();

        stops.forEach((stop, index) => {
            const url = new URL(stop.url, window.location.origin);

            if (url.origin !== window.location.origin) {
                throw new Error('Unexpected search result URL');
            }

            const item = document.createElement('li');
            item.setAttribute('role', 'presentation');
            const option = document.createElement('a');
            option.id = `stop-search-option-${index}`;
            option.href = url.href;
            option.dataset.departureLink = '';
            option.dataset.stopSelection = stop.selection;
            option.tabIndex = -1;
            option.setAttribute('role', 'option');
            option.setAttribute('aria-selected', 'false');
            const name = document.createElement('span');
            name.textContent = stop.name;
            const country = document.createElement('small');
            country.textContent = stop.country || 'Halte / station';
            option.append(name, country);
            item.append(option);
            fragment.append(item);
        });

        results.replaceChildren(fragment);
        activeIndex = -1;
        input.removeAttribute('aria-activedescendant');
        const visible = stops.length > 0 && document.activeElement === input;
        results.hidden = !visible;
        input.setAttribute('aria-expanded', String(visible));
        status.textContent = stops.length
            ? `${stops.length} suggesties. Gebruik de pijltjestoetsen en Enter, of klik op een halte.`
            : 'Geen haltes gevonden. Probeer een andere naam.';
    }

    async function findStops(query, number) {
        controller = new AbortController();
        input.setAttribute('aria-busy', 'true');
        status.textContent = 'Haltes en stations zoeken…';
        const url = new URL(search.dataset.searchUrl, window.location.origin);
        url.searchParams.set('text', query);

        try {
            const response = await fetch(url, {
                headers: { Accept: 'application/json' },
                signal: controller.signal,
            });

            if (!response.ok) {
                throw new Error('Stop search failed');
            }

            const payload = await response.json();

            if (number !== requestNumber) {
                return;
            }

            if (!Array.isArray(payload.data)) {
                throw new Error('Unexpected search response');
            }

            showResults(payload.data);
        } catch (error) {
            if (error.name !== 'AbortError' && number === requestNumber) {
                hideResults();
                status.textContent = 'Zoeken is tijdelijk niet beschikbaar. Probeer het opnieuw.';
            }
        } finally {
            if (number === requestNumber) {
                input.removeAttribute('aria-busy');
            }
        }
    }

    input.addEventListener('input', (event) => {
        cancelSearch();
        hideResults();
        results.replaceChildren();
        const query = input.value.trim();

        if (event.isComposing) {
            return;
        }

        if ([...query].length < 3) {
            status.textContent = 'Typ minimaal 3 tekens om een halte of station te zoeken.';
            return;
        }

        const number = requestNumber;
        status.textContent = 'Suggesties worden opgehaald zodra je even stopt met typen…';
        timer = setTimeout(() => findStops(query, number), 300);
    });

    input.addEventListener('keydown', (event) => {
        if (event.isComposing) {
            return;
        }

        if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
            event.preventDefault();
            const lastIndex = results.querySelectorAll('[role="option"]').length - 1;
            const nextIndex = event.key === 'ArrowDown' ? activeIndex + 1 : activeIndex < 0 ? lastIndex : activeIndex - 1;
            activateResult(nextIndex);
        } else if (event.key === 'Enter' && !results.hidden && activeIndex >= 0) {
            event.preventDefault();
            results.querySelectorAll('[role="option"]')[activeIndex].click();
        } else if (event.key === 'Escape') {
            cancelSearch();
            hideResults();
            status.textContent = 'Suggesties gesloten. Typ verder om opnieuw te zoeken.';
        }
    });

    results.addEventListener('pointerdown', (event) => {
        if (event.target.closest('a')) {
            event.preventDefault();
        }
    });

    results.addEventListener('click', (event) => {
        const option = event.target.closest('[role="option"]');

        if (option && !event.ctrlKey && !event.metaKey && !event.shiftKey && !event.altKey) {
            cancelSearch();
            hideResults();
            input.value = option.querySelector('span').textContent;
            status.textContent = 'Halte gekozen. Het vertrekbord wordt geladen.';
        }
    });

    search.addEventListener('focusout', (event) => {
        if (!search.contains(event.relatedTarget)) {
            cancelSearch();
            hideResults();
            status.textContent = 'Typ minimaal 3 tekens. Kies daarna een halte of station uit de suggesties.';
        }
    });

    search.addEventListener('submit', (event) => {
        event.preventDefault();
        status.textContent = 'Kies eerst een halte of station uit de suggesties.';
    });

    document.addEventListener('departure-board-loading', () => {
        cancelSearch();
        hideResults();
        boardRequestNumber = requestNumber;
        status.textContent = 'Het vertrekbord wordt geladen…';
    });

    document.addEventListener('departure-board-loaded', (event) => {
        if (requestNumber === boardRequestNumber) {
            input.value = event.detail.stopName;
            status.textContent = 'Typ minimaal 3 tekens om een andere halte of station te zoeken.';
        }
    });

    document.addEventListener('departure-board-failed', () => {
        if (requestNumber === boardRequestNumber) {
            status.textContent = 'Zoek een andere halte of probeer het vertrekbord opnieuw te laden.';
        }
    });
});
