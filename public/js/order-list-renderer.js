import { createCell, createLink, createPostForm, resourceUrl } from './list-dom.js';

export function renderOrderRows(tbody, orders, { baseUrl, csrfToken, root }) {
    const rows = document.createDocumentFragment();
    const currentUserId = Number(root.dataset.currentUserId);
    const isManager = root.dataset.isManager === '1';
    const statusLabels = JSON.parse(root.dataset.statusLabels);
    const paymentStatusLabels = JSON.parse(root.dataset.paymentStatusLabels);

    orders.forEach((order) => {
        const row = document.createElement('tr');
        row.append(
            createCell(order.order_number),
            createCell(`${order.customer_first_name} ${order.customer_last_name}`),
            createCell(statusLabels[order.status] || order.status),
            createCell(paymentStatusLabels[order.payment_status] || order.payment_status),
            createCell(`${Number(order.total_amount).toLocaleString('fr-FR')} Ar`),
            createCell(order.created_at || '-')
        );

        const actions = document.createElement('td');
        const orderPath = `orders/${encodeURIComponent(String(order.id))}`;
        actions.append(createLink(resourceUrl(baseUrl, orderPath), 'Détails'));

        if (Number(order.user_id) === currentUserId) {
            actions.append(
                document.createTextNode(' | '),
                createLink(resourceUrl(baseUrl, `${orderPath}/edit`), 'Modifier'),
                document.createTextNode(' ')
            );
            actions.append(createPostForm(
                resourceUrl(baseUrl, `${orderPath}/delete`),
                csrfToken,
                'Supprimer',
                'Supprimer cette commande et ses lignes ?'
            ));
        }

        if (isManager && ['PENDING', 'CONFIRMED'].includes(order.status)) {
            actions.append(document.createTextNode(' '));
            actions.append(createPostForm(
                resourceUrl(baseUrl, `${orderPath}/cancel`),
                csrfToken,
                'Annuler',
                'Annuler cette commande ?'
            ));
        }

        row.append(actions);
        rows.append(row);
    });

    tbody.replaceChildren(rows);
}
