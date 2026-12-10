import { createCell, createLink, createPostForm, resourceUrl } from './list-dom.js';

export function renderProductRows(tbody, products, { baseUrl, csrfToken }) {
    const rows = document.createDocumentFragment();

    products.forEach((product) => {
        const row = document.createElement('tr');
        row.append(
            createCell(product.sku),
            createCell(product.name),
            createCell(product.category_name),
            createCell(`${Number(product.purchase_price).toLocaleString('fr-FR')} Ar`),
            createCell(`${Number(product.selling_price).toLocaleString('fr-FR')} Ar`),
            createCell(product.stock_quantity)
        );

        const stockStatus = document.createElement('td');
        const lowStock = Number(product.stock_quantity) <= Number(product.stock_alert_threshold);
        const statusLabel = document.createElement('span');
        statusLabel.style.color = lowStock ? 'red' : 'green';
        statusLabel.textContent = lowStock ? 'Stock faible' : 'Disponible';
        stockStatus.append(statusLabel);
        row.append(stockStatus);

        row.append(createCell(product.is_active ? 'Actif' : 'Inactif'));

        const actions = document.createElement('td');
        const productPath = `products/${encodeURIComponent(String(product.id))}`;
        actions.append(
            createLink(resourceUrl(baseUrl, productPath), 'Détails'),
            document.createTextNode(' | '),
            createLink(resourceUrl(baseUrl, `${productPath}/edit`), 'Modifier'),
            document.createTextNode(' ')
        );
        actions.append(createPostForm(
            resourceUrl(baseUrl, `${productPath}/status`),
            csrfToken,
            product.is_active ? 'Désactiver' : 'Activer'
        ));
        actions.append(document.createTextNode(' '));
        actions.append(createPostForm(
            resourceUrl(baseUrl, `${productPath}/delete`),
            csrfToken,
            'Supprimer',
            'Supprimer ce produit ?'
        ));

        row.append(actions);
        rows.append(row);
    });

    tbody.replaceChildren(rows);
}
