import { fetchOrders } from './api-lists.js';
import { attachApiListPage } from './api-list-page.js';
import { renderOrderRows } from './order-list-renderer.js';

const root = document.querySelector('#order-list');
if (root) {
    attachApiListPage(root, {
        fetchList: fetchOrders,
        renderRows: renderOrderRows,
        emptyMessage: 'Aucune commande enregistrée.',
    });
}
