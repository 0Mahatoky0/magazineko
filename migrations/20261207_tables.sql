PRAGMA foreign_keys = ON;
-- =========================================================
-- 1. ROLES
-- =========================================================
CREATE TABLE IF NOT EXISTS role (
    id INTEGER PRIMARY KEY,
    name TEXT NOT NULL UNIQUE,
    description TEXT
);
-- =========================================================
-- 2. USERS
-- =========================================================
CREATE TABLE IF NOT EXISTS user (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    role_id INTEGER NOT NULL,
    username TEXT NOT NULL UNIQUE,
    email TEXT NOT NULL UNIQUE,
    password_hash TEXT NOT NULL,
    first_name TEXT NOT NULL,
    last_name TEXT NOT NULL,
    is_active INTEGER NOT NULL DEFAULT 1 CHECK (is_active IN (0, 1)),
    created_at TEXT NOT NULL DEFAULT (datetime('now')),
    updated_at TEXT NOT NULL DEFAULT (datetime('now')),
    FOREIGN KEY (role_id) REFERENCES role(id) ON DELETE RESTRICT ON UPDATE CASCADE
);
-- =========================================================
-- 3. CUSTOMERS
-- =========================================================
CREATE TABLE IF NOT EXISTS customer (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    customer_code TEXT NOT NULL UNIQUE,
    first_name TEXT NOT NULL,
    last_name TEXT NOT NULL,
    phone TEXT,
    email TEXT,
    address TEXT,
    created_at TEXT NOT NULL DEFAULT (datetime('now')),
    updated_at TEXT NOT NULL DEFAULT (datetime('now'))
);
-- =========================================================
-- 4. CATEGORIES
-- =========================================================
CREATE TABLE IF NOT EXISTS category (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    name TEXT NOT NULL UNIQUE,
    description TEXT,
    created_at TEXT NOT NULL DEFAULT (datetime('now'))
);
-- =========================================================
-- 5. PRODUCTS
-- =========================================================
CREATE TABLE IF NOT EXISTS product (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    category_id INTEGER NOT NULL,
    sku TEXT NOT NULL UNIQUE,
    name TEXT NOT NULL,
    description TEXT,
    purchase_price INTEGER NOT NULL CHECK (purchase_price >= 0),
    selling_price INTEGER NOT NULL CHECK (selling_price >= 0),
    stock_quantity INTEGER NOT NULL DEFAULT 0 CHECK (stock_quantity >= 0),
    stock_alert_threshold INTEGER NOT NULL DEFAULT 5 CHECK (stock_alert_threshold >= 0),
    is_active INTEGER NOT NULL DEFAULT 1 CHECK (is_active IN (0, 1)),
    created_at TEXT NOT NULL DEFAULT (datetime('now')),
    updated_at TEXT NOT NULL DEFAULT (datetime('now')),
    FOREIGN KEY (category_id) REFERENCES category(id) ON DELETE RESTRICT ON UPDATE CASCADE
);
-- =========================================================
-- 6. SALES ORDERS
-- =========================================================
CREATE TABLE IF NOT EXISTS sales_order (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    order_number TEXT NOT NULL UNIQUE,
    customer_id INTEGER NOT NULL,
    user_id INTEGER NOT NULL,
    status TEXT NOT NULL DEFAULT 'PENDING' CHECK (
        status IN (
            'PENDING',
            'CONFIRMED',
            'COMPLETED',
            'CANCELLED'
        )
    ),
    payment_status TEXT NOT NULL DEFAULT 'UNPAID' CHECK (
        payment_status IN ('UNPAID', 'PAID')
    ),
    payment_method TEXT CHECK (
        payment_method IS NULL
        OR payment_method IN (
            'CASH',
            'MOBILE_MONEY',
            'BANK_TRANSFER',
            'BANK_CARD'
        )
    ),
    total_amount INTEGER NOT NULL DEFAULT 0 CHECK (total_amount >= 0),
    created_at TEXT NOT NULL DEFAULT (datetime('now')),
    updated_at TEXT NOT NULL DEFAULT (datetime('now')),
    FOREIGN KEY (customer_id) REFERENCES customer(id) ON DELETE RESTRICT,
    FOREIGN KEY (user_id) REFERENCES user(id) ON DELETE RESTRICT,
    CHECK (
        (
            payment_status = 'UNPAID'
            AND payment_method IS NULL
        )
        OR (
            payment_status = 'PAID'
            AND payment_method IS NOT NULL
        )
    )
);
-- =========================================================
-- 7. ORDER ITEMS
-- =========================================================
CREATE TABLE IF NOT EXISTS order_item (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    order_id INTEGER NOT NULL,
    product_id INTEGER NOT NULL,
    -- Snapshot du produit au moment de la commande
    product_name TEXT NOT NULL,
    quantity INTEGER NOT NULL CHECK (quantity > 0),
    unit_price INTEGER NOT NULL CHECK (unit_price >= 0),
    subtotal INTEGER GENERATED ALWAYS AS (quantity * unit_price) STORED,
    FOREIGN KEY (order_id) REFERENCES sales_order(id) ON DELETE CASCADE,
    FOREIGN KEY (product_id) REFERENCES product(id) ON DELETE RESTRICT,
    UNIQUE (order_id, product_id)
);
-- =========================================================
-- 8. STOCK MOVEMENTS
-- =========================================================
CREATE TABLE IF NOT EXISTS stock_movement (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    product_id INTEGER NOT NULL,
    user_id INTEGER,
    order_id INTEGER,
    movement_type TEXT NOT NULL CHECK (
        movement_type IN ('IN', 'OUT', 'ADJUSTMENT')
    ),
    -- IN / OUT : quantité positive
    -- ADJUSTMENT : quantité signée
    quantity INTEGER NOT NULL CHECK (
        quantity != 0
        AND (
            movement_type = 'ADJUSTMENT'
            OR quantity > 0
        )
    ),
    reason TEXT,
    created_at TEXT NOT NULL DEFAULT (datetime('now')),
    FOREIGN KEY (product_id) REFERENCES product(id) ON DELETE RESTRICT,
    FOREIGN KEY (user_id) REFERENCES user(id) ON DELETE RESTRICT,
    FOREIGN KEY (order_id) REFERENCES sales_order(id) ON DELETE RESTRICT,
    CHECK (
        (
            movement_type = 'IN'
            AND order_id IS NULL
        )
        OR (movement_type = 'OUT')
        OR (
            movement_type = 'ADJUSTMENT'
            AND order_id IS NULL
        )
    )
);
-- =========================================================
-- INDEXES
-- =========================================================
CREATE INDEX IF NOT EXISTS idx_user_role ON user(role_id);
CREATE INDEX IF NOT EXISTS idx_customer_name ON customer(last_name, first_name);
CREATE INDEX IF NOT EXISTS idx_product_category ON product(category_id);
UPDATE sales_order
SET total_amount = (
        SELECT COALESCE(SUM(subtotal), 0)
        FROM order_item
        WHERE order_id = NEW.order_id
    ),
    updated_at = datetime('now')
WHERE id = NEW.order_id;
END;
CREATE TRIGGER IF NOT EXISTS trg_order_item_after_delete
AFTER DELETE ON order_item BEGIN
UPDATE sales_order
SET total_amount = (
        SELECT COALESCE(SUM(subtotal), 0)
        FROM order_item
        WHERE order_id = OLD.order_id
    ),
    updated_at = datetime('now')
WHERE id = OLD.order_id;
END;
-- =========================================================
-- FIN DU SCHEMA
-- =========================================================