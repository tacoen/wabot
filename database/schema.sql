-- WhatsApp Chatbot Database Schema
-- SQLite3

CREATE TABLE IF NOT EXISTS keywords (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    keyword TEXT NOT NULL,
    match_type TEXT NOT NULL DEFAULT 'partial', -- 'exact' or 'partial'
    reply TEXT NOT NULL DEFAULT '',
    reply_type TEXT NOT NULL DEFAULT 'text',    -- 'text' or 'image'
    image_path TEXT DEFAULT NULL,               -- relative path under uploads/
    image_caption TEXT DEFAULT NULL,            -- optional caption sent with image
    action TEXT DEFAULT NULL,                   -- NULL for normal keywords, 'save_media' for system actions
    failure_reply TEXT DEFAULT NULL,            -- used when action requires success/failure feedback
    allowed_media_types TEXT DEFAULT NULL,      -- CSV: 'image,video,audio,document'
    is_system INTEGER NOT NULL DEFAULT 0,       -- 1 = built-in row, keyword/action fields are read-only
    bash_script TEXT DEFAULT NULL,              -- filename only (e.g. "stats.sh"), must be in scripts/
    bash_user TEXT DEFAULT NULL,                -- Unix user that must own the script file
    is_active INTEGER NOT NULL DEFAULT 1,
    priority INTEGER NOT NULL DEFAULT 0,
    hit_count INTEGER NOT NULL DEFAULT 0,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS menus (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    parent_id INTEGER DEFAULT NULL, -- NULL = root menu
    number TEXT NOT NULL,           -- e.g. "1", "1.1", "2"
    title TEXT NOT NULL,
    reply TEXT,                     -- NULL if has children
    is_active INTEGER NOT NULL DEFAULT 1,
    sort_order INTEGER NOT NULL DEFAULT 0,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (parent_id) REFERENCES menus(id) ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS sessions (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    phone TEXT NOT NULL UNIQUE,
    current_menu TEXT DEFAULT NULL,  -- tracks where user is in menu tree
    last_interaction DATETIME DEFAULT CURRENT_TIMESTAMP,
    interaction_count INTEGER DEFAULT 0,
    location_lat TEXT DEFAULT NULL,
    location_lng TEXT DEFAULT NULL,
    location_nama TEXT DEFAULT NULL,
    location_updated_at DATETIME DEFAULT NULL
);

CREATE TABLE IF NOT EXISTS logs (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    phone TEXT NOT NULL,
    direction TEXT NOT NULL,         -- 'in' or 'out'
    message TEXT NOT NULL,
    matched_rule TEXT DEFAULT NULL,  -- 'keyword:ID' or 'menu:ID' or 'none'
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS settings (
    key TEXT PRIMARY KEY,
    value TEXT NOT NULL,
    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP
);

-- Default settings
INSERT OR IGNORE INTO settings (key, value) VALUES
    ('bot_name', 'walini'),
    ('welcome_message', 'Halo! Ketik *menu* untuk melihat pilihan kami, atau ketik pertanyaan Anda langsung.'),
    ('fallback_message', 'Maaf, saya tidak memahami pesan Anda. Ketik *menu* untuk bantuan.'),
    ('menu_trigger', 'menu'),
    ('session_timeout_minutes', '30'),
    ('bot_active', '1');

-- Sample keywords
INSERT OR IGNORE INTO keywords (keyword, match_type, reply, priority) VALUES
    ('harga', 'partial', 'Untuk informasi harga, silakan hubungi tim kami di: wa.me/62812345678\n\nAtau kunjungi: example.com/harga', 10),
    ('jam buka', 'partial', '🕐 *Jam Operasional:*\nSenin - Jumat: 08.00 - 17.00\nSabtu: 09.00 - 14.00\nMinggu: Tutup', 10),
    ('lokasi', 'partial', '📍 *Lokasi Kami:*\nJl. Contoh No. 123, Jakarta\n\nGoogle Maps: maps.google.com/?q=example', 10),
    ('terima kasih', 'partial', 'Sama-sama! 😊 Senang bisa membantu. Ada yang lain?', 5);

-- Sample menu structure
INSERT OR IGNORE INTO menus (id, parent_id, number, title, reply, sort_order) VALUES
    (1, NULL, '1', 'Informasi Produk', NULL, 1),
    (2, NULL, '2', 'Layanan Pelanggan', NULL, 2),
    (3, NULL, '3', 'Tentang Kami', '🏢 *Tentang Kami*\n\nKami adalah perusahaan yang bergerak di bidang...\n\nWebsite: example.com\nEmail: info@example.com', 3),
    (4, NULL, '0', 'Kembali / Selesai', 'Terima kasih telah menggunakan layanan kami! 👋', 99),
    (5, 1, '1.1', 'Produk A', '📦 *Produk A*\n\nDeskripsi produk A...\nHarga: Rp 100.000\n\nUntuk pemesanan ketik: ORDER A', 1),
    (6, 1, '1.2', 'Produk B', '📦 *Produk B*\n\nDeskripsi produk B...\nHarga: Rp 200.000\n\nUntuk pemesanan ketik: ORDER B', 2),
    (7, 1, '0', 'Kembali ke Menu Utama', NULL, 99),
    (8, 2, '2.1', 'Hubungi CS', '📞 *Hubungi Customer Service*\n\nWhatsApp: wa.me/62812345678\nEmail: cs@example.com\nJam: 08.00 - 17.00 WIB', 1),
    (9, 2, '2.2', 'Cek Status Pesanan', 'Untuk cek status pesanan, silakan hubungi CS kami dengan menyertakan nomor pesanan Anda.', 2),
    (10, 2, '0', 'Kembali ke Menu Utama', NULL, 99);

CREATE INDEX IF NOT EXISTS idx_logs_phone ON logs(phone);
CREATE INDEX IF NOT EXISTS idx_logs_created ON logs(created_at);
CREATE INDEX IF NOT EXISTS idx_sessions_phone ON sessions(phone);

-- Note: The '#update' system keyword is seeded by database.js (seedSystemKeywords)
-- on every startup so it is restored if accidentally deleted.