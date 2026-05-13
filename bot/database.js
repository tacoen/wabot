// bot/database.js — SQLite via sql.js (pure JavaScript)
const initSqlJs = require('sql.js');
const fs = require('fs');
const path = require('path');

const DB_PATH     = path.join(__dirname, '../database/chatbot.db');
const SCHEMA_PATH = path.join(__dirname, '../database/schema.sql');

let db  = null;
let SQL = null;

// ─── Persistence ───────────────────────────────────────────────
let saveTimer = null;
function scheduleSave() {
    if (saveTimer) clearTimeout(saveTimer);
    saveTimer = setTimeout(() => {
        if (!db) return;
        const data = db.export();
        fs.mkdirSync(path.dirname(DB_PATH), { recursive: true });
        fs.writeFileSync(DB_PATH, Buffer.from(data));
    }, 200);
}

// ─── Init ──────────────────────────────────────────────────────
async function initDb() {
    SQL = await initSqlJs();
    const isNew = !fs.existsSync(DB_PATH);

    if (!isNew) {
        db = new SQL.Database(fs.readFileSync(DB_PATH));
        console.log('✅ Loaded existing database from', DB_PATH);
    } else {
        db = new SQL.Database();
        console.log('🆕 Creating new database at', DB_PATH);
    }

    db.run('PRAGMA foreign_keys = ON;');
    db.run('PRAGMA journal_mode = MEMORY;');

    const schema = fs.readFileSync(SCHEMA_PATH, 'utf8');
    if (isNew) {
        db.run(schema);
    } else {
        // Re-run only CREATE TABLE ... IF NOT EXISTS statements — safe on existing DB
        const createOnly = schema.split(';').filter(s => {
            const t = s.trim().toUpperCase();
            return t.startsWith('CREATE') || t === '';
        }).join(';');
        db.run(createOnly);

        // Column migrations — silently skip if already present
        const migrations = [
            "ALTER TABLE keywords ADD COLUMN reply_type TEXT NOT NULL DEFAULT 'text'",
            "ALTER TABLE keywords ADD COLUMN image_path TEXT DEFAULT NULL",
            "ALTER TABLE keywords ADD COLUMN image_caption TEXT DEFAULT NULL",
            "ALTER TABLE keywords ADD COLUMN reply TEXT NOT NULL DEFAULT ''",
            // #update media-save feature
            "ALTER TABLE keywords ADD COLUMN action TEXT DEFAULT NULL",
            "ALTER TABLE keywords ADD COLUMN failure_reply TEXT DEFAULT NULL",
            "ALTER TABLE keywords ADD COLUMN allowed_media_types TEXT DEFAULT NULL",
            "ALTER TABLE keywords ADD COLUMN is_system INTEGER NOT NULL DEFAULT 0",
            // Bash script execution
            "ALTER TABLE keywords ADD COLUMN bash_script TEXT DEFAULT NULL",
            "ALTER TABLE keywords ADD COLUMN bash_user TEXT DEFAULT NULL",
            // Location session columns
            "ALTER TABLE sessions ADD COLUMN location_lat TEXT DEFAULT NULL",
            "ALTER TABLE sessions ADD COLUMN location_lng TEXT DEFAULT NULL",
            "ALTER TABLE sessions ADD COLUMN location_nama TEXT DEFAULT NULL",
            "ALTER TABLE sessions ADD COLUMN location_updated_at DATETIME DEFAULT NULL",
        ];
        for (const sql of migrations) {
            try { db.run(sql); } catch { /* column already exists */ }
        }
    }

    seedSystemKeywords();
    scheduleSave();
    console.log('✅ Database ready');
}

// ─── Seed system keywords (idempotent — runs every startup) ────
function seedSystemKeywords() {
    // Key by action+is_system so renames can't cause duplicates
    const existing = get("SELECT id FROM keywords WHERE action='save_media' AND is_system=1");
    if (existing) return;

    db.run(
        `INSERT INTO keywords
            (keyword, match_type, reply, reply_type, image_path, image_caption,
             priority, is_active, action, failure_reply, allowed_media_types, is_system)
         VALUES (?,?,?,?,?,?,?,?,?,?,?,?)`,
        [
            '#update', 'exact',
            '✅ File berhasil disimpan, terima kasih!',
            'text', null, null,
            100,                                          // high priority
            1,                                            // active by default
            'save_media',
            '❌ Gagal menyimpan file. Silakan coba lagi.',
            'image,video,audio,document',
            1,                                            // is_system
        ]
    );
    console.log('🔧 Seeded system keyword: #update');
}

// ─── Query helpers ─────────────────────────────────────────────
function run(sql, params = []) { db.run(sql, params); scheduleSave(); }

function get(sql, params = []) {
    const stmt = db.prepare(sql);
    stmt.bind(params);
    if (stmt.step()) { const row = stmt.getAsObject(); stmt.free(); return row; }
    stmt.free();
    return null;
}

function all(sql, params = []) {
    const stmt = db.prepare(sql);
    stmt.bind(params);
    const rows = [];
    while (stmt.step()) rows.push(stmt.getAsObject());
    stmt.free();
    return rows;
}

function lastInsertRowid() { return get('SELECT last_insert_rowid() as id').id; }

function countWhere(table, where = '1') {
    return (get(`SELECT COUNT(*) as c FROM ${table} WHERE ${where}`) || { c: 0 }).c;
}

// ─── Settings ──────────────────────────────────────────────────
function getSetting(key) {
    const r = get('SELECT value FROM settings WHERE key=?', [key]);
    return r ? r.value : null;
}
function setSetting(key, value) {
    run(
        `INSERT INTO settings(key,value,updated_at) VALUES(?,?,CURRENT_TIMESTAMP)
         ON CONFLICT(key) DO UPDATE SET value=excluded.value, updated_at=CURRENT_TIMESTAMP`,
        [key, value]
    );
}
function getAllSettings() {
    return all('SELECT key,value FROM settings').reduce((acc, r) => {
        acc[r.key] = r.value;
        return acc;
    }, {});
}

// ─── Keywords ──────────────────────────────────────────────────
function getActiveKeywords() {
    return all('SELECT * FROM keywords WHERE is_active=1 ORDER BY priority DESC, id ASC');
}
function getAllKeywords() {
    return all('SELECT * FROM keywords ORDER BY priority DESC, id ASC');
}
function findKeywordMatch(text) {
    const lower = text.toLowerCase().trim();
    for (const kw of getActiveKeywords()) {
        const kwLower = kw.keyword.toLowerCase();
        const matched = kw.match_type === 'exact' ? lower === kwLower : lower.includes(kwLower);
        if (matched) {
            run('UPDATE keywords SET hit_count=hit_count+1 WHERE id=?', [kw.id]);
            return kw;
        }
    }
    return null;
}

function _keywordParams(d) {
    return [
        d.keyword,
        d.match_type    || 'partial',
        d.reply         || '',
        d.reply_type    || 'text',
        d.image_path    || null,
        d.image_caption || null,
        d.bash_script   || null,
        d.bash_user     || null,
        d.priority      || 0,
        d.is_active     ? 1 : 0,
        d.action               || null,
        d.failure_reply        || null,
        d.allowed_media_types  || null,
        // is_system intentionally NOT here — only the seeder sets it
    ];
}
function createKeyword(d) {
    run(
        `INSERT INTO keywords
            (keyword, match_type, reply, reply_type, image_path, image_caption,
             bash_script, bash_user, priority, is_active, action, failure_reply, allowed_media_types)
         VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?)`,
        _keywordParams(d)
    );
    return lastInsertRowid();
}
function updateKeyword(id, d) {
    // System rows: keyword, action, is_system are immutable at the DB layer.
    const existing = get('SELECT keyword, action, is_system FROM keywords WHERE id=?', [id]);
    if (existing && existing.is_system === 1) {
        d = { ...d, keyword: existing.keyword, action: existing.action };
    }
    run(
        `UPDATE keywords
         SET keyword=?, match_type=?, reply=?, reply_type=?, image_path=?,
             image_caption=?, bash_script=?, bash_user=?, priority=?, is_active=?,
             action=?, failure_reply=?, allowed_media_types=?,
             updated_at=CURRENT_TIMESTAMP
         WHERE id=?`,
        [..._keywordParams(d), id]
    );
}
function deleteKeyword(id) {
    const existing = get('SELECT is_system FROM keywords WHERE id=?', [id]);
    if (existing && existing.is_system === 1) {
        throw new Error('Cannot delete system keyword');
    }
    run('DELETE FROM keywords WHERE id=?', [id]);
}
function getKeywordById(id) { return get('SELECT * FROM keywords WHERE id=?', [id]); }

// ─── Menus ─────────────────────────────────────────────────────
function getMenuTree(parentId = null) {
    const rows = all(
        'SELECT * FROM menus WHERE parent_id IS ? AND is_active=1 ORDER BY sort_order, number',
        [parentId]
    );
    return rows.map(r => ({ ...r, children: getMenuTree(r.id) }));
}
function getMenuByNumber(number, parentId = null) {
    return get(
        'SELECT * FROM menus WHERE number=? AND parent_id IS ? AND is_active=1',
        [number, parentId]
    );
}
function getMenuById(id)      { return get('SELECT * FROM menus WHERE id=?', [id]); }
function getMenuChildren(pid) { return all('SELECT * FROM menus WHERE parent_id=? AND is_active=1', [pid]); }

function _buildMenuText(title, items) {
    let text = `*${title}*\n\n`;
    items.forEach(i => { text += `*${i.number}.* ${i.title}\n`; });
    return text + '\n_Balas dengan angka pilihan Anda_';
}
function getRootMenuText() {
    const botName = getSetting('bot_name') || 'walini';
    const items   = all(
        'SELECT * FROM menus WHERE parent_id IS NULL AND is_active=1 ORDER BY sort_order, number'
    );
    return _buildMenuText(`${botName} — Menu Utama`, items);
}
function getSubMenuText(parentId) {
    const parent = getMenuById(parentId);
    const items  = all(
        'SELECT * FROM menus WHERE parent_id=? AND is_active=1 ORDER BY sort_order, number',
        [parentId]
    );
    return _buildMenuText(parent.title, items);
}

function _menuParams(d) {
    return [
        d.parent_id  || null,
        d.number,
        d.title,
        d.reply      || null,
        d.is_active  ? 1 : 0,
        d.sort_order || 0,
    ];
}
function createMenu(d) {
    run(
        'INSERT INTO menus(parent_id, number, title, reply, is_active, sort_order) VALUES(?,?,?,?,?,?)',
        _menuParams(d)
    );
    return lastInsertRowid();
}
function updateMenu(id, d) {
    run(
        'UPDATE menus SET parent_id=?, number=?, title=?, reply=?, is_active=?, sort_order=? WHERE id=?',
        [..._menuParams(d), id]
    );
}
function deleteMenu(id)   { run('DELETE FROM menus WHERE id=?', [id]); }
function getAllMenusFlat() { return all('SELECT * FROM menus ORDER BY parent_id, sort_order, number'); }

// ─── Sessions ──────────────────────────────────────────────────
function getSession(phone) {
    const timeoutMs = parseInt(getSetting('session_timeout_minutes') || '30') * 60_000;
    const session   = get('SELECT * FROM sessions WHERE phone=?', [phone]);
    if (!session) return null;
    if (Date.now() - new Date(session.last_interaction).getTime() > timeoutMs) {
        clearSession(phone);
        return null;
    }
    return session;
}
function setSession(phone, currentMenu) {
    run(
        `INSERT INTO sessions(phone, current_menu, last_interaction, interaction_count)
         VALUES(?,?,CURRENT_TIMESTAMP,1)
         ON CONFLICT(phone) DO UPDATE
         SET current_menu=excluded.current_menu,
             last_interaction=CURRENT_TIMESTAMP,
             interaction_count=interaction_count+1`,
        [phone, currentMenu]
    );
}
function clearSession(phone) {
    run('UPDATE sessions SET current_menu=NULL WHERE phone=?', [phone]);
}

// ─── Session Location ──────────────────────────────────────────
/**
 * Save the last known location for a sender into their session row.
 * Creates the session row if it doesn't exist yet.
 */
function saveLocationToSession(phone, lat, lng, nama) {
    run(
        `INSERT INTO sessions(phone, current_menu, last_interaction, interaction_count,
            location_lat, location_lng, location_nama, location_updated_at)
         VALUES(?, NULL, CURRENT_TIMESTAMP, 1, ?, ?, ?, CURRENT_TIMESTAMP)
         ON CONFLICT(phone) DO UPDATE
         SET location_lat        = excluded.location_lat,
             location_lng        = excluded.location_lng,
             location_nama       = excluded.location_nama,
             location_updated_at = CURRENT_TIMESTAMP,
             last_interaction    = CURRENT_TIMESTAMP`,
        [phone, String(lat), String(lng), nama || '']
    );
}

/**
 * Get the last saved location for a sender.
 * Returns { lat, lng, nama } or null if never sent a location.
 */
function getSessionLocation(phone) {
    const row = get(
        'SELECT location_lat, location_lng, location_nama FROM sessions WHERE phone=?',
        [phone]
    );
    if (!row || !row.location_lat) return null;
    return { lat: row.location_lat, lng: row.location_lng, nama: row.location_nama || '' };
}

// ─── Logs ──────────────────────────────────────────────────────
function addLog(phone, direction, message, matchedRule = null) {
    run(
        'INSERT INTO logs(phone, direction, message, matched_rule) VALUES(?,?,?,?)',
        [phone, direction, message, matchedRule]
    );
}
function getLogs(limit = 100, phone = null) {
    if (phone) return all('SELECT * FROM logs WHERE phone=? ORDER BY created_at DESC LIMIT ?', [phone, limit]);
    return all('SELECT * FROM logs ORDER BY created_at DESC LIMIT ?', [limit]);
}
function getStats() {
    return {
        totalMessages:  countWhere('logs'),
        totalIncoming:  countWhere('logs', "direction='in'"),
        totalOutgoing:  countWhere('logs', "direction='out'"),
        uniqueContacts: (get('SELECT COUNT(DISTINCT phone) as c FROM logs') || { c: 0 }).c,
        topKeywords:    all('SELECT keyword, hit_count FROM keywords ORDER BY hit_count DESC LIMIT 5'),
        todayMessages:  countWhere('logs', "date(created_at)=date('now')"),
    };
}

module.exports = {
    initDb, getSetting, setSetting, getAllSettings,
    getActiveKeywords, getAllKeywords, findKeywordMatch,
    createKeyword, updateKeyword, deleteKeyword, getKeywordById,
    getMenuTree, getMenuByNumber, getMenuById, getMenuChildren,
    getRootMenuText, getSubMenuText,
    createMenu, updateMenu, deleteMenu, getAllMenusFlat,
    getSession, setSession, clearSession,
    saveLocationToSession, getSessionLocation,
    addLog, getLogs, getStats,
};