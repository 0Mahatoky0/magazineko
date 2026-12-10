import { fetchProducts } from './api-lists.js';
import { attachApiListPage } from './api-list-page.js';
import { renderProductRows } from './product-list-renderer.js';

const root = document.querySelector('#product-list');
if (root) {
    attachApiListPage(root, {
        fetchList: fetchProducts,
        renderRows: renderProductRows,
        emptyMessage: 'Aucun produit enregistré.',
    });
}
