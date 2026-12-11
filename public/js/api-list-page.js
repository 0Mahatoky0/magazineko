import { attachConfirmActions, updateListUrl } from './list-dom.js';

function listPageUrl(baseUrl, route, page, search, orderBy, direction) {
    const base = new URL(baseUrl || '/', document.baseURI);
    const url = new URL(route, base);

    url.searchParams.set('page', String(page));
    url.searchParams.set('search', search);
    url.searchParams.set('order_by', orderBy);
    url.searchParams.set('direction', direction);

    return url.toString();
}

function updateSortHeaders(table, baseUrl, route, search, orderBy, direction) {
    table.querySelectorAll('[data-sort-header]').forEach((header) => {
        const isCurrentColumn = header.dataset.sortHeader === orderBy;
        header.setAttribute(
            'aria-sort',
            isCurrentColumn
                ? direction === 'ASC' ? 'ascending' : 'descending'
                : 'none'
        );

        const indicator = header.querySelector('[data-sort-indicator]');
        if (indicator) {
            indicator.textContent = isCurrentColumn
                ? direction === 'ASC' ? ' ↑' : ' ↓'
                : '';
        }

        const link = header.querySelector('[data-sort-column]');
        if (link) {
            const nextDirection = isCurrentColumn && direction === 'ASC'
                ? 'DESC'
                : 'ASC';
            link.href = listPageUrl(
                baseUrl,
                route,
                1,
                search,
                header.dataset.sortHeader,
                nextDirection
            );
        }
    });
}

export function attachApiListPage(root, { fetchList, renderRows, emptyMessage }) {
    attachConfirmActions(root);

    const form = root.querySelector('[data-list-form]');
    const searchInput = root.querySelector('[data-list-search]');
    const orderByInput = root.querySelector('[data-list-order-by]');
    const directionInput = root.querySelector('[data-list-direction]');
    const submitButton = root.querySelector('[data-list-submit]');
    const clearLink = root.querySelector('[data-list-clear]');
    const status = root.querySelector('[data-list-status]');
    const table = root.querySelector('[data-list-table]');
    const tbody = root.querySelector('[data-list-body]');
    const emptyState = root.querySelector('[data-list-empty]');
    const info = root.querySelector('[data-list-info]');
    const navigation = root.querySelector('[data-list-pagination]');
    const previous = root.querySelector('[data-list-previous]');
    const next = root.querySelector('[data-list-next]');
    const perPage = Number(root.dataset.perPage);
    const baseUrl = root.dataset.baseUrl;
    const route = root.dataset.listRoute;
    const csrfToken = root.dataset.csrfToken;
    let activeRequest;

    async function updateList({ search, orderBy, direction }) {
        activeRequest?.abort();
        const request = new AbortController();
        activeRequest = request;

        status.textContent = 'Chargement…';
        root.setAttribute('aria-busy', 'true');
        const originalSubmitText = submitButton.textContent;
        submitButton.disabled = true;
        submitButton.textContent = 'En cours...';

        try {
            const result = await fetchList({
                page: 1,
                perPage,
                search,
                orderBy,
                direction,
                signal: request.signal,
            });

            if (
                !result
                || !Array.isArray(result.data)
                || !Number.isInteger(result.total)
                || !Number.isInteger(result.page)
                || !Number.isInteger(result.per_page)
                || !Number.isInteger(result.last_page)
            ) {
                throw new TypeError('Invalid paginated list response.');
            }

            renderRows(tbody, result.data, {
                baseUrl,
                csrfToken,
                root,
            });

            const hasRows = result.data.length > 0;
            table.hidden = !hasRows;
            emptyState.hidden = hasRows;
            const isSearchEmpty = result.total === 0 && search !== '';
            const titleText = isSearchEmpty
                ? `Aucun résultat ne correspond à « ${search} ».`
                : emptyMessage;
            const hintText = isSearchEmpty
                ? 'Vérifiez votre saisie ou réinitialisez la recherche pour afficher tous les éléments.'
                : 'Créez un nouvel élément pour commencer.';
            const titleEl = emptyState.querySelector('[data-empty-title]');
            const hintEl = emptyState.querySelector('[data-empty-hint]');
            const resetEl = emptyState.querySelector('[data-empty-reset]');
            if (titleEl) {
                titleEl.textContent = titleText;
                if (hintEl) {
                    hintEl.textContent = hintText;
                }
                if (resetEl) {
                    resetEl.hidden = !isSearchEmpty;
                }
            } else {
                emptyState.textContent = titleText;
            }
            clearLink.hidden = search === '';
            info.textContent = `${result.total} élément(s) — page ${result.page} sur ${result.last_page}`;
            navigation.hidden = result.last_page <= 1;

            const previousPage = Math.max(1, result.page - 1);
            previous.href = listPageUrl(
                baseUrl,
                route,
                previousPage,
                search,
                orderBy,
                direction
            );
            previous.hidden = result.page <= 1;

            const nextPage = Math.min(result.last_page, result.page + 1);
            next.href = listPageUrl(
                baseUrl,
                route,
                nextPage,
                search,
                orderBy,
                direction
            );
            next.hidden = result.page >= result.last_page;

            updateSortHeaders(
                table,
                baseUrl,
                route,
                search,
                orderBy,
                direction
            );
            searchInput.value = search;
            orderByInput.value = orderBy;
            directionInput.value = direction;
            updateListUrl({
                page: result.page,
                search,
                orderBy,
                direction,
            });
            status.textContent = '';
        } catch (error) {
            if (error.name !== 'AbortError') {
                console.error(error);
                status.textContent = 'Impossible de charger la liste. Réessayez.';
            }
        } finally {
            if (activeRequest === request) {
                activeRequest = undefined;
                root.removeAttribute('aria-busy');
                submitButton.disabled = false;
                submitButton.textContent = originalSubmitText;
            }
        }
    }

    form.addEventListener('submit', (event) => {
        if (form.dataset.serverFiltersActive === '1') {
            return;
        }

        event.preventDefault();
        updateList({
            search: searchInput.value.trim(),
            orderBy: orderByInput.value,
            direction: directionInput.value,
        });
    });
}
