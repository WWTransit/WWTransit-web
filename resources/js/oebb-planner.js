document.querySelectorAll('[data-oebb-planner], [data-transitous-planner]').forEach((form) => {
    form.querySelectorAll('[data-planner-station]').forEach((field) => {
        const input = field.querySelector('[role="combobox"]');
        const stationId = field.querySelector('input[type="hidden"]');
        const results = field.querySelector('[role="listbox"]');
        const status = field.querySelector('[role="status"]');
        let timer;
        let controller;
        let requestNumber = 0;
        let activeIndex = -1;

        function closeResults() {
            results.hidden = true;
            input.setAttribute('aria-expanded', 'false');
            input.removeAttribute('aria-activedescendant');
            activeIndex = -1;
        }

        function cancelSearch() {
            clearTimeout(timer);
            controller?.abort();
            requestNumber += 1;
            input.removeAttribute('aria-busy');
        }

        async function findStations(query, number) {
            controller = new AbortController();
            input.setAttribute('aria-busy', 'true');
            const url = new URL(form.dataset.locationUrl, window.location.origin);
            url.searchParams.set('text', query);

            try {
                const response = await fetch(url, {
                    headers: { Accept: 'application/json' }, signal: controller.signal,
                });

                if (!response.ok) {
                    throw new Error('Station search failed');
                }

                const payload = await response.json();

                if (number !== requestNumber) {
                    return;
                }

                if (!Array.isArray(payload.data)) {
                    throw new Error('Invalid station results');
                }

                const fragment = document.createDocumentFragment();

                payload.data.forEach((station, index) => {
                    const item = document.createElement('li');
                    item.setAttribute('role', 'presentation');
                    const option = document.createElement('button');
                    option.type = 'button';
                    option.id = `${input.id}-option-${index}`;
                    option.setAttribute('role', 'option');
                    option.setAttribute('aria-selected', 'false');
                    option.tabIndex = -1;
                    const name = document.createElement('span');
                    name.textContent = station.name;
                    const country = document.createElement('small');
                    country.textContent = station.country || 'Halte / station';
                    option.append(name, country);
                    option.addEventListener('click', async () => {
                        cancelSearch();
                        closeResults();
                        stationId.value = '';
                        input.value = station.name;
                        input.setCustomValidity('');

                        if (!form.dataset.selectionUrl) {
                            stationId.value = station.id;
                            status.textContent = `${station.name} gekozen.`;
                            return;
                        }

                        input.disabled = true;
                        status.textContent = 'Halte opslaan…';

                        try {
                            const response = await fetch(form.dataset.selectionUrl, {
                                method: 'POST',
                                headers: {
                                    Accept: 'application/json',
                                    'Content-Type': 'application/json',
                                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                                },
                                body: JSON.stringify({ selection: station.selection }),
                            });

                            if (!response.ok) {
                                throw new Error('Stop selection failed');
                            }

                            stationId.value = station.id;
                            if (input.name === 'fromName') {
                                const timezone = station.tz || 'Europe/Amsterdam';
                                form.elements.namedItem('tz').value = timezone;
                                form.querySelector('[data-planner-timezone]').textContent = timezone;
                            }
                            status.textContent = `${station.name} gekozen en opgeslagen.`;
                        } catch {
                            input.value = '';
                            status.textContent = 'Opslaan is niet gelukt. Zoek en kies de halte opnieuw.';
                        } finally {
                            input.disabled = false;
                        }
                    });
                    item.append(option);
                    fragment.append(item);
                });

                results.replaceChildren(fragment);
                activeIndex = -1;
                results.hidden = payload.data.length === 0;
                input.setAttribute('aria-expanded', String(!results.hidden));
                status.textContent = payload.data.length
                    ? 'Kies een station met de muis of met de pijltjestoetsen en Enter.'
                    : 'Geen stations gevonden. Probeer een andere naam.';
            } catch (error) {
                if (error.name !== 'AbortError' && number === requestNumber) {
                    closeResults();
                    status.textContent = 'Stations zoeken is tijdelijk niet beschikbaar. Probeer opnieuw.';
                }
            } finally {
                if (number === requestNumber) {
                    input.removeAttribute('aria-busy');
                }
            }
        }

        input.addEventListener('input', (event) => {
            cancelSearch();
            closeResults();
            stationId.value = '';
            input.setCustomValidity('');
            const query = input.value.trim();

            if (event.isComposing || [...query].length < 3) {
                status.textContent = 'Typ minimaal 3 tekens en kies een station.';
                return;
            }

            const number = requestNumber;
            status.textContent = 'Stations zoeken…';
            timer = setTimeout(() => findStations(query, number), 350);
        });

        input.addEventListener('keydown', (event) => {
            if (event.isComposing) {
                return;
            }

            const options = [...results.querySelectorAll('[role="option"]')];

            if ((event.key === 'ArrowDown' || event.key === 'ArrowUp') && !results.hidden && options.length) {
                event.preventDefault();
                activeIndex = activeIndex < 0
                    ? (event.key === 'ArrowDown' ? 0 : options.length - 1)
                    : (activeIndex + (event.key === 'ArrowDown' ? 1 : -1) + options.length) % options.length;
                options.forEach((option, index) => option.setAttribute('aria-selected', String(index === activeIndex)));
                input.setAttribute('aria-activedescendant', options[activeIndex].id);
                options[activeIndex].scrollIntoView({ block: 'nearest' });
            } else if (event.key === 'Enter' && !results.hidden && activeIndex >= 0) {
                event.preventDefault();
                options[activeIndex].click();
            } else if (event.key === 'Escape') {
                cancelSearch();
                closeResults();
            }
        });

        results.addEventListener('pointerdown', (event) => event.preventDefault());
        field.addEventListener('focusout', (event) => {
            if (!field.contains(event.relatedTarget)) {
                cancelSearch();
                closeResults();
            }
        });

        form.addEventListener('submit', (event) => {
            if (!stationId.value) {
                event.preventDefault();
                input.setCustomValidity('Kies een station uit de suggesties.');
                input.reportValidity();
            }
        });
    });
});
