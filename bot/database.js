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
        ];
        for (const sql of migrations) {
            try { db.run(sql); } catch { /* column already exists */ }
        }
    }

    scheduleSave();
    console.log('✅ Database ready');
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

/** Count rows matching a WHERE clause, e.g. countWhere('logs', "direction='in'") */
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
        const kwLower  = kw.keyword.toLowerCase();
        const matched  = kw.match_type === 'exact' ? lower === kwLower : lower.includes(kwLower);
        if (matched) {
            run('UPDATE keywords SET hit_count=hit_count+1 WHERE id=?', [kw.id]);
            return kw;
        }
    }
    return null;
}

/** Shared keyword column list used by both create and update. */
function _keywordParams(d) {
    return [
        d.keyword,
        d.match_type    || 'partial',
        d.reply         || '',
        d.reply_type    || 'text',
        d.image_path    || null,
        d.image_caption || null,
        d.priority      || 0,
        d.is_active     ? 1 : 0,
    ];
}
function createKeyword(d) {
    run(
        `INSERT INTO keywords
            (keyword, match_type, reply, reply_type, image_path, image_caption, priority, is_active)
         VALUES (?,?,?,?,?,?,?,?)`,
        _keywordParams(d)
    );
    return lastInsertRowid();
}
function updateKeyword(id, d) {
    run(
        `UPDATE keywords
         SET keyword=?, match_type=?, reply=?, reply_type=?, image_path=?,
             image_caption=?, priority=?, is_active=?, updated_at=CURRENT_TIMESTAMP
         WHERE id=?`,
        [..._keywordParams(d), id]
    );
}
function deleteKeyword(id) { run('DELETE FROM keywords WHERE id=?', [id]); }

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

/** Shared menu text builder — avoids duplication between root and sub-menu renderers. */
function _buildMenuText(title, items) {
    let text = `*${title}*\n\n`;
    items.forEach(i => { text += `*${i.number}.* ${i.title}\n`; });
    return text + '\n_Balas dengan angka pilihan Anda_';
}
function getRootMenuText() {
    const botName = getSetting('bot_name') || 'WA Bot';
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

/** Shared menu column list used by both create and update. */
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
    createKeyword, updateKeyword, deleteKeyword,
    getMenuTree, getMenuByNumber, getMenuById, getMenuChildren,
    getRootMenuText, getSubMenuText,
    createMenu, updateMenu, deleteMenu, getAllMenusFlat,
    getSession, setSession, clearSession,
    addLog, getLogs, getStats,
};
