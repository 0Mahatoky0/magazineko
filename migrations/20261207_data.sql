
-- =========================================================
-- MAGAZINEKO - DONNEES INITIALES
-- =========================================================

PRAGMA foreign_keys = ON;

-- ROLES
INSERT INTO role (id, name, description) VALUES
(1, 'ADMIN', 'Administration des comptes et des droits'),
(2, 'MANAGER', 'Gestion commerciale de la papeterie'),
(3, 'USER', 'Enregistrement des commandes');

-- CATEGORIES
INSERT INTO category (name, description) VALUES
('Cahiers', 'Cahiers scolaires et blocs-notes'),
('Stylos', 'Stylos à bille, gel et feutres'),
('Papier', 'Ramettes et feuilles de papier'),
('Accessoires', 'Règles, gommes, taille-crayons'),
('Bureau', 'Fournitures de bureau');

-- PRODUCTS
-- Le stock initial est à zéro.
-- Il sera alimenté par les mouvements ci-dessous.

INSERT INTO product (
    category_id,
    sku,
    name,
    description,
    purchase_price,
    selling_price,
    stock_quantity,
    stock_alert_threshold
) VALUES
(1, 'CAH-001', 'Cahier 200 pages', 'Cahier grand format',
 2500, 3500, 0, 10),

(1, 'CAH-002', 'Cahier 100 pages', 'Cahier petit format',
 1200, 2000, 0, 15),

(2, 'STY-001', 'Stylo bleu', 'Stylo à bille bleu',
 300, 500, 0, 20),

(2, 'STY-002', 'Stylo rouge', 'Stylo à bille rouge',
 300, 500, 0, 20),

(3, 'PAP-001', 'Ramette A4', 'Papier blanc 80g, 500 feuilles',
 18000, 23000, 0, 5),

(4, 'ACC-001', 'Règle 30cm', 'Règle en plastique',
 700, 1200, 0, 10),

(5, 'BUR-001', 'Agrafeuse', 'Agrafeuse de bureau',
 6000, 8500, 0, 3);

-- INITIAL STOCK
-- user_id = NULL : mouvements de mise en place initiale.
-- Les triggers actualisent automatiquement product.stock_quantity.

INSERT INTO stock_movement (
    product_id,
    movement_type,
    quantity,
    reason
) VALUES
(1, 'IN', 50, 'Stock initial'),
(2, 'IN', 80, 'Stock initial'),
(3, 'IN', 150, 'Stock initial'),
(4, 'IN', 100, 'Stock initial'),
(5, 'IN', 20, 'Stock initial'),
(6, 'IN', 40, 'Stock initial'),
(7, 'IN', 10, 'Stock initial');
