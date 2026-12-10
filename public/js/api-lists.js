const API_BASE_URL = new URL('../api/', import.meta.url);

export async function fetchPaginatedList(endpoint, options = {}) {
    const {
        page = 1,
        perPage = 10,
        search = '',
        orderBy,
        direction = 'ASC',
        signal,
    } = options;

    if (!Number.isSafeInteger(page) || page < 1) {
        throw new RangeError('page must be a positive integer.');
    }

    if (!Number.isSafeInteger(perPage) || perPage < 1 || perPage > 100) {
        throw new RangeError('perPage must be an integer between 1 and 100.');
    }

    if (typeof search !== 'string') {
        throw new TypeError('search must be a string.');
    }

    if (orderBy !== undefined && typeof orderBy !== 'string') {
        throw new TypeError('orderBy must be a string.');
    }

    if (!['ASC', 'DESC'].includes(direction)) {
        throw new TypeError('direction must be ASC or DESC.');
    }

    const url = new URL(endpoint, API_BASE_URL);
    if (url.origin !== API_BASE_URL.origin || !url.pathname.startsWith(API_BASE_URL.pathname)) {
        throw new TypeError('The list endpoint must be within the API path.');
    }

    url.searchParams.set('page', String(page));
    url.searchParams.set('per_page', String(perPage));

    if (search !== '') {
        url.searchParams.set('search', search);
    }

    if (orderBy) {
        url.searchParams.set('order_by', orderBy);
    }

    url.searchParams.set('direction', direction);

    const response = await fetch(url, {
        method: 'GET',
        headers: {
            Accept: 'application/json',
        },
        credentials: 'same-origin',
        signal,
    });

    if (!response.ok) {
        throw new Error(`List request failed with HTTP ${response.status}.`);
    }

    return response.json();
}

export function fetchCustomers(options = {}) {
    return fetchPaginatedList('customers', {
        orderBy: 'last_name',
        ...options,
    });
}

export function fetchProducts(options = {}) {
    return fetchPaginatedList('products', {
        orderBy: 'name',
        ...options,
    });
}

export function fetchCategories(options = {}) {
    return fetchPaginatedList('categories', {
        orderBy: 'name',
        ...options,
    });
}

export function fetchOrders(options = {}) {
    return fetchPaginatedList('orders', {
        orderBy: 'created_at',
        direction: 'DESC',
        ...options,
    });
}
