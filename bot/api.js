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
fs.mkdirSync(UPLOADS_DIR, { recursive: true });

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
 */
function normalizeKeyword(body) {
    const { keyword, match_type, reply, reply_type, image_path, image_caption, priority, is_active } = body;
    return {
        keyword,
        match_type:    match_type    || 'partial',
        reply:         reply         || '',
        reply_type:    reply_type    || 'text',
        image_path:    image_path    || null,
        image_caption: image_caption || null,
        priority:      parseInt(priority) || 0,
        is_active:     is_active === false ? 0 : 1,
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
    const { keyword, reply_type, reply, image_path } = req.body;
    if (!keyword)                              return res.status(400).json({ error: 'keyword required' });
    if (reply_type === 'image' && !image_path) return res.status(400).json({ error: 'image_path required for image type' });
    if (reply_type !== 'image' && !reply)      return res.status(400).json({ error: 'reply required for text type' });

    const id = db.createKeyword(normalizeKeyword(req.body));
    res.json({ id, success: true });
});

app.put('/api/keywords/:id', auth, (req, res) => {
    db.updateKeyword(req.params.id, normalizeKeyword(req.body));
    res.json({ success: true });
});

app.delete('/api/keywords/:id', auth, (req, res) => {
    // Delete associated image file before removing the DB record
    const kw = db.getAllKeywords().find(k => k.id == req.params.id);
    if (kw?.image_path) {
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
