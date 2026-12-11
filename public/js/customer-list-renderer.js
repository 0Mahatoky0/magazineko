function customerUrl(baseUrl, customerId, suffix = '') {
    const base = new URL(baseUrl || '/', document.baseURI);
    const customerPath = `customers/${encodeURIComponent(String(customerId))}${suffix}`;

    return new URL(customerPath, base).toString();
}

function listPageUrl(baseUrl, page, search, orderBy, direction) {
    const base = new URL(baseUrl || '/', document.baseURI);
    const url = new URL('customers', base);

    url.searchParams.set('page', String(page));
    url.searchParams.set('search', search);
    url.searchParams.set('order_by', orderBy);
    url.searchParams.set('direction', direction);

    return url.toString();
}

function createCell(value, placeholder = '') {
    const cell = document.createElement('td');
    cell.textContent = value === null || value === undefined || value === ''
        ? placeholder
        : String(value);

    return cell;
}

function createLink(href, label) {
    const link = document.createElement('a');
    link.href = href;
    link.textContent = label;

    return link;
}

export function renderCustomerRows(tbody, customers, csrfToken, baseUrl) {
    const rows = document.createDocumentFragment();

    customers.forEach((customer) => {
        const row = document.createElement('tr');
        row.append(
            createCell(customer.customer_code),
            createCell(customer.last_name),
            createCell(customer.first_name),
            createCell(customer.phone, '-'),
            createCell(customer.email, '-')
        );

        const actions = document.createElement('td');
        const customerId = customer.id;
        actions.append(
            createLink(customerUrl(baseUrl, customerId), 'Voir'),
            document.createTextNode(' | '),
            createLink(customerUrl(baseUrl, customerId, '/edit'), 'Modifier'),
            document.createTextNode(' | ')
        );

        const deleteForm = document.createElement('form');
        deleteForm.action = customerUrl(baseUrl, customerId, '/delete');
        deleteForm.method = 'POST';
        deleteForm.style.display = 'inline';
        deleteForm.dataset.confirm = 'Supprimer ce client ?';

        const token = document.createElement('input');
        token.type = 'hidden';
        token.name = 'csrf_token';
        token.value = csrfToken;

        const deleteButton = document.createElement('button');
        deleteButton.type = 'submit';
        deleteButton.textContent = 'Supprimer';

        deleteForm.append(token, deleteButton);
        actions.append(deleteForm);
        row.append(actions);
        rows.append(row);
    });

    tbody.replaceChildren(rows);
}

export function renderCustomerPagination(
    elements,
    pagination,
    { baseUrl, search, orderBy, direction }
) {
    const { table, emptyState, info, navigation, previous, next, clearLink } = elements;
    const hasCustomers = pagination.data.length > 0;

    table.hidden = !hasCustomers;
    emptyState.hidden = hasCustomers;
    const isSearchEmpty = search !== '';
    const titleText = isSearchEmpty
        ? `Aucun client ne correspond à « ${search} ».`
        : 'Aucun client enregistré pour le moment.';
    const hintText = isSearchEmpty
        ? 'Vérifiez l’orthographe ou réinitialisez la recherche pour afficher tous les clients.'
        : 'Ajoutez un nouveau client pour enregistrer de nouvelles commandes.';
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

    info.textContent = `${pagination.total} client(s) — page ${pagination.page} sur ${pagination.last_page}`;
    navigation.hidden = pagination.last_page <= 1;

    const previousPage = Math.max(1, pagination.page - 1);
    previous.href = listPageUrl(baseUrl, previousPage, search, orderBy, direction);
    previous.dataset.customerPage = String(previousPage);
    previous.hidden = pagination.page <= 1;

    const nextPage = Math.min(pagination.last_page, pagination.page + 1);
    next.href = listPageUrl(baseUrl, nextPage, search, orderBy, direction);
    next.dataset.customerPage = String(nextPage);
    next.hidden = pagination.page >= pagination.last_page;
}

export function updateCustomerSortHeaders(
    table,
    orderBy,
    direction,
    { baseUrl, search }
) {
    table.querySelectorAll('[data-sort-header]').forEach((header) => {
        const isCurrentColumn = header.dataset.sortHeader === orderBy;
        header.setAttribute(
            'aria-sort',
            isCurrentColumn ? direction.toLowerCase() === 'asc' ? 'ascending' : 'descending' : 'none'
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
                1,
                search,
                header.dataset.sortHeader,
                nextDirection
            );
        }
    });
}
