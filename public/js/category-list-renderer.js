import { createCell, createLink, createPostForm, resourceUrl } from './list-dom.js';

export function renderCategoryRows(tbody, categories, { baseUrl, csrfToken }) {
    const rows = document.createDocumentFragment();

    categories.forEach((category) => {
        const row = document.createElement('tr');
        row.append(
            createCell(category.name),
            createCell(category.description, '-'),
            createCell(category.created_at, '-')
        );

        const actions = document.createElement('td');
        const categoryPath = `categories/${encodeURIComponent(String(category.id))}`;
        actions.append(
            createLink(resourceUrl(baseUrl, categoryPath), 'Voir'),
            document.createTextNode(' | '),
            createLink(resourceUrl(baseUrl, `${categoryPath}/edit`), 'Modifier'),
            document.createTextNode(' ')
        );
        actions.append(createPostForm(
            resourceUrl(baseUrl, `${categoryPath}/delete`),
            csrfToken,
            'Supprimer',
            'Supprimer cette catégorie ?'
        ));

        row.append(actions);
        rows.append(row);
    });

    tbody.replaceChildren(rows);
}
