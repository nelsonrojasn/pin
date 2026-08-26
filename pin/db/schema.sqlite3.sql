PRAGMA foreign_keys = ON;

-- Creación de tablas

CREATE TABLE IF NOT EXISTS company (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    name TEXT NOT NULL,
    status TEXT DEFAULT "active",
    created_at TEXT
);

CREATE TABLE IF NOT EXISTS user (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    company_id INT NOT NULL,
    login TEXT NOT NULL UNIQUE,
    salt TEXT,
    password_hash TEXT,
    name TEXT,
    created_at TEXT,
    updated_at TEXT,
    FOREIGN KEY (company_id) REFERENCES company(id) ON DELETE CASCADE ON UPDATE CASCADE
);

CREATE TABLE IF NOT EXISTS profile (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    name TEXT NOT NULL UNIQUE,
    created_at TEXT,
    updated_at TEXT
);

CREATE TABLE IF NOT EXISTS resource (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    name TEXT,
    page TEXT NOT NULL,
    action TEXT NOT NULL,
    UNIQUE(page, action)
);

CREATE TABLE IF NOT EXISTS profile_resource (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    profile_id INT NOT NULL,
    resource_id INT NOT NULL,
    created_at TEXT,
    FOREIGN KEY (profile_id) REFERENCES profile(id) ON DELETE CASCADE ON UPDATE CASCADE,
    FOREIGN KEY (resource_id) REFERENCES resource(id) ON DELETE CASCADE ON UPDATE CASCADE
);

CREATE TABLE IF NOT EXISTS profile_user (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    user_id INT NOT NULL,
    profile_id INT NOT NULL,
    created_at TEXT,
    updated_at TEXT,
    FOREIGN KEY (user_id) REFERENCES user(id) ON DELETE CASCADE ON UPDATE CASCADE,
    FOREIGN KEY (profile_id) REFERENCES profile(id) ON DELETE CASCADE ON UPDATE CASCADE
);

-- Inserción de datos iniciales idempotentes

INSERT INTO company (id, name, created_at)
SELECT 1, 'Empresa Maestra', DATETIME('now')
WHERE NOT EXISTS (SELECT 1 FROM company WHERE id = 1);

INSERT INTO user (company_id, login, name, salt, password_hash, created_at)
SELECT 1, 'admin', 'admin', 'salt_placeholder', 'hash_placeholder', DATETIME('now')
WHERE NOT EXISTS (SELECT 1 FROM user WHERE login = 'admin');

INSERT INTO profile (name, created_at)
SELECT 'admin', DATETIME('now')
WHERE NOT EXISTS (SELECT 1 FROM profile WHERE name = 'admin');

INSERT INTO resource (name, page, action)
SELECT 'Acceso Total', '*', '*'
WHERE NOT EXISTS (SELECT 1 FROM resource WHERE page = '*' AND action = '*');

INSERT INTO profile_resource (profile_id, resource_id, created_at)
SELECT 1, 1, DATETIME('now')
WHERE NOT EXISTS (SELECT 1 FROM profile_resource WHERE profile_id = 1 AND resource_id = 1);

INSERT INTO profile_user (user_id, profile_id, created_at)
SELECT 1, 1, DATETIME('now')
WHERE NOT EXISTS (SELECT 1 FROM profile_user WHERE user_id = 1 AND profile_id = 1);