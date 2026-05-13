// bot/api.js — Internal REST API
const express = require('express');
const cors    = require('cors');
const multer  = require('multer');
const path    = require('path');
const fs      = require('fs');
const db      = require('./database');

const app     = express();
const PORT    = process.env.BOT_API_PORT || 3001;
const API_KEY = process.env.BOT_API_KEY  || 'changeme-secret-key';

const UPLOADS_DIR = path.join(__dirname, '../uploads');
const SCRIPTS_DIR = path.join(__dirname, '../scripts');
fs.mkdirSync(UPLOADS_DIR,  { recursive: true });
fs.mkdirSync(SCRIPTS_DIR,  { recursive: true });

// Require qrcode once at startup, not on every /status request
let QRCode = null;
try { QRCode = require('qrcode'); } catch { /* optional dep */ }

app.use(cors());
app.use(express.json());
app.use('/uploads', express.static(UPLOADS_DIR));

// ─── Auth middleware ───────────────────────────────────────────
function auth(req, res, next) {
    const key = req.headers['x-api-key'] || req.query.api_key;
    if (key !== API_KEY) return res.status(401).json({ error: 'Unauthorized' });
    next();
}

// ─── Multer (image upload) ────────────────────────────────────
const storage = multer.diskStorage({
    destination: UPLOADS_DIR,
    filename: (req, file, cb) => {
        const ext  = path.extname(file.originalname).toLowerCase();
        const name = `${Date.now()}-${Math.random().toString(36).slice(2)}${ext}`;
        cb(null, name);
    },
});
const upload = multer({
    storage,
    limits: { fileSize: 10 * 1024 * 1024 }, // 10 MB
    fileFilter: (req, file, cb) => {
        const allowed = ['.jpg', '.jpeg', '.png', '.gif', '.webp'];
        cb(null, allowed.includes(path.extname(file.originalname).toLowerCase()));
    },
});

// ─── Shared normalizers ────────────────────────────────────────
/**
 * Extract and normalize keyword fields from a request body.
 * Used by both POST and PUT handlers.
 *
 * NOTE: `is_system` is intentionally NOT included — never set from API input.
 * Only the database seeder sets it.
 */
function normalizeKeyword(body) {
    const {
        keyword, match_type, reply, reply_type,
        image_path, image_caption, bash_script, bash_user,
        priority, is_active,
        action, failure_reply, allowed_media_types,
    } = body;
    return {
        keyword,
        match_type:    match_type    || 'partial',
        reply:         reply         || '',
        reply_type:    reply_type    || 'text',
        image_path:    image_path    || null,
        image_caption: image_caption || null,
        bash_script:   bash_script   || null,
        bash_user:     bash_user     || null,
        priority:      parseInt(priority) || 0,
        is_active:     is_active === false ? 0 : 1,
        action:                action               || null,
        failure_reply:         failure_reply        || null,
        allowed_media_types:   allowed_media_types  || null,
    };
}

/**
 * For PUT requests on system rows, the immutable fields (keyword, action)
 * must come from the existing DB row regardless of what the client sent.
 */
function mergeForSystemUpdate(existing, body) {
    return {
        ...body,
        keyword: existing.keyword,
        action:  existing.action,
    };
}

/**
 * Extract and normalize menu fields from a request body.
 * Used by both POST and PUT handlers.
 */
function normalizeMenu(body) {
    const { parent_id, number, title, reply, is_active, sort_order } = body;
    return {
        parent_id:  parent_id  || null,
        number,
        title,
        reply:      reply      || null,
        is_active:  is_active === false ? 0 : 1,
        sort_order: parseInt(sort_order) || 0,
    };
}

// ─── Bot state ────────────────────────────────────────────────
let getBotState = () => ({ status: 'unknown', qr: null });
let waClient    = null;

// GET /api/status
app.get('/api/status', auth, async (req, res) => {
    const state    = getBotState();
    const response = {
        status:     state.status,
        qr:         null,
        qr_image:   null,
        bot_active: db.getSetting('bot_active') === '1',
    };
    if (state.qr && QRCode) {
        response.qr = state.qr;
        try {
            response.qr_image = await QRCode.toDataURL(state.qr, { width: 256, margin: 2 });
        } catch (e) { console.error('QR gen failed:', e.message); }
    }
    res.json(response);
});

// POST /api/bot/toggle
app.post('/api/bot/toggle', auth, (req, res) => {
    const next = db.getSetting('bot_active') === '1' ? '0' : '1';
    db.setSetting('bot_active', next);
    res.json({ bot_active: next === '1' });
});

// ─── Stats & Logs ─────────────────────────────────────────────
app.get('/api/stats', auth, (req, res) => res.json(db.getStats()));

app.get('/api/logs', auth, (req, res) => {
    const limit = parseInt(req.query.limit) || 100;
    const phone = req.query.phone || null;
    res.json(db.getLogs(limit, phone));
});

// ─── Keywords CRUD ────────────────────────────────────────────
app.get('/api/keywords',     auth, (req, res) => res.json(db.getActiveKeywords()));
app.get('/api/keywords/all', auth, (req, res) => res.json(db.getAllKeywords()));

app.post('/api/keywords', auth, (req, res) => {
    const { keyword, reply_type, reply, image_path, action } = req.body;
    if (!keyword)                              return res.status(400).json({ error: 'keyword required' });
    if (reply_type === 'image' && !image_path) return res.status(400).json({ error: 'image_path required for image type' });
    if (reply_type === 'text'  && !reply)      return res.status(400).json({ error: 'reply required for text type' });
    if (action === 'save_media')               return res.status(400).json({ error: "Cannot create 'save_media' keywords — only system seeded" });

    const id = db.createKeyword(normalizeKeyword(req.body));
    res.json({ id, success: true });
});

app.put('/api/keywords/:id', auth, (req, res) => {
    const existing = db.getKeywordById(req.params.id);
    if (!existing) return res.status(404).json({ error: 'Keyword not found' });

    // System rows: keyword and action are immutable. Merge them in from the
    // existing row regardless of what the client sent.
    const body = existing.is_system === 1
        ? mergeForSystemUpdate(existing, req.body)
        : req.body;

    db.updateKeyword(req.params.id, normalizeKeyword(body));
    res.json({ success: true });
});

app.delete('/api/keywords/:id', auth, (req, res) => {
    const kw = db.getKeywordById(req.params.id);
    if (!kw) return res.status(404).json({ error: 'Keyword not found' });
    if (kw.is_system === 1) {
        return res.status(403).json({ error: 'Cannot delete system keyword' });
    }
    // Delete associated image file before removing the DB record
    if (kw.image_path) {
        const fullPath = path.join(UPLOADS_DIR, kw.image_path);
        if (fs.existsSync(fullPath)) fs.unlinkSync(fullPath);
    }
    db.deleteKeyword(req.params.id);
    res.json({ success: true });
});

// ─── Image upload ──────────────────────────────────────────────
// POST /api/upload — returns the stored filename
app.post('/api/upload', auth, upload.single('image'), (req, res) => {
    if (!req.file) return res.status(400).json({ error: 'No valid image uploaded (jpg/png/gif/webp, max 10MB)' });
    res.json({ success: true, filename: req.file.filename, path: req.file.filename });
});

// DELETE /api/upload/:filename
app.delete('/api/upload/:filename', auth, (req, res) => {
    const filename = path.basename(req.params.filename); // guard against path traversal
    const fullPath = path.join(UPLOADS_DIR, filename);
    if (fs.existsSync(fullPath)) fs.unlinkSync(fullPath);
    res.json({ success: true });
});

// ─── Menus CRUD ───────────────────────────────────────────────
app.get('/api/menus',      auth, (req, res) => res.json(db.getMenuTree()));
app.get('/api/menus/flat', auth, (req, res) => res.json(db.getAllMenusFlat()));

app.post('/api/menus', auth, (req, res) => {
    const { number, title } = req.body;
    if (!number || !title) return res.status(400).json({ error: 'number and title required' });
    const id = db.createMenu(normalizeMenu(req.body));
    res.json({ id, success: true });
});

app.put('/api/menus/:id', auth, (req, res) => {
    db.updateMenu(req.params.id, normalizeMenu(req.body));
    res.json({ success: true });
});

app.delete('/api/menus/:id', auth, (req, res) => {
    db.deleteMenu(req.params.id);
    res.json({ success: true });
});

// ─── Settings ─────────────────────────────────────────────────
app.get('/api/settings', auth, (req, res) => res.json(db.getAllSettings()));

app.post('/api/settings', auth, (req, res) => {
    const { settings } = req.body;
    if (!settings) return res.status(400).json({ error: 'settings object required' });
    Object.entries(settings).forEach(([k, v]) => db.setSetting(k, String(v)));
    res.json({ success: true });
});

// ─── AI config ────────────────────────────────────────────────
const ai = require('./ai');

// GET /api/ai — safe config (key never returned)
app.get('/api/ai', auth, (req, res) => {
    res.json(ai.get());
});

// POST /api/ai — save url + model only
app.post('/api/ai', auth, (req, res) => {
    const { url, model } = req.body;
    if (!url || !model) return res.status(400).json({ error: 'url and model required' });
    try {
        ai.setConfig({ url, model });
        res.json({ success: true });
    } catch (e) { res.status(500).json({ error: e.message }); }
});

// POST /api/ai/key — save API key only
app.post('/api/ai/key', auth, (req, res) => {
    const { key } = req.body;
    if (!key || !key.trim()) return res.status(400).json({ error: 'key required' });
    try {
        ai.setKey(key);
        res.json({ success: true });
    } catch (e) { res.status(500).json({ error: e.message }); }
});

// GET /api/ai/prefixes — list all prefixes
app.get('/api/ai/prefixes', auth, (req, res) => {
    res.json(ai.get().prefixes);
});

// POST /api/ai/prefixes — replace full prefixes array
// Body: { prefixes: [{ trigger, system_prompt }] }
app.post('/api/ai/prefixes', auth, (req, res) => {
    const { prefixes } = req.body;
    if (!Array.isArray(prefixes)) return res.status(400).json({ error: 'prefixes must be an array' });
    for (const p of prefixes) {
        if (!p.trigger || !p.trigger.trim()) return res.status(400).json({ error: 'each prefix must have a trigger' });
    }
    try {
        ai.setPrefixes(prefixes);
        res.json({ success: true });
    } catch (e) { res.status(500).json({ error: e.message }); }
});

// GET /api/ai/fallback — get current fallback_ai trigger
app.get('/api/ai/fallback', auth, (req, res) => {
    res.json({ fallback_ai: ai.getFallbackAi() });
});

// POST /api/ai/fallback — set or clear fallback_ai
// Body: { fallback_ai: "bot:" } or { fallback_ai: null }
app.post('/api/ai/fallback', auth, (req, res) => {
    const { fallback_ai } = req.body;
    // fallback_ai can be null (to disable) or a trigger string
    const trigger = fallback_ai ? String(fallback_ai).trim() : null;
    // Validate: if set, must match one of the configured prefixes
    if (trigger) {
        const prefixes = ai.get().prefixes;
        const exists   = prefixes.some(p => p.trigger.toLowerCase() === trigger.toLowerCase());
        if (!exists) return res.status(400).json({ error: `Trigger "${trigger}" not found in configured prefixes` });
    }
    try {
        ai.setFallbackAi(trigger);
        res.json({ success: true, fallback_ai: trigger });
    } catch (e) { res.status(500).json({ error: e.message }); }
});

// ─── Scripts list ─────────────────────────────────────────────
// GET /api/scripts — returns .sh filenames inside SCRIPTS_DIR
app.get('/api/scripts', auth, (req, res) => {
    try {
        const files = fs.readdirSync(SCRIPTS_DIR)
            .filter(f => f.endsWith('.sh'))
            .sort();
        res.json(files);
    } catch {
        res.json([]);
    }
});

// ─── Manual send ──────────────────────────────────────────────
app.post('/api/send', auth, async (req, res) => {
    const { phone, message } = req.body;
    if (!phone || !message) return res.status(400).json({ error: 'phone and message required' });
    if (!waClient)           return res.status(503).json({ error: 'Bot not ready' });
    try {
        const chatId = phone.includes('@') ? phone : `${phone}@c.us`;
        await waClient.sendMessage(chatId, message);
        db.addLog(phone, 'out', message, 'manual');
        res.json({ success: true });
    } catch (e) { res.status(500).json({ error: e.message }); }
});

// ─── Bootstrap ────────────────────────────────────────────────
function start(getState, client) {
    getBotState = getState;
    waClient    = client;
    app.listen(PORT, () => console.log(`🌐 Bot API running on http://localhost:${PORT}`));
}

module.exports = { start };