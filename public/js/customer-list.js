import { fetchCustomers } from './api-lists.js';
import { attachConfirmActions, updateListUrl } from './list-dom.js';
import {
    renderCustomerPagination,
    renderCustomerRows,
    updateCustomerSortHeaders,
} from './customer-list-renderer.js';

const root = document.querySelector('#customer-list');

if (root) {
    attachConfirmActions(root);

    const form = root.querySelector('#customer-search-form');
    const searchInput = root.querySelector('#customer-search');
    const orderByInput = root.querySelector('#customer-order-by');
    const directionInput = root.querySelector('#customer-direction');
    const submitButton = root.querySelector('#customer-search-submit');
    const clearLink = root.querySelector('#customer-clear-search');
    const status = root.querySelector('#customer-list-status');
    const table = root.querySelector('#customer-table');
    const tbody = root.querySelector('#customer-table-body');
    const emptyState = root.querySelector('#customer-empty-state');
    const info = root.querySelector('#customer-pagination-info');
    const navigation = root.querySelector('#customer-pagination');
    const previous = root.querySelector('#customer-previous-page');
    const next = root.querySelector('#customer-next-page');
    const perPage = Number(root.dataset.perPage);
    const baseUrl = root.dataset.baseUrl;
    const csrfToken = root.dataset.csrfToken;
    let activeRequest;

    const elements = {
        table,
        emptyState,
        info,
        navigation,
        previous,
        next,
        clearLink,
    };

    async function loadCustomers({ page, search, orderBy, direction }) {
        activeRequest?.abort();
        const request = new AbortController();
        activeRequest = request;

        status.textContent = 'Chargement des clients…';
        root.setAttribute('aria-busy', 'true');
        const originalSubmitText = submitButton.textContent;
        submitButton.disabled = true;
        submitButton.textContent = 'En cours...';

        try {
            const result = await fetchCustomers({
                page,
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
                || !Number.isInteger(result.last_page)
            ) {
                throw new TypeError('Invalid customer list response.');
            }

            renderCustomerRows(tbody, result.data, csrfToken, baseUrl);
            renderCustomerPagination(elements, result, {
                baseUrl,
                search,
                orderBy,
                direction,
            });
            updateCustomerSortHeaders(table, orderBy, direction, {
                baseUrl,
                search,
            });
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
                status.textContent = 'Impossible de charger les clients. Réessayez.';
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
        event.preventDefault();
        loadCustomers({
            page: 1,
            search: searchInput.value.trim(),
            orderBy: orderByInput.value,
            direction: directionInput.value,
        });
    });
}
