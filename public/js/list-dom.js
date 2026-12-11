export function resourceUrl(baseUrl, path) {
    return new URL(path, new URL(baseUrl || '/', document.baseURI)).toString();
}

export function updateListUrl({ page, search, orderBy, direction }) {
    const url = new URL(window.location.href);
    url.searchParams.set('page', String(page));
    url.searchParams.set('search', search);
    url.searchParams.set('order_by', orderBy);
    url.searchParams.set('direction', direction);

    window.history.replaceState(window.history.state, '', url);
}

export function createCell(value, placeholder = '') {
    const cell = document.createElement('td');
    cell.textContent = value === null || value === undefined || value === ''
        ? placeholder
        : String(value);

    return cell;
}

export function createLink(href, label) {
    const link = document.createElement('a');
    link.href = href;
    link.textContent = label;

    return link;
}

export function createPostForm(action, csrfToken, label, confirmMessage = '') {
    const form = document.createElement('form');
    form.action = action;
    form.method = 'POST';
    form.style.display = 'inline';

    if (confirmMessage !== '') {
        form.dataset.confirm = confirmMessage;
    }

    const token = document.createElement('input');
    token.type = 'hidden';
    token.name = 'csrf_token';
    token.value = csrfToken;

    const button = document.createElement('button');
    button.type = 'submit';
    button.textContent = label;

    form.append(token, button);

    return form;
}

export function attachConfirmActions(root) {
    if (document.documentElement.dataset.uiFeedbackReady === '1') {
        return;
    }

    root.addEventListener('submit', (event) => {
        const form = event.target;
        if (!(form instanceof HTMLFormElement) || !form.dataset.confirm) {
            return;
        }

        const button = form.querySelector('button[type="submit"]');
        if (button?.disabled) {
            event.preventDefault();
            return;
        }

        if (!window.confirm(form.dataset.confirm)) {
            event.preventDefault();
            return;
        }

        if (button) {
            button.disabled = true;
            button.textContent = 'Traitement...';
        }
    });
}
