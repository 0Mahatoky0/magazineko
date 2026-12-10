import { fetchCategories } from './api-lists.js';
import { attachApiListPage } from './api-list-page.js';
import { renderCategoryRows } from './category-list-renderer.js';

const root = document.querySelector('#category-list');
if (root) {
    attachApiListPage(root, {
        fetchList: fetchCategories,
        renderRows: renderCategoryRows,
        emptyMessage: 'Aucune catégorie enregistrée pour le moment.',
    });
}
