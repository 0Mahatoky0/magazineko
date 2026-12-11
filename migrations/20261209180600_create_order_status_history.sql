CREATE TABLE IF NOT EXISTS order_status_history (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    order_id INTEGER NOT NULL,
    old_status TEXT CHECK (
        old_status IS NULL
        OR old_status IN ('PENDING', 'CONFIRMED', 'COMPLETED', 'CANCELLED')
    ),
    new_status TEXT NOT NULL CHECK (
        new_status IN ('PENDING', 'CONFIRMED', 'COMPLETED', 'CANCELLED')
    ),
    user_id INTEGER NOT NULL,
    changed_at TEXT NOT NULL DEFAULT (datetime('now')),
    FOREIGN KEY (order_id) REFERENCES sales_order(id) ON DELETE CASCADE,
    FOREIGN KEY (user_id) REFERENCES user(id) ON DELETE RESTRICT
);

CREATE INDEX IF NOT EXISTS idx_order_status_history_order
    ON order_status_history(order_id, id);
