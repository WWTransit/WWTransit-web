const initialBoard = document.getElementById('departure-board');

if (initialBoard) {
    const status = document.getElementById('departure-board-status');
    const boardPath = new URL(initialBoard.dataset.boardUrl).pathname;
    let controller;
    let requestNumber = 0;

    async function updateIdentifier(selection) {
        try {
            const response = await fetch(initialBoard.dataset.identifierUpdateUrl, {
                method: 'PATCH',
                headers: {
                    Accept: 'application/json',
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                },
                body: JSON.stringify({ selection }),
                keepalive: true,
            });

            if (!response.ok) {
                throw new Error('Stop identifier update failed');
            }
        } catch {
            console.warn('Haltegegevens konden niet worden bijgewerkt. Bij een volgende haltekeuze proberen we het opnieuw.');
        }
    }

    async function loadBoard(url, updateHistory = true, selection = null) {
        document.dispatchEvent(new CustomEvent('departure-board-loading'));
        controller?.abort();
        controller = new AbortController();
        const number = ++requestNumber;
        const currentBoard = document.getElementById('departure-board');
        currentBoard.setAttribute('aria-busy', 'true');
        currentBoard.classList.add('is-loading');
        status.textContent = 'Vertrektijden ophalen…';
        let selectionStored = selection === null;

        try {
            if (selection !== null) {
                status.textContent = 'Halte opslaan…';
                const selectionResponse = await fetch(initialBoard.dataset.selectionUrl, {
                    method: 'POST',
                    headers: {
                        Accept: 'application/json',
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                    },
                    body: JSON.stringify({ selection }),
                    signal: controller.signal,
                });

                if (!selectionResponse.ok) {
                    throw new Error('Stop selection failed');
                }

                selectionStored = true;

                if (number !== requestNumber) {
                    return;
                }

                status.textContent = 'Vertrektijden ophalen…';
            }

            const response = await fetch(url, {
                headers: { Accept: 'text/html', 'X-Departure-Board': '1' },
                signal: controller.signal,
            });

            if (!response.ok && response.status !== 503) {
                throw new Error('Departure request failed');
            }

            const html = await response.text();

            if (number !== requestNumber) {
                return;
            }

            const documentFragment = new DOMParser().parseFromString(html, 'text/html');
            const nextBoard = documentFragment.getElementById('departure-board');

            if (!nextBoard) {
                throw new Error('Missing departure board fragment');
            }

            const nextUrl = new URL(nextBoard.dataset.boardUrl, window.location.origin);

            if (nextUrl.origin !== window.location.origin || nextUrl.pathname !== boardPath) {
                throw new Error('Unexpected departure board URL');
            }

            if (updateHistory && nextUrl.href !== window.location.href) {
                const method = nextBoard.dataset.boardUrl === currentBoard.dataset.boardUrl ? 'replaceState' : 'pushState';
                window.history[method](null, '', nextUrl);
            }

            currentBoard.replaceWith(nextBoard);
            document.title = `Vertrektijden ${nextBoard.dataset.stopName} — WWTransit`;
            document.querySelector('meta[name="description"]').content = `Een uur aan OV-vertrekken bij ${nextBoard.dataset.stopName}, met reisinformatie van Transitous.`;
            document.dispatchEvent(new CustomEvent('departure-board-loaded', { detail: { stopName: nextBoard.dataset.stopName } }));
            status.textContent = nextBoard.dataset.boardError === 'true'
                ? 'De vertrektijden zijn tijdelijk niet beschikbaar. Je kunt opnieuw proberen of een andere halte zoeken.'
                : `Vertrektijden voor ${nextBoard.dataset.stopName} bijgewerkt.`;

            if (selection !== null) {
                requestAnimationFrame(() => {
                    requestAnimationFrame(() => updateIdentifier(selection));
                });
            }
        } catch (error) {
            if (error.name !== 'AbortError' && number === requestNumber) {
                document.dispatchEvent(new CustomEvent('departure-board-failed'));
                const retry = document.createElement('a');
                retry.href = url.href;
                retry.dataset.departureLink = '';

                if (selection !== null) {
                    retry.dataset.stopSelection = selection;
                }

                retry.textContent = 'Opnieuw proberen';
                const message = selectionStored
                    ? 'Laden mislukt. Het vorige vertrekbord blijft zichtbaar. '
                    : 'Halte opslaan mislukt. Zoek de halte opnieuw of probeer het nogmaals. ';
                status.replaceChildren(document.createTextNode(message), retry);
            }
        } finally {
            if (number === requestNumber) {
                const board = document.getElementById('departure-board');
                board.removeAttribute('aria-busy');
                board.classList.remove('is-loading');
            }
        }
    }

    document.addEventListener('click', (event) => {
        const link = event.target.closest('a[data-departure-link]');

        if (!link || event.defaultPrevented || event.button !== 0
            || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey
            || (link.target && link.target !== '_self')) {
            return;
        }

        const url = new URL(link.href);

        if (url.origin !== window.location.origin || url.pathname !== boardPath) {
            return;
        }

        if (link.dataset.stopSelection) {
            const currentUrl = new URL(document.getElementById('departure-board').dataset.boardUrl, window.location.origin);
            for (const filter of ['dateTime', 'mode']) {
                const value = currentUrl.searchParams.get(filter);

                if (value) {
                    url.searchParams.set(filter, value);
                }
            }
        }

        event.preventDefault();
        loadBoard(url, true, link.dataset.stopSelection ?? null);
    });

    document.addEventListener('submit', (event) => {
        const form = event.target.closest('form[data-departure-filters]');

        if (!form || event.defaultPrevented) {
            return;
        }

        const url = new URL(form.action, window.location.origin);
        url.search = new URLSearchParams(new FormData(form)).toString();
        event.preventDefault();
        loadBoard(url);
    });

    window.addEventListener('popstate', () => {
        const url = new URL(window.location.href);

        if (url.pathname === boardPath) {
            loadBoard(url, false);
        }
    });
}
