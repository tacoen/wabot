// bot/index.js
require('dotenv').config();
const { Client, LocalAuth, MessageMedia } = require('whatsapp-web.js');
const qrcode = require('qrcode-terminal');
const fs   = require('fs');
const path = require('path');
const db   = require('./database');
const apiServer = require('./api');

const UPLOADS_DIR = path.join(__dirname, '../uploads');

let botStatus = 'initializing';
let currentQR = null;

async function start() {
    await db.initDb();

    const client = new Client({
        authStrategy: new LocalAuth({ dataPath: './.wwebjs_auth' }),
        puppeteer: {
            headless: true,
            args: ['--no-sandbox', '--disable-setuid-sandbox', '--disable-dev-shm-usage'],
        },
    });

    // ── WhatsApp client events ────────────────────────────────
    client.on('qr',            (qr) => { botStatus = 'qr';           currentQR = qr;  qrcode.generate(qr, { small: true }); console.log('📱 QR updated — open dashboard to scan'); });
    client.on('loading_screen', (p) => { botStatus = 'initializing';                  console.log(`⏳ Loading ${p}%`); });
    client.on('authenticated',   ()  => { botStatus = 'initializing'; currentQR = null; console.log('🔐 Authenticated'); });
    client.on('ready',           ()  => { botStatus = 'ready';        currentQR = null; console.log('✅ WhatsApp Bot ready!'); });
    client.on('disconnected',   (r)  => { botStatus = 'disconnected'; currentQR = null; console.log('❌ Disconnected:', r); });
    client.on('auth_failure',   (m)  => { botStatus = 'disconnected'; currentQR = null; console.log('❌ Auth failed:', m); });

    // ── Message handler ───────────────────────────────────────
    client.on('message', async (msg) => {
        if (msg.isGroupMsg || msg.from === 'status@broadcast') return;
        if (db.getSetting('bot_active') !== '1') return;

        const phone = msg.from;
        const text  = (msg.body || '').trim();
        if (!text) return;

        db.addLog(phone, 'in', text);

        try {
            const result = resolveReply(phone, text);
            if (!result) return;
            await sendResult(client, msg, phone, result);
        } catch (err) {
            console.error('Message error:', err);
        }
    });

    // ── Send helper ───────────────────────────────────────────
    async function sendResult(client, msg, phone, result) {
        if (result.type === 'image' && result.imagePath) {
            const fullPath = path.join(UPLOADS_DIR, result.imagePath);
            if (fs.existsSync(fullPath)) {
                const media = MessageMedia.fromFilePath(fullPath);
                await client.sendMessage(phone, media, { caption: result.caption || '' });
                db.addLog(phone, 'out', `[IMAGE] ${result.imagePath}${result.caption ? ' — ' + result.caption : ''}`);
            } else {
                // Image file missing — fall back to caption text
                const fallback = result.caption || '(Gambar tidak tersedia)';
                await msg.reply(fallback);
                db.addLog(phone, 'out', fallback);
                console.warn('⚠️ Image not found:', fullPath);
            }
        } else if (result.type === 'text' && result.text) {
            await msg.reply(result.text);
            db.addLog(phone, 'out', result.text);
        }
    }

    // ── Reply resolver ────────────────────────────────────────
    function resolveReply(phone, text) {
        const menuTrigger = (db.getSetting('menu_trigger') || 'menu').toLowerCase();
        const lower = text.toLowerCase().trim();

        // Menu triggers
        if (['menu', 'hi', 'halo', 'hello', 'hei'].includes(lower) || lower === menuTrigger) {
            db.setSession(phone, null);
            return { type: 'text', text: db.getRootMenuText() };
        }

        // Active menu session
        const session = db.getSession(phone);
        if (session && session.current_menu !== null) {
            return handleMenuNavigation(phone, text, session);
        }

        // Keyword match
        const kwMatch = db.findKeywordMatch(text);
        if (kwMatch) return kwMatchToReply(kwMatch);

        // Root-level digit → menu shortcut
        if (/^\d/.test(text)) {
            const menuItem = db.getMenuByNumber(text, null);
            if (menuItem) return handleMenuSelection(phone, menuItem);
        }

        return { type: 'text', text: db.getSetting('fallback_message') || 'Maaf, saya tidak memahami pesan Anda. Ketik *menu* untuk bantuan.' };
    }

    /**
     * Convert a matched keyword row into a reply result object.
     * Shared by resolveReply and handleMenuNavigation to avoid duplication.
     */
    function kwMatchToReply(kw) {
        if (kw.reply_type === 'image') {
            return { type: 'image', imagePath: kw.image_path, caption: kw.image_caption };
        }
        return { type: 'text', text: kw.reply };
    }

    function handleMenuNavigation(phone, text, session) {
        const parentId = session.current_menu ? parseInt(session.current_menu) : null;
        const menuItem = db.getMenuByNumber(text, parentId);
        if (!menuItem) {
            // Fall through to keyword match before giving invalid-choice message
            const kwMatch = db.findKeywordMatch(text);
            if (kwMatch) return kwMatchToReply(kwMatch);
            return { type: 'text', text: 'Pilihan tidak valid. Ketik angka yang tersedia, atau ketik *menu* untuk kembali.' };
        }
        return handleMenuSelection(phone, menuItem);
    }

    function handleMenuSelection(phone, menuItem) {
        // "0" = back / exit
        if (menuItem.number === '0') {
            if (!menuItem.parent_id) {
                db.clearSession(phone);
                return { type: 'text', text: db.getRootMenuText() };
            }
            const parent = db.getMenuById(menuItem.parent_id);
            db.setSession(phone, parent ? String(parent.parent_id) : null);
            return {
                type: 'text',
                text: parent && parent.parent_id
                    ? db.getSubMenuText(parent.parent_id)
                    : db.getRootMenuText(),
            };
        }

        // Has children → navigate into sub-menu
        const children = db.getMenuChildren(menuItem.id);
        if (children.length > 0) {
            db.setSession(phone, String(menuItem.id));
            return { type: 'text', text: db.getSubMenuText(menuItem.id) };
        }

        // Leaf node → send reply and clear session
        db.clearSession(phone);
        return { type: 'text', text: menuItem.reply || db.getSetting('fallback_message') };
    }

    apiServer.start(() => ({ status: botStatus, qr: currentQR }), client);
    client.initialize();
    console.log('🤖 WA Chatbot starting...');
}

start().catch(err => { console.error('Fatal:', err); process.exit(1); });
