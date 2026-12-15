-- SQLite migration: password reset tokens and rate-limit attempt tracking
CREATE TABLE IF NOT EXISTS password_reset (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    user_id INTEGER NOT NULL,
    email TEXT NOT NULL,
    token_hash TEXT NOT NULL UNIQUE,
    expires_at TEXT NOT NULL,
    used_at TEXT,
    created_at TEXT NOT NULL DEFAULT (datetime('now')),
    FOREIGN KEY (user_id) REFERENCES user(id) ON DELETE CASCADE ON UPDATE CASCADE
);

CREATE INDEX IF NOT EXISTS idx_password_reset_user ON password_reset(user_id);
CREATE INDEX IF NOT EXISTS idx_password_reset_email ON password_reset(email);
CREATE INDEX IF NOT EXISTS idx_password_reset_expires ON password_reset(expires_at);

CREATE TABLE IF NOT EXISTS password_reset_attempt (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    email TEXT NOT NULL,
    ip_address TEXT,
    created_at TEXT NOT NULL DEFAULT (datetime('now'))
);

CREATE INDEX IF NOT EXISTS idx_password_reset_attempt_email_created ON password_reset_attempt(email, created_at);
CREATE INDEX IF NOT EXISTS idx_password_reset_attempt_ip_created ON password_reset_attempt(ip_address, created_at);
