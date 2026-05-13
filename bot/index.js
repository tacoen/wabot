// bot/index.js — Baileys edition
// Features:
//   • Location messages → save to session + optional auto-reply
//   • #update media save (caption-triggered file save)
//   • AI prefix triggers (bot:, ai:, etc.) → call configured AI
//   • AI fallback (when no keyword/menu matches)
//   • Placeholder resolution in ALL outputs: {nama}, {lokasi_url}, {foto}, etc.
//   • Menu navigation + keyword auto-reply
//   • Bash script execution (reply_type='bash') with security checks

require('dotenv').config();

const path = require('path');
const fs   = require('fs');
const { execFile, execFileSync } = require('child_process');
const db   = require('./database');
const ai   = require('./ai');
const apiServer = require('./api');

const {
    default: makeWASocket,
    useMultiFileAuthState,
    DisconnectReason,
    fetchLatestBaileysVersion,
    makeCacheableSignalKeyStore,
    downloadMediaMessage,
} = require('@whiskeysockets/baileys');

const qrcode = require('qrcode-terminal');
const P      = require('pino');
const logger = P({ level: 'silent' });

const UPLOADS_DIR  = path.join(__dirname, '../uploads');
const RECEIVED_DIR = path.join(UPLOADS_DIR, 'received');
const AUTH_DIR     = path.join(__dirname, '../.baileys_auth');
const MEDIA_MAX_BYTES = 20 * 1024 * 1024; // 20 MB hard cap for #update saves
const SCRIPTS_DIR     = path.join(__dirname, '../scripts');
const BASH_MAX_OUTPUT = 1500;   // max chars sent to WA
const BASH_TIMEOUT_MS = 10_000; // 10 s hard kill

fs.mkdirSync(UPLOADS_DIR,  { recursive: true });
fs.mkdirSync(RECEIVED_DIR, { recursive: true });
fs.mkdirSync(AUTH_DIR,     { recursive: true });
fs.mkdirSync(SCRIPTS_DIR,  { recursive: true });

let botStatus = 'initializing';
let currentQR = null;
let sock      = null;

// ═══════════════════════════════════════════════════════════════
// Message-shape helpers
// ═══════════════════════════════════════════════════════════════

function extractText(msg) {
    const m = msg.message || {};
    return (
        m.conversation ||
        m.extendedTextMessage?.text ||
        m.imageMessage?.caption     ||
        m.videoMessage?.caption     ||
        m.documentWithCaptionMessage?.message?.documentMessage?.caption ||
        ''
    ).trim();
}

/**
 * Returns { lat, lng, nama } if the message is a location, else null.
 * Handles ephemeral/viewOnce wrappers.
 */
function extractLocation(msg) {
    const m = msg.message || {};
    const inner = m.ephemeralMessage?.message || m.viewOnceMessage?.message || m;
    const loc = inner.locationMessage;
    if (!loc) return null;
    if (typeof loc.degreesLatitude !== 'number' || typeof loc.degreesLongitude !== 'number') return null;
    return {
        lat:  loc.degreesLatitude,
        lng:  loc.degreesLongitude,
        nama: loc.name || loc.address || '',
    };
}

function guessMime(filePath) {
    const ext = path.extname(filePath).toLowerCase();
    return {
        '.jpg': 'image/jpeg', '.jpeg': 'image/jpeg',
        '.png': 'image/png',  '.gif':  'image/gif',
        '.webp': 'image/webp',
    }[ext] || 'image/jpeg';
}

// ═══════════════════════════════════════════════════════════════
// Placeholder resolver
// ═══════════════════════════════════════════════════════════════

/**
 * Resolve all {placeholder} tokens in a text string.
 *
 * Sync:
 *   {nomor} {nama} {pesan} {platform} {jam} {tanggal} {hari}
 *   {bot_nama} {bot_nomor} {bot_name}
 *   {lokasi_lat} {lokasi_lng} {lokasi_nama} {lokasi_url}
 *   {lokasi_terakhir_lat} {lokasi_terakhir_lng} {lokasi_terakhir_url}
 *
 * Async (fetched only if placeholder present in text, run in parallel):
 *   {foto}   → profile picture URL (empty if private)
 *   {status} → about/status text (empty if private)
 *
 * Per user instruction: if a placeholder has no value, REMOVE the
 * literal token entirely.
 */
async function resolvePlaceholders(text, msg) {
    if (!text || !text.includes('{')) return text;

    const phone = msg.key.remoteJid;
    const now   = new Date();
    const hariList = ['Minggu','Senin','Selasa','Rabu','Kamis','Jumat','Sabtu'];

    const nomor    = phone.replace(/@(lid|s\.whatsapp\.net|c\.us)$/, '');
    const nama     = msg.pushName || nomor;
    const pesan    = extractText(msg) || '';
    // Baileys does not expose deviceType reliably — leave empty per user spec.
    const platform = '';
    const jam      = now.toLocaleTimeString('id-ID', { hour: '2-digit', minute: '2-digit' });
    const tanggal  = now.toLocaleDateString('id-ID', { day: '2-digit', month: '2-digit', year: 'numeric' });
    const hari     = hariList[now.getDay()];
    const botNama  = sock?.user?.name || sock?.user?.verifiedName || db.getSetting('bot_name') || 'Bot';
    const botNomor = sock?.user?.id ? sock.user.id.split('@')[0].split(':')[0] : '';
    const botName  = db.getSetting('bot_name') || 'walini';

    // Lokasi pesan saat ini (jika msg ini adalah location)
    const locCurrent = extractLocation(msg);
    const locCurStr  = locCurrent ? {
        lat:  String(locCurrent.lat),
        lng:  String(locCurrent.lng),
        nama: locCurrent.nama || '',
    } : null;

    // Lokasi terakhir dari session DB
    const locSession = db.getSessionLocation(phone);

    let result = text
        .replace(/\{nomor\}/gi,    nomor)
        .replace(/\{nama\}/gi,     nama)
        .replace(/\{pesan\}/gi,    pesan)
        .replace(/\{platform\}/gi, platform)
        .replace(/\{jam\}/gi,      jam)
        .replace(/\{tanggal\}/gi,  tanggal)
        .replace(/\{hari\}/gi,     hari)
        .replace(/\{bot_nama\}/gi, botNama)
        .replace(/\{bot_nomor\}/gi,botNomor)
        .replace(/\{bot_name\}/gi, botName)
        .replace(/\{lokasi_lat\}/gi,  locCurStr?.lat  || '')
        .replace(/\{lokasi_lng\}/gi,  locCurStr?.lng  || '')
        .replace(/\{lokasi_nama\}/gi, locCurStr?.nama || '')
        .replace(/\{lokasi_url\}/gi,  locCurStr
            ? `https://maps.google.com/?q=${locCurStr.lat},${locCurStr.lng}`
            : '')
        .replace(/\{lokasi_terakhir_lat\}/gi, locSession?.lat || '')
        .replace(/\{lokasi_terakhir_lng\}/gi, locSession?.lng || '')
        .replace(/\{lokasi_terakhir_url\}/gi, locSession
            ? `https://maps.google.com/?q=${locSession.lat},${locSession.lng}`
            : '');

    // Async — only if placeholder actually appears in text
    const needsFoto   = /\{foto\}/i.test(result);
    const needsStatus = /\{status\}/i.test(result);

    if (needsFoto || needsStatus) {
        const [foto, status] = await Promise.all([
            needsFoto
                ? sock.profilePictureUrl(phone, 'image').catch(() => '')
                : Promise.resolve(''),
            needsStatus
                ? sock.fetchStatus(phone)
                    .then(r => {
                        // fetchStatus signature varies across Baileys versions:
                        // older returns { status: '...' }, newer returns [{ status: '...' }]
                        if (Array.isArray(r)) return r[0]?.status || '';
                        return r?.status || '';
                    })
                    .catch(() => '')
                : Promise.resolve(''),
        ]);
        result = result
            .replace(/\{foto\}/gi,   foto   || '')
            .replace(/\{status\}/gi, status || '');
    }

    return result;
}

// ═══════════════════════════════════════════════════════════════
// Send helpers
// ═══════════════════════════════════════════════════════════════

async function sendText(jid, text) {
    await sock.sendMessage(jid, { text });
}

async function sendImage(jid, imagePath, caption = '') {
    const fullPath = path.join(UPLOADS_DIR, imagePath);
    if (!fs.existsSync(fullPath)) {
        console.warn('⚠️ Image not found:', fullPath);
        if (caption) await sendText(jid, caption);
        return;
    }
    await sock.sendMessage(jid, {
        image:    fs.readFileSync(fullPath),
        caption:  caption || '',
        mimetype: guessMime(fullPath),
    });
}

async function sendQuotedReply(jid, text, quotedMsg) {
    await sock.sendMessage(jid, { text }, { quoted: quotedMsg });
}

/**
 * Resolve placeholders in keyword/menu/AI results, then send.
 */
async function sendResult(msg, phone, result) {
    if (result.type === 'bash') {
        // Pre-process reply — kirim notifikasi dulu sebelum eksekusi
        const timeoutSec = BASH_TIMEOUT_MS / 1000;
        const preMsg = `⏳ Kami sedang memproses perintah bash: *"${result.bashScript}"*\nMohon tunggu hingga selesai atau maksimal *${timeoutSec} detik*.`;
        await sendQuotedReply(phone, preMsg, msg);
        db.addLog(phone, 'out', preMsg, `bash:${result.bashScript}`);

        const { ok, output } = await executeBash(result.bashScript, result.bashUser);
        await sendQuotedReply(phone, output, msg);
        db.addLog(phone, 'out', output, `bash:${result.bashScript}`);
        if (!ok) console.warn(`[bash] Failed: ${result.bashScript} — ${output}`);
        return;
    }

    if (result.type === 'image' && result.imagePath) {
        const caption = result.caption ? await resolvePlaceholders(result.caption, msg) : '';
        await sendImage(phone, result.imagePath, caption);
        db.addLog(phone, 'out', `[IMAGE] ${result.imagePath}${caption ? ' — ' + caption : ''}`);
    } else if (result.type === 'text' && result.text) {
        const resolved = await resolvePlaceholders(result.text, msg);
        await sendQuotedReply(phone, resolved, msg);
        db.addLog(phone, 'out', resolved);
    }
}

// ═══════════════════════════════════════════════════════════════
// Bash executor
// ═══════════════════════════════════════════════════════════════

/**
 * Execute a .sh script from SCRIPTS_DIR with security checks:
 *  1. Plain filename only — no path separators, no ..
 *  2. Must end with .sh
 *  3. Must exist inside SCRIPTS_DIR
 *  4. File owner uid must match bash_user (root ALWAYS blocked)
 *  5. File must have execute bit set (chmod +x)
 *  6. Direct execFile — no shell, no sudo
 *  7. Timeout kill + output sanitize + truncate to BASH_MAX_OUTPUT
 */
function executeBash(bashScript, bashUser) {
    return new Promise((resolve) => {
        // 1. No path traversal — basename only
        const filename = path.basename(bashScript || '');
        if (!filename || filename !== (bashScript || '').trim() ||
            filename.includes('/') || filename.includes('\\')) {
            return resolve({ ok: false, output: '⛔ Nama script tidak valid.' });
        }

        // 2. Must end with .sh
        if (!filename.endsWith('.sh')) {
            return resolve({ ok: false, output: '⛔ Hanya file .sh yang diizinkan.' });
        }

        // 3. Must exist inside SCRIPTS_DIR
        const fullPath = path.join(SCRIPTS_DIR, filename);
        if (!fs.existsSync(fullPath)) {
            return resolve({ ok: false, output: `⛔ Script tidak ditemukan: ${filename}` });
        }

        // 4. Owner check — stat().uid must match bash_user (root blocked)
        let stat;
        try { stat = fs.statSync(fullPath); } catch {
            return resolve({ ok: false, output: '⛔ Tidak bisa membaca info file script.' });
        }

        if (!bashUser || !bashUser.trim()) {
            return resolve({ ok: false, output: '⛔ bash_user tidak dikonfigurasi di keyword ini.' });
        }

        let expectedUid;
        try {
            const idOut = execFileSync('id', ['-u', bashUser.trim()], { timeout: 2000 }).toString().trim();
            expectedUid = parseInt(idOut);
        } catch {
            return resolve({ ok: false, output: `⛔ User tidak ditemukan di sistem: ${bashUser}` });
        }

        // Block root explicitly
        if (expectedUid === 0) {
            return resolve({ ok: false, output: '⛔ Eksekusi sebagai root tidak diizinkan.' });
        }

        if (stat.uid !== expectedUid) {
            console.warn(`[bash] Owner mismatch: ${filename} uid=${stat.uid}, expected ${expectedUid} (${bashUser})`);
            return resolve({ ok: false, output: `⛔ Script bukan milik user "${bashUser}". Eksekusi ditolak.` });
        }

        // 5. Execute bit check (owner execute = 0o100)
        if (!(stat.mode & 0o100)) {
            return resolve({ ok: false, output: `⛔ Script tidak memiliki izin eksekusi. Jalankan: chmod +x scripts/${filename}` });
        }

        // 6. Direct execFile — no shell
        execFile(fullPath, [], { timeout: BASH_TIMEOUT_MS, maxBuffer: 1024 * 1024 }, (err, stdout, stderr) => {
            if (err && err.killed) {
                return resolve({ ok: false, output: `⏱ Script timeout setelah ${BASH_TIMEOUT_MS / 1000} detik.` });
            }
            // Non-zero exit is allowed — script may print meaningful error to stdout
            const raw = (stdout || stderr || '(tidak ada output)').toString();

            // 7. Sanitize & truncate
            const sanitized = raw
                .replace(/[\x00-\x08\x0b\x0c\x0e-\x1f\x7f]/g, '') // strip control chars except \n \t
                .trim();
            const output = sanitized.length > BASH_MAX_OUTPUT
                ? sanitized.substring(0, BASH_MAX_OUTPUT) + `\n…(output dipotong, maks ${BASH_MAX_OUTPUT} karakter)`
                : sanitized;

            resolve({ ok: !err, output: output || '(tidak ada output)' });
        });
    });
}

// ═══════════════════════════════════════════════════════════════
// Media-save handler (#update)
// ═══════════════════════════════════════════════════════════════

function extFromMime(mimetype = '', fallback = 'bin') {
    const map = {
        'image/jpeg': 'jpg', 'image/jpg': 'jpg',
        'image/png':  'png', 'image/gif': 'gif', 'image/webp': 'webp',
        'video/mp4':  'mp4', 'video/3gpp': '3gp', 'video/quicktime': 'mov',
        'audio/mpeg': 'mp3', 'audio/mp4':  'm4a', 'audio/ogg': 'ogg',
        'audio/wav':  'wav', 'audio/webm': 'webm',
        'application/pdf': 'pdf', 'application/zip': 'zip',
        'application/msword': 'doc',
        'application/vnd.openxmlformats-officedocument.wordprocessingml.document': 'docx',
        'application/vnd.ms-excel': 'xls',
        'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet': 'xlsx',
        'application/vnd.ms-powerpoint': 'ppt',
        'application/vnd.openxmlformats-officedocument.presentationml.presentation': 'pptx',
        'text/plain': 'txt', 'text/csv': 'csv',
    };
    const cleaned = (mimetype || '').split(';')[0].trim().toLowerCase();
    if (map[cleaned]) return map[cleaned];
    const sub = cleaned.split('/')[1];
    if (sub) return sub.replace(/^x-/, '').replace(/[^a-z0-9]/g, '') || fallback;
    return fallback;
}

function toBytes(v) {
    if (v == null) return 0;
    if (typeof v === 'number') return v;
    if (typeof v.toNumber === 'function') return v.toNumber();
    return Number(v) || 0;
}

function getMediaInfo(msg) {
    const m = msg.message || {};
    const inner = m.viewOnceMessage?.message || m.ephemeralMessage?.message || m;

    if (inner.imageMessage) {
        return { type: 'image', mimetype: inner.imageMessage.mimetype || 'image/jpeg',
                 size: toBytes(inner.imageMessage.fileLength), filename: null };
    }
    if (inner.videoMessage) {
        return { type: 'video', mimetype: inner.videoMessage.mimetype || 'video/mp4',
                 size: toBytes(inner.videoMessage.fileLength), filename: null };
    }
    if (inner.audioMessage) {
        if (inner.audioMessage.ptt === true) return null; // skip voice notes
        return { type: 'audio', mimetype: inner.audioMessage.mimetype || 'audio/mpeg',
                 size: toBytes(inner.audioMessage.fileLength), filename: null };
    }
    if (inner.documentMessage) {
        return { type: 'document', mimetype: inner.documentMessage.mimetype || 'application/octet-stream',
                 size: toBytes(inner.documentMessage.fileLength),
                 filename: inner.documentMessage.fileName || null };
    }
    if (inner.documentWithCaptionMessage?.message?.documentMessage) {
        const d = inner.documentWithCaptionMessage.message.documentMessage;
        return { type: 'document', mimetype: d.mimetype || 'application/octet-stream',
                 size: toBytes(d.fileLength), filename: d.fileName || null };
    }
    return null;
}

function timestampString() {
    const d = new Date();
    const pad = n => String(n).padStart(2, '0');
    return `${d.getFullYear()}${pad(d.getMonth()+1)}${pad(d.getDate())}_${pad(d.getHours())}${pad(d.getMinutes())}${pad(d.getSeconds())}`;
}

function cleanPhoneForFilename(jid) {
    return (jid || 'unknown').split('@')[0].replace(/[^0-9]/g, '') || 'unknown';
}

/**
 * Returns true if the message was handled. Returns false only when caption
 * did NOT match a save_media keyword (i.e. message is unrelated).
 */
async function tryHandleMediaSave(msg, phone, text) {
    const kw = db.findKeywordMatch(text);
    if (!kw || kw.action !== 'save_media') return false;

    // Resolve placeholders in both success and failure replies.
    const successReply = await resolvePlaceholders(kw.reply || '✅ File saved.', msg);
    const failureReply = await resolvePlaceholders(kw.failure_reply || '❌ Gagal menyimpan file.', msg);

    const media = getMediaInfo(msg);
    if (!media) {
        db.addLog(phone, 'out', `[MEDIA MISSING] ${failureReply}`);
        console.warn(`⚠️ ${kw.keyword} caption from ${phone} but no media (or voice note)`);
        await sendQuotedReply(phone, failureReply, msg);
        return true;
    }

    const allowed = (kw.allowed_media_types || '').split(',').map(s => s.trim()).filter(Boolean);
    if (!allowed.includes(media.type)) {
        db.addLog(phone, 'out', `[MEDIA REJECTED type=${media.type}] ${failureReply}`);
        console.warn(`⚠️ Rejected ${media.type} from ${phone} (not in ${kw.allowed_media_types})`);
        await sendQuotedReply(phone, failureReply, msg);
        return true;
    }

    if (media.size > 0 && media.size > MEDIA_MAX_BYTES) {
        const mb = (media.size / (1024 * 1024)).toFixed(1);
        db.addLog(phone, 'out', `[MEDIA TOO LARGE ${mb}MB] ${failureReply}`);
        console.warn(`⚠️ Rejected ${mb}MB from ${phone} (max 20MB)`);
        await sendQuotedReply(phone, failureReply, msg);
        return true;
    }

    let buffer;
    try {
        buffer = await downloadMediaMessage(
            msg, 'buffer', {},
            { reuploadRequest: sock.updateMediaMessage }
        );
    } catch (err) {
        console.error('Media download failed:', err.message);
        db.addLog(phone, 'out', `[MEDIA DOWNLOAD FAILED] ${err.message}`);
        await sendQuotedReply(phone, failureReply, msg);
        return true;
    }

    if (buffer.length > MEDIA_MAX_BYTES) {
        const mb = (buffer.length / (1024 * 1024)).toFixed(1);
        db.addLog(phone, 'out', `[MEDIA TOO LARGE post-download ${mb}MB] ${failureReply}`);
        await sendQuotedReply(phone, failureReply, msg);
        return true;
    }

    const ext      = extFromMime(media.mimetype);
    const rand     = Math.random().toString(36).slice(2, 6);
    const filename = `${cleanPhoneForFilename(phone)}_${timestampString()}_${rand}.${ext}`;
    const relPath  = path.posix.join('received', filename);
    const fullPath = path.join(RECEIVED_DIR, filename);

    try {
        fs.writeFileSync(fullPath, buffer);
    } catch (err) {
        console.error('Media write failed:', err.message);
        db.addLog(phone, 'out', `[MEDIA WRITE FAILED] ${err.message}`);
        await sendQuotedReply(phone, failureReply, msg);
        return true;
    }

    const sizeKb  = (buffer.length / 1024).toFixed(1);
    const logLine = `[MEDIA SAVED] ${relPath} (${media.type}, ${sizeKb}KB)`;
    db.addLog(phone, 'out', logLine);
    console.log(`✅ ${logLine} from ${phone}`);
    await sendQuotedReply(phone, successReply, msg);
    return true;
}

// ═══════════════════════════════════════════════════════════════
// AI handler
// ═══════════════════════════════════════════════════════════════

async function resolveAiReply(trigger, question) {
    if (!question) {
        return { type: 'text', text: 'Silakan ketik pertanyaan Anda setelah prefix. Contoh: _bot: apa itu AI?_' };
    }
    try {
        const reply = await ai.chat(trigger, question);
        return { type: 'text', text: reply };
    } catch (err) {
        console.error(`AI reply failed (trigger=${trigger}):`, err.message);
        if (err.message.includes('not configured')) {
            return { type: 'text', text: '⚠️ Fitur AI belum dikonfigurasi. Hubungi admin.' };
        }
        return {
            type: 'text',
            text: db.getSetting('fallback_message') || 'Maaf, saya tidak memahami pesan Anda. Ketik *menu* untuk bantuan.',
        };
    }
}

// ═══════════════════════════════════════════════════════════════
// Reply resolver (menu → keyword → digit → AI fallback → static)
// ═══════════════════════════════════════════════════════════════

async function resolveReply(phone, text) {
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

    // AI fallback (if configured)
    const fallbackTrigger = ai.getFallbackAi();
    if (fallbackTrigger) {
        return await resolveAiReply(fallbackTrigger, text);
    }

    return {
        type: 'text',
        text: db.getSetting('fallback_message') || 'Maaf, saya tidak memahami pesan Anda. Ketik *menu* untuk bantuan.',
    };
}

function kwMatchToReply(kw) {
    if (kw.reply_type === 'image') {
        return { type: 'image', imagePath: kw.image_path, caption: kw.image_caption };
    }
    if (kw.reply_type === 'bash') {
        return { type: 'bash', bashScript: kw.bash_script, bashUser: kw.bash_user };
    }
    return { type: 'text', text: kw.reply };
}

function handleMenuNavigation(phone, text, session) {
    const parentId = session.current_menu ? parseInt(session.current_menu) : null;
    const menuItem = db.getMenuByNumber(text, parentId);
    if (!menuItem) {
        const kwMatch = db.findKeywordMatch(text);
        if (kwMatch) return kwMatchToReply(kwMatch);
        return { type: 'text', text: 'Pilihan tidak valid. Ketik angka yang tersedia, atau ketik *menu* untuk kembali.' };
    }
    return handleMenuSelection(phone, menuItem);
}

function handleMenuSelection(phone, menuItem) {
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

    const children = db.getMenuChildren(menuItem.id);
    if (children.length > 0) {
        db.setSession(phone, String(menuItem.id));
        return { type: 'text', text: db.getSubMenuText(menuItem.id) };
    }

    db.clearSession(phone);
    return { type: 'text', text: menuItem.reply || db.getSetting('fallback_message') };
}

// ═══════════════════════════════════════════════════════════════
// Connect to WhatsApp
// ═══════════════════════════════════════════════════════════════

async function connectToWA() {
    const { state, saveCreds } = await useMultiFileAuthState(AUTH_DIR);
    const { version }          = await fetchLatestBaileysVersion();

    sock = makeWASocket({
        version,
        logger,
        auth: {
            creds: state.creds,
            keys:  makeCacheableSignalKeyStore(state.keys, logger),
        },
        printQRInTerminal: false,
        browser: ['walini', 'Chrome', '1.0'],
        syncFullHistory: false,
    });

    sock.ev.on('creds.update', saveCreds);

    sock.ev.on('connection.update', async (update) => {
        const { connection, lastDisconnect, qr } = update;

        if (qr) {
            botStatus = 'qr';
            currentQR = qr;
            qrcode.generate(qr, { small: true });
            console.log('📱 QR updated — open dashboard to scan');
        }

        if (connection === 'close') {
            currentQR = null;
            const statusCode = lastDisconnect?.error?.output?.statusCode;
            const reason     = DisconnectReason[statusCode] || statusCode;
            console.log('❌ Disconnected:', reason);

            const shouldReconnect = statusCode !== DisconnectReason.loggedOut;
            if (shouldReconnect) {
                console.log('🔄 Reconnecting...');
                botStatus = 'initializing';
                setTimeout(connectToWA, 3000);
            } else {
                console.log('🚪 Logged out — delete .baileys_auth to re-scan QR');
                botStatus = 'disconnected';
            }
        }

        if (connection === 'open') {
            botStatus = 'ready';
            currentQR = null;
            console.log('✅ WhatsApp Bot ready!');
        }
    });

    // ── Message handler ──────────────────────────────────────
    sock.ev.on('messages.upsert', async ({ messages, type }) => {
        if (type !== 'notify') return;

        for (const msg of messages) {
            if (msg.key.fromMe) continue;
            if (msg.key.remoteJid === 'status@broadcast') continue;
            if (msg.key.remoteJid.endsWith('@g.us')) continue; // skip groups
            if (db.getSetting('bot_active') !== '1') continue;

            const phone = msg.key.remoteJid;

            try {
                // ─── 1. Location message ──────────────────────
                const loc = extractLocation(msg);
                if (loc) {
                    db.saveLocationToSession(phone, loc.lat, loc.lng, loc.nama || '');
                    db.addLog(phone, 'in', `[LOCATION] ${loc.lat},${loc.lng} ${loc.nama || ''}`);

                    const locReply = db.getSetting('location_reply');
                    if (locReply) {
                        const resolved = await resolvePlaceholders(locReply, msg);
                        await sendQuotedReply(phone, resolved, msg);
                        db.addLog(phone, 'out', resolved);
                    }
                    continue;
                }

                // ─── 2. Text/caption-based processing ─────────
                const text = extractText(msg);
                if (!text) continue;

                db.addLog(phone, 'in', text);

                // 2a. Media-save (#update) — caption + attached media
                const handled = await tryHandleMediaSave(msg, phone, text);
                if (handled) continue;

                // 2b. AI prefix match
                const prefixMatch = ai.matchPrefix(text);
                if (prefixMatch.matched) {
                    const result = await resolveAiReply(prefixMatch.trigger, prefixMatch.question);
                    await sendResult(msg, phone, result);
                    continue;
                }

                // 2c. Normal flow (menu/keyword/digit/AI-fallback/static)
                const result = await resolveReply(phone, text);
                if (!result) continue;
                await sendResult(msg, phone, result);
            } catch (err) {
                console.error('Message error:', err);
            }
        }
    });
}

// ═══════════════════════════════════════════════════════════════
// Bootstrap
// ═══════════════════════════════════════════════════════════════

async function start() {
    await db.initDb();
    await connectToWA();

    const clientShim = {
        sendMessage: async (jid, text) => {
            if (!sock) throw new Error('Bot not ready');
            await sock.sendMessage(jid, { text });
        },
    };

    apiServer.start(() => ({ status: botStatus, qr: currentQR }), clientShim);
    console.log('🤖 walini (Baileys) starting...');
}

start().catch(err => { console.error('Fatal:', err); process.exit(1); });